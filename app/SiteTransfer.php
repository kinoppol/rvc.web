<?php
declare(strict_types=1);

/**
 * ส่งออก/นำเข้าข้อมูลเว็บไซต์เป็นไฟล์ .zip (เช่น ย้ายจากเครื่องพัฒนาไปเซิร์ฟเวอร์จริง)
 *
 * โครงสร้างไฟล์: manifest.json · data/<ตาราง>.jsonl (แถวละบรรทัด) · uploads/...
 * ไม่ส่งออกความลับที่เข้ารหัสด้วยกุญแจประจำเครื่อง (API key ของผู้ช่วย AI, token Facebook) เพราะเครื่องปลายทางถอดรหัสไม่ได้
 * ไฟล์ทั้งหมดเก็บใน storage/transfer/ ซึ่งเปิดผ่านเว็บโดยตรงไม่ได้
 */
final class SiteTransfer
{
    public const FORMAT  = 'rvc-web-export';
    public const VERSION = 1;

    /** ชุดข้อมูล => [ชื่อ, ตาราง] — ชุด files รวมไฟล์ใน uploads/ */
    public const SETS = [
        'units'    => ['แผนกวิชาและหน่วยงาน', ['units']],
        'news'     => ['ข่าวและประกาศ', ['news']],
        'pages'    => ['หน้าเว็บ', ['pages']],
        'popups'   => ['ป๊อปอัพ', ['popups']],
        'slides'   => ['ภาพสไลด์หน้าแรก', ['slides']],
        'settings' => ['ตั้งค่าเว็บไซต์', ['settings']],
        'files'    => ['ไฟล์และรูปที่อัปโหลด', ['legacy_files']],
        'users'    => ['ผู้ใช้และรหัสผ่าน', ['users']],
    ];

    /** ค่าตั้งที่เป็นความลับ/สถานะเฉพาะเครื่อง — ไม่ส่งออกและไม่นำเข้า */
    private const PRIVATE_SETTINGS = ['fb_token', 'fb_last_sync', 'fb_last_result', 'oa_secret', 'oa_since', 'oa_last', 'login_mode'];

    private const NAME_RE  = '/^(export|backup|upload)-\d{8}-\d{6}-[0-9a-f]{8}\.zip$/';
    private const FILE_RE  = '~^uploads/(?:[A-Za-z0-9_\-][A-Za-z0-9_.\-]*/)*[A-Za-z0-9_\-][A-Za-z0-9_.\-]*\.(?:jpe?g|png|gif|webp|pdf|docx?|xlsx?|pptx?|zip)$~i';
    /** นามสกุลอันตรายที่ซ่อนกลางชื่อไฟล์ เช่น a.php.jpg (บางเซิร์ฟเวอร์รันเป็นสคริปต์) */
    private const DANGER_RE = '~\.(?:php\d?|phtml|phar|pl|py|cgi|sh|html?)(?:\.|$)~i';
    private const MAX_FILES = 100000;

    /* ------------------------------ คลังไฟล์ ------------------------------ */

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/transfer';
        if (!is_dir($d) && !@mkdir($d, 0770, true) && !is_dir($d)) {
            throw new RuntimeException('สร้างโฟลเดอร์ storage/transfer/ ไม่ได้ — ตรวจสิทธิ์เขียนของโฟลเดอร์ storage/');
        }
        return $d;
    }

    /** path ของไฟล์ในคลัง หรือ null ถ้าชื่อไม่ถูกต้อง/ไม่มีไฟล์ */
    public static function path(string $name): ?string
    {
        if (!preg_match(self::NAME_RE, $name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    public static function newName(string $kind): string
    {
        return $kind . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
    }

    /** @return list<array{name: string, kind: string, bytes: int, at: int}> ใหม่ไปเก่า */
    public static function files(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.zip') ?: [] as $p) {
            $n = basename($p);
            if (preg_match(self::NAME_RE, $n, $m)) {
                $out[] = ['name' => $n, 'kind' => $m[1], 'bytes' => (int) filesize($p), 'at' => (int) filemtime($p)];
            }
        }
        usort($out, fn($a, $b) => $b['at'] <=> $a['at']);
        return $out;
    }

    /** ลบไฟล์อัปโหลดที่ค้างเกิน 1 วัน */
    public static function cleanParts(): void
    {
        foreach (glob(self::dir() . '/*.part') ?: [] as $p) {
            if (filemtime($p) < time() - 86400) {
                @unlink($p);
            }
        }
    }

    /* ------------------------------ ส่งออก ------------------------------ */

    /**
     * @param list<string> $sets
     * @param bool $withFiles false = ข้อมูลในตารางเท่านั้น (สำรองก่อนนำเข้า — การนำเข้าไม่ลบไฟล์ใน uploads/)
     * @return string ชื่อไฟล์ในคลัง
     */
    public static function export(array $sets, string $by, string $kind = 'export', bool $withFiles = true): string
    {
        self::needZip();
        $sets = array_values(array_intersect(array_keys(self::SETS), $sets));
        if (!$sets) {
            throw new RuntimeException('กรุณาเลือกข้อมูลอย่างน้อย 1 รายการ');
        }
        $name = self::newName($kind);
        $tmp  = self::dir() . '/' . $name . '.part';
        $zip  = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('สร้างไฟล์ zip ไม่ได้ — ตรวจสิทธิ์เขียนของ storage/transfer/');
        }
        $scratch = [];
        try {
            $counts = [];
            foreach (self::tables($sets) as $t) {
                $file = $scratch[] = (string) tempnam(sys_get_temp_dir(), 'exp');
                $h    = fopen($file, 'wb');
                $n    = 0;
                $st   = Database::run("SELECT * FROM `{$t}`");
                while ($row = $st->fetch()) {
                    if ($t === 'settings' && in_array($row['key'], self::PRIVATE_SETTINGS, true)) {
                        continue;
                    }
                    fwrite($h, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n");
                    $n++;
                }
                fclose($h);
                $zip->addFile($file, "data/{$t}.jsonl");
                $counts[$t] = $n;
            }
            $files = $withFiles && in_array('files', $sets, true) ? self::uploadFiles() : [];
            foreach ($files as $rel) {
                $zip->addFile(BASE_PATH . '/' . $rel, $rel);
                $zip->setCompressionName($rel, ZipArchive::CM_STORE);   // รูป/PDF บีบอัดอยู่แล้ว
            }
            $mig = array_keys((new Migrator(Database::pdo(), BASE_PATH . '/migrations'))->applied());
            $zip->addFromString('manifest.json', json_encode([
                'format' => self::FORMAT, 'version' => self::VERSION, 'created_at' => date('c'), 'by' => $by,
                'site' => Settings::get('site_name'), 'sets' => $sets, 'counts' => $counts, 'files' => count($files), 'migrations' => $mig,
                // ใช้จับคู่ผู้เขียน/หน่วยงานกับเครื่องปลายทาง ซึ่งอาจมี id ต่างกัน
                'refs' => [
                    'users' => (object) array_column(Database::all('SELECT id, username FROM users'), 'username', 'id'),
                    'units' => (object) array_column(Database::all('SELECT id, slug FROM units'), 'slug', 'id'),
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if (!@$zip->close()) {
                throw new RuntimeException('บันทึกไฟล์ zip ไม่สำเร็จ — พื้นที่ดิสก์อาจไม่พอ');
            }
            $final = self::dir() . '/' . $name;
            if (!rename($tmp, $final)) {
                throw new RuntimeException('บันทึกไฟล์ zip ไม่สำเร็จ');
            }
            @chmod($final, 0660);
            return $name;
        } catch (Throwable $ex) {
            @unlink($tmp);
            throw $ex;
        } finally {
            array_map(fn($f) => @unlink($f), $scratch);
        }
    }

    /* ------------------------------ นำเข้า ------------------------------ */

    /** อ่านและตรวจไฟล์ส่งออก — โยน RuntimeException ถ้าใช้ไม่ได้ */
    public static function inspect(string $path): array
    {
        $zip = self::open($path);
        try {
            return self::manifest($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * นำเข้า — แทนที่ข้อมูลของชุดที่เลือกทั้งหมด (ผู้ใช้: เพิ่ม/อัปเดตตามชื่อผู้ใช้ ไม่ลบบัญชีเดิม)
     * @param list<string> $sets
     * @param bool $files false = แตกไฟล์ไว้แล้วด้วย extractStep()
     * @return array{rows: array<string, int>, files: int, skipped: int}
     */
    public static function import(string $path, array $sets, array $me, bool $files = true): array
    {
        $zip = self::open($path);
        $db  = Database::pdo();
        try {
            [$man, $sets] = self::importable($zip, $sets);
            $nFiles = $skipped = 0;
            if ($files && in_array('files', $sets, true)) {
                ['files' => $nFiles, 'skipped' => $skipped] = self::extractFiles($zip);
            }

            $rows = [];
            $db->exec('SET FOREIGN_KEY_CHECKS = 0');
            $db->beginTransaction();
            try {
                // หน่วยงานของผู้ใช้เดิมผูกด้วย id จึงจำเป็น slug ไว้ก่อนแทนที่ตาราง units
                $userUnits = in_array('units', $sets, true)
                    ? Database::all('SELECT u.id, n.slug FROM users u JOIN units n ON n.id = u.unit_id') : [];
                $tables = self::tables($sets);
                usort($tables, fn($a, $b) => self::order($a) <=> self::order($b));   // units และ users ก่อน เพื่อจับคู่ id
                foreach ($tables as $t) {
                    $rows[$t] = self::importTable($zip, $t, $man['refs'], $me);
                    if ($t === 'units') {
                        $ids = self::unitIds();
                        foreach ($userUnits as $x) {
                            Database::run('UPDATE users SET unit_id = ? WHERE id = ?', [$ids[$x['slug']] ?? null, $x['id']]);
                        }
                        // ข่าวเดิมที่ไม่ได้นำเข้าด้วย และหน่วยงานถูกแทนที่แล้ว
                        Database::run('UPDATE news SET unit_id = NULL WHERE unit_id IS NOT NULL AND unit_id NOT IN (SELECT id FROM units)');
                    }
                }
                $db->commit();
            } catch (Throwable $ex) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $ex;
            } finally {
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
            return ['rows' => $rows, 'files' => $nFiles, 'skipped' => $skipped];
        } finally {
            $zip->close();
        }
    }

    /** ตรวจว่านำเข้าได้ @return array{0: array, 1: list<string>} [manifest, ชุดข้อมูลที่จะนำเข้า] */
    private static function importable(ZipArchive $zip, array $sets): array
    {
        $man  = self::manifest($zip);
        $sets = array_values(array_intersect($man['sets'], $sets));
        if (!$sets) {
            throw new RuntimeException('กรุณาเลือกข้อมูลอย่างน้อย 1 รายการ');
        }
        $miss = array_diff($man['migrations'], array_keys((new Migrator(Database::pdo(), BASE_PATH . '/migrations'))->applied()));
        if ($miss) {
            throw new RuntimeException('โครงสร้างฐานข้อมูลของเครื่องนี้เก่ากว่าไฟล์ที่นำเข้า — อัปเดตระบบและรัน Migrations ก่อน (ขาด ' . implode(', ', $miss) . ')');
        }
        return [$man, $sets];
    }

    /**
     * แตกไฟล์ทีละช่วงเวลา (พร็อกซีอย่าง Cloudflare ตัดคำขอที่นานเกินราว 100 วินาที) — เรียกซ้ำด้วย next จนเป็น null
     * @return array{files: int, skipped: int, next: ?int, total: int}
     */
    public static function extractStep(string $path, array $sets, int $from, int $seconds = 20): array
    {
        $zip = self::open($path);
        try {
            [, $sets] = self::importable($zip, $sets);
            return in_array('files', $sets, true) ? self::extractFiles($zip, max(0, $from), $seconds) : ['files' => 0, 'skipped' => 0, 'next' => null, 'total' => 0];
        } finally {
            $zip->close();
        }
    }

    private static function importTable(ZipArchive $zip, string $t, array $refs, array $me): int
    {
        $h = $zip->getStream("data/{$t}.jsonl");
        if (!$h) {
            throw new RuntimeException("ไฟล์ไม่มีข้อมูลตาราง {$t}");
        }
        $cols    = array_column(Database::all('SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?', [$t]), 'c');
        $userIds = array_column(Database::all('SELECT id, username FROM users'), 'id', 'username');
        $unitIds = self::unitIds();
        $mapUser = fn($id) => $id === null ? null : (int) ($userIds[$refs['users'][(string) $id] ?? ''] ?? $me['id']);
        $mapUnit = fn($id) => $id === null ? null : ($unitIds[$refs['units'][(string) $id] ?? ''] ?? null);

        if (!in_array($t, ['settings', 'users'], true)) {
            Database::run("DELETE FROM `{$t}`");
        }
        $n = 0;
        while (($line = fgets($h)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            $row = json_decode($line, true);
            if (!is_array($row)) {
                throw new RuntimeException("ข้อมูลตาราง {$t} เสียหาย (บรรทัด " . ($n + 1) . ')');
            }
            $row = array_filter(array_intersect_key($row, array_flip($cols)), fn($v) => $v === null || is_scalar($v));
            foreach (['author_id', 'created_by'] as $k) {
                if (array_key_exists($k, $row)) {
                    $row[$k] = $mapUser($row[$k]);
                }
            }
            if (array_key_exists('unit_id', $row)) {
                $row['unit_id'] = $mapUnit($row['unit_id']);
            }
            if ($t === 'settings') {
                if (!isset($row['key']) || in_array($row['key'], self::PRIVATE_SETTINGS, true)) {
                    continue;
                }
                Settings::set((string) $row['key'], (string) ($row['value'] ?? ''));
            } elseif ($t === 'users') {
                unset($row['id'], $row['oa_user_id']);   // การผูกกับ RVC-ONE ให้ผู้ดูแลกำหนดในเว็บปลายทางเอง
                $name = (string) ($row['username'] ?? '');
                // ไม่แก้บัญชีที่กำลังนำเข้าอยู่ จะได้ไม่ล็อกตัวเองออกจากระบบ
                if ($name === '' || empty($row['password_hash']) || strcasecmp($name, $me['username']) === 0) {
                    continue;
                }
                $row['role'] = isset(Auth::ROLES[$row['role'] ?? '']) ? $row['role'] : 'editor';
                isset($userIds[$name]) ? Database::update('users', $row, (int) $userIds[$name]) : Database::insert('users', $row);
            } else {
                Database::insert($t, $row);
            }
            $n++;
        }
        fclose($h);
        return $n;
    }

    /**
     * แตกไฟล์ uploads/ — เขียนทับไฟล์ชื่อเดียวกัน ไม่ลบไฟล์อื่น · $seconds = 0 คือทำจนครบ
     * @return array{files: int, skipped: int, next: ?int, total: int}
     */
    private static function extractFiles(ZipArchive $zip, int $from = 0, int $seconds = 0): array
    {
        $end   = time() + $seconds;
        $done  = 0;
        $todo  = [];
        $bytes = 0;
        $skip  = [];   // ลำดับใน zip ของไฟล์ที่ข้าม
        for ($i = $from; $i < $zip->numFiles; $i++) {
            $s = $zip->statIndex($i);
            if (!$s || !str_starts_with($s['name'], 'uploads/') || str_ends_with($s['name'], '/')) {
                continue;
            }
            if (!self::safeUpload($s['name'])) {
                $skip[] = $i;
                continue;
            }
            $todo[$i] = [$s['name'], $s['size']];
            $bytes += $s['size'];
        }
        $free = @disk_free_space(BASE_PATH . '/uploads');
        if ($free !== false && $bytes > $free * 0.95) {
            throw new RuntimeException('พื้นที่ดิสก์ไม่พอ — ต้องการ ' . self::size($bytes) . ' เหลือ ' . self::size((int) $free));
        }
        foreach ($todo as $i => [$name, $size]) {
            if ($seconds && $done && time() >= $end) {
                return ['files' => $done, 'skipped' => count(array_filter($skip, fn($x) => $x < $i)), 'next' => $i, 'total' => $zip->numFiles];
            }
            $dest = BASE_PATH . '/' . $name;
            $dir  = dirname($dest);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException('สร้างโฟลเดอร์ ' . dirname($name) . ' ไม่ได้ — ตรวจสิทธิ์เขียนของ uploads/');
            }
            $in  = $zip->getStream($name);
            $out = @fopen($dest . '.tmp', 'wb');
            if (!$in || !$out) {
                throw new RuntimeException('เขียนไฟล์ ' . $name . ' ไม่ได้ — ตรวจสิทธิ์เขียนของ uploads/');
            }
            $got = stream_copy_to_stream($in, $out, $size + 1);   // ไม่เกินขนาดที่แจ้งไว้ กัน zip bomb
            fclose($in);
            fclose($out);
            if ($got !== $size || !rename($dest . '.tmp', $dest)) {
                @unlink($dest . '.tmp');
                throw new RuntimeException('ไฟล์ ' . $name . ' ใน zip เสียหาย');
            }
            $done++;
        }
        return ['files' => $done, 'skipped' => count($skip), 'next' => null, 'total' => $zip->numFiles];
    }

    /* ------------------------------ ภายใน ------------------------------ */

    private static function needZip(): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('เซิร์ฟเวอร์ยังไม่ได้เปิดส่วนขยาย zip ของ PHP');
        }
    }

    private static function open(string $path): ZipArchive
    {
        self::needZip();
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('เปิดไฟล์ zip ไม่ได้ — ไฟล์อาจเสียหายหรืออัปโหลดไม่ครบ');
        }
        if ($zip->numFiles > self::MAX_FILES) {
            $zip->close();
            throw new RuntimeException('ไฟล์ zip มีจำนวนไฟล์มากเกินไป');
        }
        return $zip;
    }

    private static function manifest(ZipArchive $zip): array
    {
        $m = json_decode((string) $zip->getFromName('manifest.json', 8_388_608), true);
        if (!is_array($m) || ($m['format'] ?? '') !== self::FORMAT) {
            throw new RuntimeException('ไฟล์นี้ไม่ใช่ไฟล์ส่งออกของเว็บไซต์นี้');
        }
        if ((int) ($m['version'] ?? 0) > self::VERSION) {
            throw new RuntimeException('ไฟล์นี้มาจากระบบรุ่นใหม่กว่า — กรุณาอัปเดตระบบก่อน');
        }
        $list = fn($v) => is_array($v) ? $v : [];
        return [
            'created_at' => (string) ($m['created_at'] ?? ''),
            'by'         => (string) ($m['by'] ?? ''),
            'site'       => (string) ($m['site'] ?? ''),
            'sets'       => array_values(array_intersect(array_keys(self::SETS), $list($m['sets'] ?? null))),
            'counts'     => array_map('intval', $list($m['counts'] ?? null)),
            'files'      => (int) ($m['files'] ?? 0),
            'migrations' => array_values(array_filter($list($m['migrations'] ?? null), 'is_string')),
            'refs'       => ['users' => $list($m['refs']['users'] ?? null), 'units' => $list($m['refs']['units'] ?? null)],
        ];
    }

    /** @return list<string> */
    private static function tables(array $sets): array
    {
        return array_merge(...array_map(fn($s) => self::SETS[$s][1], $sets));
    }

    private static function order(string $t): int
    {
        return ['units' => 0, 'users' => 1][$t] ?? 2;
    }

    private static function unitIds(): array
    {
        return array_map('intval', array_column(Database::all('SELECT id, slug FROM units'), 'id', 'slug'));
    }

    private static function safeUpload(string $rel): bool
    {
        return (bool) preg_match(self::FILE_RE, $rel) && !preg_match(self::DANGER_RE, $rel);
    }

    /** @return list<string> path แบบ relative ของไฟล์ใน uploads/ */
    private static function uploadFiles(): array
    {
        $base = BASE_PATH . '/uploads';
        if (!is_dir($base)) {
            return [];
        }
        $out = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $f) {
            $rel = 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            if ($f->isFile() && self::safeUpload($rel)) {
                $out[] = $rel;
            }
        }
        return $out;
    }

    public static function size(int $b): string
    {
        return $b >= 1073741824 ? number_format($b / 1073741824, 2) . ' GB' : ($b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, $b / 1024)) . ' KB');
    }
}
