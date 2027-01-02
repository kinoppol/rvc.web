<?php
declare(strict_types=1);

/**
 * เชื่อมต่อ RVC-ONE: เข้าสู่ระบบแบบ SSO และซิงค์รายชื่อผู้ใช้ (server-to-server เท่านั้น)
 *
 *   - client_secret มาจาก env OA_CLIENT_SECRET, config.php ส่วน 'oa' หรือหน้าจัดการ (เข้ารหัสในตาราง settings) ตามลำดับ
 *     ค่าอื่นมีค่าเริ่มต้นด้านล่าง แก้ได้ใน config.php ส่วน 'oa' · ห้ามเขียน secret/โทเคนลง log
 *   - RVC-ONE ยืนยันว่าเป็นใครเท่านั้น สิทธิ์ในเว็บให้โดยผู้ดูแล ผูกด้วย users.oa_user_id = user.id ของ RVC-ONE
 *   - oa_users เก็บเฉพาะชื่อ แผนก ตำแหน่ง ประเภท สถานะ — ช่องอื่นที่ API ส่งมา (เลขบัตร เบอร์โทร ฯลฯ) ไม่บันทึก
 */
final class RvcOne
{
    private const DEFAULTS = [
        'client_id'     => 'web',
        'client_secret' => '',
        'authorize_url' => 'https://workspace.rvc.ac.th/oa/index.php',
        'verify_url'    => 'https://workspace.rvc.ac.th/oa/api/verify_token.php',
        'users_url'     => 'https://workspace.rvc.ac.th/oa/api/users.php',
        'redirect_uri'  => 'https://www.rvc.ac.th/auth/callback.php',
        'sync_types'    => 'staff',   // staff | student | all
    ];
    private const STATE_COOKIE = 'rvcweb_oa_state';
    private const STATE_TTL    = 600;
    private const PAGE_LIMIT   = 500;
    private const MAX_PAGES    = 1000;
    private const MAX_BYTES    = 32 * 1048576;
    public const TYPES = ['staff' => 'ครูและบุคลากร', 'student' => 'นักเรียนนักศึกษา'];

    /* ------------------------------ ค่าตั้ง ------------------------------ */

    private static ?string $trySecret = null;   // ค่าที่กำลังทดสอบก่อนบันทึก

    private static function cfg(string $key): string
    {
        if ($key === 'client_secret') {
            return self::$trySecret ?? self::secret()[0];
        }
        $v = (string) ($GLOBALS['config']['oa'][$key] ?? '');
        return $v !== '' ? $v : self::DEFAULTS[$key];
    }

    /** @return array{0: string, 1: string} [client_secret, ที่มา: env | config | admin | ''] */
    private static function secret(): array
    {
        if (($env = getenv('OA_CLIENT_SECRET')) !== false && $env !== '') {
            return [$env, 'env'];
        }
        if (($v = (string) ($GLOBALS['config']['oa']['client_secret'] ?? '')) !== '') {
            return [$v, 'config'];
        }
        $v = Ai::decrypt(Settings::get('oa_secret') ?: null);
        return [$v, $v !== '' ? 'admin' : ''];
    }

    public static function secretSource(): string
    {
        return self::secret()[1];
    }

    public static function saveSecret(string $secret): void
    {
        Settings::set('oa_secret', $secret === '' ? '' : Ai::encrypt($secret));
    }

    public static function clientId(): string
    {
        return self::cfg('client_id');
    }

    public static function redirectUri(): string
    {
        return self::cfg('redirect_uri');
    }

    /**
     * ทดสอบ client_id/client_secret ด้วยโทเคนปลอม — ถ้ารหัสถูก RVC-ONE จะปฏิเสธที่โทเคน ไม่ใช่ที่ตัวแอป
     * @return string ok | invalid | down
     */
    public static function probe(?string $secret = null): string
    {
        self::$trySecret = $secret;
        try {
            $r = self::request(self::cfg('verify_url'), ['token_id' => '1_1', 'token_key' => str_repeat('0', 64)], 15);
        } catch (RuntimeException) {
            return 'down';
        } finally {
            self::$trySecret = null;
        }
        if (($r['json']['error'] ?? '') === 'invalid_client') {
            return 'invalid';
        }
        return in_array($r['status'], [200, 400, 401], true) && ($r['json']['valid'] ?? null) === false ? 'ok' : 'down';
    }

    public static function configured(): bool
    {
        return self::cfg('client_secret') !== '';
    }

    /** ติดตั้ง migration แล้วหรือยัง */
    public static function ready(): bool
    {
        static $ok = null;
        try {
            return $ok ??= Database::tableExists(Database::pdo(), 'oa_users');
        } catch (Throwable) {
            return false;
        }
    }

    public static function ssoEnabled(): bool
    {
        return self::configured() && self::ready();
    }

    public static function syncTypes(): string
    {
        $t = self::cfg('sync_types');
        return in_array($t, ['staff', 'student', 'all'], true) ? $t : 'staff';
    }

    /* ------------------------------ SSO ------------------------------ */

    /**
     * เริ่มเข้าสู่ระบบ: เก็บ state แล้วคืนที่อยู่ของ RVC-ONE
     * RVC-ONE ส่งผลกลับเป็น POST ข้ามโดเมน คุกกี้ session (SameSite=Lax) จึงไม่ถูกส่งมาด้วย — ใช้คุกกี้เฉพาะกิจอายุสั้นแทน
     */
    public static function begin(?string $next): string
    {
        $state = bin2hex(random_bytes(32));
        self::stateCookie($state . '.' . rtrim(strtr(base64_encode(substr((string) $next, 0, 500)), '+/', '-_'), '='), time() + self::STATE_TTL);
        $url = self::cfg('authorize_url');
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query([
            'client_id' => self::cfg('client_id'), 'redirect_uri' => self::cfg('redirect_uri'), 'state' => $state,
        ]);
    }

    /** อ่านและล้าง state ที่เก็บไว้ @return array{0: string, 1: ?string} [state, หน้าที่จะไปต่อ] */
    public static function takeState(): array
    {
        $raw = $_COOKIE[self::STATE_COOKIE] ?? '';
        if (!is_string($raw) || $raw === '') {
            return ['', null];
        }
        self::stateCookie('', time() - 3600);
        [$state, $next] = explode('.', $raw, 2) + [1 => ''];
        $next = base64_decode(strtr($next, '-_', '+/'), true);
        return [$state !== '' ? $state : '-', $next !== false && $next !== '' ? $next : null];
    }

    /** ไม่มี state ทั้งสองฝั่ง = เปิดจากหน้า Workspace ของ RVC-ONE (ถูกต้อง) นอกนั้นต้องตรงกัน */
    public static function stateOk(string $stored, string $posted): bool
    {
        return $stored === '' ? $posted === '' : hash_equals($stored, $posted);
    }

    private static function stateCookie(string $value, int $expires): void
    {
        // SameSite=None ต้องคู่กับ Secure เสมอ
        setcookie(self::STATE_COOKIE, $value, ['expires' => $expires, 'path' => base_url() . '/auth/', 'secure' => true, 'httponly' => true, 'samesite' => 'None']);
    }

    /**
     * ตรวจโทเคนกับ RVC-ONE
     * @return array|null ข้อมูลผู้ใช้ (มี id เสมอ) หรือ null ถ้าโทเคนใช้ไม่ได้
     * @throws RuntimeException เมื่อติดต่อ RVC-ONE ไม่ได้ หรือค่าการเชื่อมต่อผิด
     */
    public static function verify(string $tokenId, string $tokenKey): ?array
    {
        if (!preg_match('/^\d{1,12}_\d{1,12}$/', $tokenId) || !preg_match('/^[a-f0-9]{64}$/i', $tokenKey)) {
            return null;
        }
        $r = self::request(self::cfg('verify_url'), ['token_id' => $tokenId, 'token_key' => $tokenKey], 15);
        $j = $r['json'];
        if (($j['error'] ?? '') === 'invalid_client') {
            throw new RuntimeException('RVC-ONE ไม่รับ client_id/client_secret ของเว็บ');
        }
        if ($r['status'] === 200 && ($j['valid'] ?? null) === true) {
            if (self::id($j['user']['id'] ?? null) === null) {
                throw new RuntimeException('RVC-ONE ตอบโดยไม่มีรหัสผู้ใช้');
            }
            return $j['user'];
        }
        if (in_array($r['status'], [200, 400, 401], true) && ($j['valid'] ?? null) === false) {
            return null;
        }
        throw new RuntimeException('ตรวจโทเคนไม่สำเร็จ (HTTP ' . $r['status'] . ')');
    }

    /** บัญชีเว็บที่ผูกกับผู้ใช้ RVC-ONE และใช้งานได้ — ไม่สร้างบัญชีให้เอง */
    public static function account(array $user): ?int
    {
        $id = Database::value(
            "SELECT u.id FROM users u LEFT JOIN oa_users o ON o.id = u.oa_user_id
              WHERE u.oa_user_id = ? AND u.is_active = 1 AND COALESCE(o.status, 'active') = 'active'", [self::id($user['id'] ?? null)]);
        return $id === null ? null : (int) $id;
    }

    /* ------------------------------ ซิงค์รายชื่อ ------------------------------ */

    /**
     * ซิงค์หนึ่งรอบ — $full = ดึงทั้งหมด ไม่เช่นนั้นดึงเฉพาะที่เปลี่ยนตั้งแต่รอบก่อน
     * @return array|null ผลของรอบ หรือ null ถ้ามีรอบอื่นกำลังทำงาน
     * @throws RuntimeException เมื่อล้มกลางทาง (since ไม่ขยับ รอบหน้าดึงช่วงเดิมซ้ำ)
     */
    public static function sync(bool $full = false): ?array
    {
        if (!self::configured()) {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า client_secret ของ RVC-ONE');
        }
        $lock = substr('rvcone:' . Database::value('SELECT DATABASE()'), 0, 64);
        if ((int) Database::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return null;
        }
        $types = self::syncTypes();
        $saved = json_decode(Settings::get('oa_since'), true);
        // เปลี่ยนประเภทที่ดึง หรือตารางว่าง (เช่น ย้ายเครื่อง) ต้องเริ่มดึงใหม่ทั้งหมด
        $since = !$full && is_array($saved) && ($saved['types'] ?? '') === $types && Database::value('SELECT 1 FROM oa_users LIMIT 1')
            ? (string) ($saved['since'] ?? '') : '';
        $start = time();
        $base  = ['mode' => $since === '' ? 'full' : 'incremental', 'started_at' => date('Y-m-d H:i:s', $start)];
        self::saveResult($base + ['running' => true]);
        try {
            try {
                $sum = self::round($types, $since);
            } catch (UnexpectedValueException) {   // bad_cursor → เริ่มรอบใหม่จากหน้าแรกหนึ่งครั้ง
                $sum = self::round($types, $since);
            }
            Settings::set('oa_since', (string) json_encode(['since' => $sum['server_time'], 'types' => $types]));
            $res = $base + $sum + ['ok' => true, 'seconds' => time() - $start];
            self::saveResult($res);
            self::log(sprintf('%s สำเร็จ: ได้รับ %d เพิ่ม %d อัปเดต %d ระงับ %d ปิดบัญชีเว็บ %d', $res['mode'], $res['received'], $res['added'], $res['updated'], $res['suspended'], $res['disabled']));
            return $res;
        } catch (Throwable $ex) {
            self::saveResult($base + ['ok' => false, 'error' => $ex instanceof PDOException ? 'บันทึกฐานข้อมูลไม่สำเร็จ' : $ex->getMessage(), 'seconds' => time() - $start]);
            self::log($base['mode'] . ' ล้มเหลว: ' . $ex->getMessage());
            throw $ex instanceof RuntimeException && !$ex instanceof PDOException ? $ex : new RuntimeException('ซิงค์ไม่สำเร็จ ดูรายละเอียดใน storage/logs', 0, $ex);
        } finally {
            Database::run('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** ผลของรอบล่าสุด (running = กำลังทำงานจริง ตรวจจากล็อก) */
    public static function lastResult(): array
    {
        $r = json_decode((string) Database::value("SELECT `value` FROM settings WHERE `key` = 'oa_last'"), true);
        $r = is_array($r) ? $r : [];
        $busy = Database::value('SELECT IS_USED_LOCK(?)', [substr('rvcone:' . Database::value('SELECT DATABASE()'), 0, 64)]) !== null;
        if (!$busy && !empty($r['running'])) {
            $r['ok'] = false;
            $r['error'] = 'รอบก่อนหยุดกลางทาง';
        }
        $r['running'] = $busy;
        return $r;
    }

    /** ดึงทุกหน้าของหนึ่งรอบแล้ว upsert ทีละหน้า */
    private static function round(string $types, string $since): array
    {
        $sum    = ['received' => 0, 'added' => 0, 'updated' => 0, 'suspended' => 0, 'disabled' => 0, 'kept_admin' => 0, 'server_time' => ''];
        $query  = ['type' => $types, 'limit' => self::PAGE_LIMIT] + ($since !== '' ? ['since' => $since] : []);
        $seen   = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            // หน้าแรกอาจรอหลายนาที เพราะ RVC-ONE ดึงข้อมูลจาก RMS ใหม่ก่อนตอบ
            $j = self::fetchPage($query, $page === 1 ? 330 : 60);
            foreach (self::save($j['users']) as $k => $n) {
                $sum[$k] += $n;
            }
            $sum['server_time'] = $sum['server_time'] ?: $j['server_time'];
            if (!$j['has_more']) {
                return $sum;
            }
            if (isset($seen[$j['next_cursor']])) {
                throw new RuntimeException('RVC-ONE ส่ง cursor ซ้ำ');
            }
            $seen[$j['next_cursor']] = true;
            $query = ['cursor' => $j['next_cursor'], 'limit' => self::PAGE_LIMIT];
        }
        throw new RuntimeException('จำนวนหน้ามากผิดปกติ');
    }

    private static function fetchPage(array $query, int $timeout): array
    {
        for ($try = 1; ; $try++) {
            try {
                $r = self::request(self::cfg('users_url'), $query, $timeout);
                $temporary = $r['status'] === 429 || $r['status'] >= 500;
                $err = 'HTTP ' . $r['status'];
            } catch (RuntimeException $ex) {
                [$r, $temporary, $err] = [null, true, $ex->getMessage()];
            }
            if (!$temporary || $try >= 3) {
                break;
            }
            sleep($try * 2);
        }
        $j    = $r['json'] ?? [];
        $code = preg_replace('/[^a-z_]/', '', (string) ($j['error'] ?? ''));
        if ($code === 'bad_cursor') {
            throw new UnexpectedValueException('bad_cursor');
        }
        if (!$r || $r['status'] !== 200 || ($j['ok'] ?? null) !== true) {
            throw new RuntimeException(match ($code) {
                'invalid_client'   => 'RVC-ONE ไม่รับ client_id/client_secret หรือแอปถูกปิดใช้งาน',
                'sync_disabled'    => 'ยังไม่ได้เปิดสิทธิ์ซิงค์ผู้ใช้ให้แอปนี้ใน RVC-ONE',
                'type_not_allowed' => 'แอปนี้ไม่ได้รับอนุญาตให้ดึงผู้ใช้ประเภท ' . self::syncTypes(),
                default            => 'ดึงรายชื่อจาก RVC-ONE ไม่สำเร็จ (' . trim($err . ' ' . $code) . ')',
            });
        }
        $more = $j['has_more'] ?? null;
        if (!is_array($j['users'] ?? null) || !is_bool($more) || strtotime((string) ($j['server_time'] ?? '')) === false
            || ($more && (!is_string($j['next_cursor'] ?? null) || $j['next_cursor'] === ''))) {
            throw new RuntimeException('รูปแบบข้อมูลจาก RVC-ONE ไม่ถูกต้อง');
        }
        return $j;
    }

    /** upsert หนึ่งหน้า (ทำซ้ำได้ผลเท่าเดิม) และปิดบัญชีเว็บของผู้ที่ถูกระงับ */
    private static function save(array $users): array
    {
        $n    = ['received' => count($users), 'added' => 0, 'updated' => 0, 'suspended' => 0, 'disabled' => 0, 'kept_admin' => 0];
        $rows = [];
        foreach ($users as $u) {
            $id     = self::id(is_array($u) ? $u['id'] ?? null : null);
            $status = (string) ($u['status'] ?? '');
            if ($id === null || !in_array($status, ['active', 'suspended'], true)) {
                throw new RuntimeException('ข้อมูลผู้ใช้จาก RVC-ONE ไม่ถูกต้อง');
            }
            $s  = fn (string $k, int $max): string => mb_substr(trim(is_scalar($u[$k] ?? null) ? (string) $u[$k] : ''), 0, $max);
            $ts = strtotime($s('updated_at', 40));
            $rows[$id] = [$id, $s('first_name', 120), $s('last_name', 120), $s('department', 190), $s('position', 190), $s('user_type', 20), $status, $ts ? date('Y-m-d H:i:s', $ts) : null];
        }
        if (!$rows) {
            return $n;
        }
        $in  = implode(',', array_keys($rows));   // ตัวเลขล้วนจาก self::id()
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $old = array_column(Database::all("SELECT id, status FROM oa_users WHERE id IN ($in)"), 'status', 'id');
            $st  = $pdo->prepare('INSERT INTO oa_users (id, first_name, last_name, department, position, user_type, status, remote_updated_at) VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name), department = VALUES(department), position = VALUES(position),
                    user_type = VALUES(user_type), status = VALUES(status), remote_updated_at = VALUES(remote_updated_at)');
            foreach ($rows as $id => $r) {
                $st->execute($r);
                if (!isset($old[$id])) {
                    $n['added']++;
                } elseif ($st->rowCount() > 0) {
                    $n['updated']++;
                }
                if ($r[6] === 'suspended' && ($old[$id] ?? '') !== 'suspended') {
                    $n['suspended']++;
                }
            }
            foreach (Database::all("SELECT u.id, u.role FROM users u JOIN oa_users o ON o.id = u.oa_user_id WHERE o.id IN ($in) AND o.status = 'suspended' AND u.is_active = 1") as $u) {
                // ต้องเหลือผู้ดูแลอย่างน้อย 1 คน ไม่เช่นนั้นจะไม่มีใครเข้าระบบได้ (SSO ของคนนี้ยังถูกปฏิเสธ)
                if ($u['role'] === 'admin' && (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1") <= 1) {
                    $n['kept_admin']++;
                    continue;
                }
                Database::update('users', ['is_active' => 0], (int) $u['id']);
                $n['disabled']++;
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return $n;
    }

    /* ------------------------------ ภายใน ------------------------------ */

    private static function id(mixed $v): ?int
    {
        $v = is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : 0;
        return $v > 0 && $v <= 4294967295 ? $v : null;
    }

    private static function saveResult(array $r): void
    {
        Settings::set('oa_last', (string) json_encode($r, JSON_UNESCAPED_UNICODE));
    }

    private static function log(string $msg): void
    {
        @file_put_contents(BASE_PATH . '/storage/logs/oa-sync-' . date('Y-m') . '.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    }

    /** POST พร้อม HTTP Basic @return array{status: int, json: array} */
    private static function request(string $url, array $post, int $timeout): array
    {
        $local = in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true);   // ใช้ทดสอบในเครื่อง
        $body  = '';
        $ch    = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($post),
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_USERNAME       => self::cfg('client_id'),
            CURLOPT_PASSWORD       => self::cfg('client_secret'),
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'rvc-web-oa/1.0',
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => $local ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
            CURLOPT_ENCODING       => '',
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $ok     = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err    = curl_error($ch);
        if (!$ok) {
            throw new RuntimeException('ติดต่อ RVC-ONE ไม่ได้: ' . $err);
        }
        $j = json_decode($body, true);
        return ['status' => $status, 'json' => is_array($j) ? $j : []];
    }
}
