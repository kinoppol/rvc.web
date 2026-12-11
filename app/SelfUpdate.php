<?php
declare(strict_types=1);

/**
 * อัปเดตระบบจาก git (fetch + reset --hard ไปที่ upstream)
 *
 * คำสั่ง git ทั้งหมดเขียนตายตัวและรันแบบ array (ไม่ผ่าน shell) — ห้ามรับ branch/remote จากผู้ใช้
 * ปิดได้ด้วย 'app' => ['self_update' => false] ใน config.php
 */
final class SelfUpdate
{
    private const SKIP_DIRS = ['storage', 'uploads', 'node_modules'];

    private string $root;
    private ?string $upstream = null;

    public function __construct()
    {
        $this->root = str_replace('\\', '/', BASE_PATH);
    }

    /** เหตุผลที่ใช้ปุ่มอัปเดตไม่ได้ (null = ใช้ได้) */
    public function unavailable(): ?string
    {
        if (($GLOBALS['config']['app']['self_update'] ?? true) === false) {
            return 'ปิดการอัปเดตผ่านหน้าเว็บไว้ใน config.php (self_update)';
        }
        if (!file_exists($this->root . '/.git')) {
            return 'ไม่พบโฟลเดอร์ .git — ระบบนี้ไม่ได้ติดตั้งด้วย git clone';
        }
        if (!function_exists('proc_open')) {
            return 'proc_open ถูกปิดใน php.ini (disable_functions)';
        }
        if ($this->git(['--version'], 10)['code'] !== 0) {
            return 'ไม่พบคำสั่ง git บนเซิร์ฟเวอร์';
        }
        $r = $this->git(['rev-parse', '--verify', 'HEAD'], 10);
        return $r['code'] === 0 ? null : 'อ่าน git repository ไม่ได้ — ' . $this->clean($r['out']);
    }

    /** ตรวจว่าบัญชีเว็บเขียนไฟล์ของระบบได้ครบ (เฉพาะ Linux) — คืนคำแนะนำถ้ามีปัญหา */
    public function permissionProblem(): ?string
    {
        if (PHP_OS_FAMILY === 'Windows' || !is_dir($this->root . '/.git')) {
            return null;
        }
        $bad = is_writable($this->root) ? null : '.';
        if ($bad === null) {
            $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
                fn(SplFileInfo $f) => !in_array($this->rel($f), self::SKIP_DIRS, true)
            ), RecursiveIteratorIterator::SELF_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($it as $f) {
                $rel = $this->rel($f);
                // git แทนที่ไฟล์ด้วยการลบแล้วสร้างใหม่ จึงต้องเขียน "โฟลเดอร์" ได้
                // ส่วนใน .git บางไฟล์ถูกเขียนต่อท้าย (object เป็น read-only โดยปกติ)
                $matters = !$f->isLink() && ($f->isDir() || (str_starts_with($rel, '.git/') && !str_starts_with($rel, '.git/objects/')));
                if ($matters && !$f->isWritable()) {
                    $bad = $rel;
                    break;
                }
            }
        }
        if ($bad === null) {
            return null;
        }
        $web = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? 'www-data') : 'www-data';
        return "บัญชี {$web} เขียนไฟล์ของระบบได้ไม่ครบ (เช่น {$bad}) ให้ผู้ดูแลเซิร์ฟเวอร์รันคำสั่ง\nsudo chown -R {$web}:{$web} " . escapeshellarg($this->root);
    }

    /** สถานะปัจจุบัน — ไม่ใช้เครือข่าย (เทียบกับผล fetch ครั้งล่าสุด) */
    public function status(): array
    {
        $up    = $this->upstream();
        $dirty = $this->git(['status', '--porcelain', '--untracked-files=no'], 20);
        return [
            'current'  => $this->commits(['-1'])[0] ?? null,
            'branch'   => trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'], 10)['out']),
            'upstream' => $up,
            'dirty'    => $dirty['code'] === 0 ? array_values(array_filter(explode("\n", rtrim($dirty['out'])), fn($l) => trim($l) !== '')) : [],
            'behind'   => $this->commits(['-50', 'HEAD..' . $up]),
            'ahead'    => $this->commits(['-50', $up . '..HEAD']),
        ];
    }

    /** @return array{ok: bool, out: string, error: ?string} */
    public function fetch(): array
    {
        for ($try = 1; ; $try++) {
            $r   = $this->git(['fetch', '--prune', 'origin'], 60);
            $dns = str_contains($r['out'], 'Could not resolve host');
            if ($r['code'] === 0 || !$dns || $try >= 3) {
                break;
            }
            sleep(2);
        }
        return $this->result($r);
    }

    /** เปลี่ยนไฟล์ทั้งหมดให้ตรงกับ upstream — @return array{ok: bool, out: string, error: ?string} */
    public function apply(): array
    {
        $r = $this->git(['reset', '--hard', $this->upstream()], 120);
        if ($r['code'] === 0 && function_exists('opcache_reset')) {
            @opcache_reset();
        }
        clearstatcache();
        return $this->result($r);
    }

    /** กันการอัปเดตซ้อนกัน — คืน handle ที่ล็อกไว้ หรือ null ถ้ามีคนอื่นกำลังทำอยู่ */
    public function lock(): mixed
    {
        $h = @fopen($this->root . '/storage/logs/update.lock', 'c');
        return $h && flock($h, LOCK_EX | LOCK_NB) ? $h : null;
    }

    public function log(string $user, bool $ok, string $message, string $output = ''): void
    {
        $row = ['at' => date('Y-m-d H:i:s'), 'user' => $user, 'ok' => $ok, 'message' => $message, 'output' => mb_substr($output, 0, 4000)];
        @file_put_contents($this->logFile(), json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
    }

    /** ประวัติการอัปเดต ใหม่ไปเก่า */
    public function history(int $limit = 10): array
    {
        $lines = @file($this->logFile(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $rows  = array_map(fn($l) => json_decode($l, true), array_slice($lines, -$limit));
        return array_reverse(array_values(array_filter($rows, 'is_array')));
    }

    private function logFile(): string
    {
        return $this->root . '/storage/logs/update.log';
    }

    private function rel(SplFileInfo $f): string
    {
        return substr(str_replace('\\', '/', $f->getPathname()), strlen($this->root) + 1);
    }

    private function upstream(): string
    {
        if ($this->upstream === null) {
            $r = $this->git(['rev-parse', '--abbrev-ref', '@{u}'], 10);
            $this->upstream = $r['code'] === 0 && trim($r['out']) !== '' ? trim($r['out']) : 'origin/main';
        }
        return $this->upstream;
    }

    /** @return list<array{hash: string, date: string, author: string, subject: string}> */
    private function commits(array $args): array
    {
        $r = $this->git(['log', '--no-color', '--format=%h%x1f%cI%x1f%an%x1f%s', ...$args], 20);
        $out = [];
        if ($r['code'] === 0) {
            foreach (explode("\n", $r['out']) as $l) {
                $p = explode("\x1f", trim($l, "\r\n"));
                if (count($p) === 4) {
                    $out[] = ['hash' => $p[0], 'date' => $p[1], 'author' => $p[2], 'subject' => $p[3]];
                }
            }
        }
        return $out;
    }

    private function result(array $r): array
    {
        return ['ok' => $r['code'] === 0, 'out' => $this->clean($r['out']), 'error' => $r['code'] === 0 ? null : $this->explain($r)];
    }

    /** ตัดชื่อผู้ใช้/token ที่อาจฝังอยู่ใน URL ของ remote ก่อนแสดงหรือบันทึก */
    private function clean(string $out): string
    {
        return trim(preg_replace('~://[^/\s@]+@~', '://***@', $out) ?? '');
    }

    private function explain(array $r): string
    {
        $o   = $r['out'];
        $has = fn(string ...$s) => (bool) array_filter($s, fn($x) => stripos($o, $x) !== false);
        return match (true) {
            $r['timeout'] => 'คำสั่ง git ใช้เวลานานเกินกำหนด กรุณาลองใหม่อีกครั้ง',
            $has('Could not resolve host') => 'เซิร์ฟเวอร์แปลงชื่อโฮสต์ของ git ไม่ได้ (DNS) — ตรวจการเชื่อมต่ออินเทอร์เน็ตของเซิร์ฟเวอร์',
            $has('Failed to connect', 'Connection timed out', 'Connection refused') => 'เชื่อมต่อเซิร์ฟเวอร์ git ไม่ได้ — ตรวจไฟร์วอลล์ขาออกพอร์ต 443/22',
            $has('could not read Username', 'publickey', 'Authentication failed', 'Repository not found') => 'บัญชีเว็บไม่มีสิทธิ์อ่าน git repository — ตั้ง deploy key แบบอ่านอย่างเดียว',
            $has('index.lock') => 'มีคำสั่ง git อื่นทำงานค้างอยู่ (.git/index.lock) — รอสักครู่แล้วลองใหม่',
            $has('Permission denied', 'cannot open', 'unable to unlink', 'unable to create') => 'บัญชีเว็บไม่มีสิทธิ์เขียนไฟล์ของระบบ — แก้เจ้าของไฟล์ด้วย chown -R บนเซิร์ฟเวอร์',
            default => 'คำสั่ง git ทำงานไม่สำเร็จ',
        };
    }

    private function git(array $args, int $timeout): array
    {
        $env = getenv();
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['LC_ALL'] = 'C';
        if (PHP_OS_FAMILY !== 'Windows') {
            $env['PATH'] = ($env['PATH'] ?? '') ?: '/usr/local/bin:/usr/bin:/bin';
            $env['HOME'] = ($env['HOME'] ?? '') ?: $this->root . '/storage/logs';
        }
        return $this->run(['git', '-c', 'safe.directory=' . $this->root, '-c', 'core.quotepath=off', ...$args], $timeout, $env);
    }

    /** @return array{code: int, out: string, timeout: bool} */
    private function run(array $argv, int $timeout, array $env): array
    {
        $tmp  = (string) tempnam(sys_get_temp_dir(), 'upd');
        $proc = @proc_open($argv, [0 => ['pipe', 'r'], 1 => ['file', $tmp, 'w'], 2 => ['redirect', 1]], $pipes, $this->root, $env);
        if (!is_resource($proc)) {
            @unlink($tmp);
            return ['code' => -1, 'out' => 'เริ่มคำสั่ง git ไม่สำเร็จ', 'timeout' => false];
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $code     = -1;
        $timedOut = false;
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) {
                $code = (int) $st['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc);
                break;
            }
            usleep(20000);
        }
        proc_close($proc);
        $out = (string) file_get_contents($tmp);
        @unlink($tmp);
        return ['code' => $code, 'out' => $out, 'timeout' => $timedOut];
    }
}
