<?php
declare(strict_types=1);

/**
 * อ่านเนื้อหาจากหน้า Vue ที่คอมไพล์แล้วของเว็บเดิม (ใช้โดย LegacySite::page)
 *
 * เนื้อหาของหน้าอยู่ได้ 3 ที่: ข้อความในเทมเพลต · รูปภาพ (src เป็น path หรือโมดูล webpack) · ตัวแปรใน data()
 * เช่น รายการกฎหมาย แผนกวิชา อำนาจหน้าที่ — ไล่อ่านตามลำดับที่ปรากฏในเทมเพลต แล้วแปลงเป็นข้อความรูปแบบของเว็บนี้
 */
final class LegacyPage
{
    private const FILE_RE  = '~\.(pdf|docx?|xlsx?|pptx?|zip)(\?.*)?$~i';
    private const IMAGE_RE = '~\.(jpe?g|png|gif|webp)(\?.*)?$~i';

    /** คีย์ใน data() ที่เป็นค่าตกแต่ง ไม่ใช่เนื้อหา */
    private const SKIP_KEYS = ['icon', 'image', 'img', 'color', 'class', 'id', 'key', 'value', 'headers', 'align', 'width', 'name_en', 'avatar'];

    private string $src;
    private int $pos = 0;

    private function __construct(string $src, int $pos)
    {
        $this->src = $src;
        $this->pos = $pos;
    }

    /**
     * @param string $js     โค้ดของ chunk
     * @param string $site   ที่อยู่เว็บเดิม เช่น http://www.rvc.ac.th
     * @param string $assets ที่อยู่โฟลเดอร์ _nuxt/
     * @return array{head:string, text:string, map:string} map = ลิงก์ฝัง Google Maps · text ใช้ URL เต็มของเว็บเดิม (ยังไม่ทำสำเนาไฟล์)
     */
    public static function read(string $js, string $site, string $assets): array
    {
        $images = [];
        if (preg_match_all('~(\d+):function\(\w+,\w+,\w+\)\{\w+\.exports=\w+\.p\+"([^"]+)"\}~', $js, $m, PREG_SET_ORDER)) {
            foreach ($m as $i) {
                $images[(int) $i[1]] = $assets . $i[2];
            }
        }
        $data = self::data($js);
        $head = preg_match('~head:\{title:"((?:[^"\\\\]|\\\\.)*)"~', $js, $hm) ? self::unescape($hm[1]) : '';

        $out     = [];      // บล็อก [ชนิด, ข้อความ] ชนิด: h หัวข้อ · p ย่อหน้า · li รายการ · img รูป · raw ข้อความสำเร็จ
        $open    = 'p';     // ชนิดของแท็กที่เปิดล่าสุด
        $fresh   = true;    // เริ่มบล็อกใหม่หรือยัง
        $href    = null;    // ลิงก์ที่รอข้อความ
        $used    = [];
        $add = function (string $text, bool $link = false) use (&$out, &$open, &$fresh): void {
            $last = count($out) - 1;
            if (!$fresh && $last >= 0 && $out[$last][0] === $open) {
                $out[$last][1] .= ($open === 'p' ? "\n" : ' ') . $text;
            } else {
                $out[] = [$open === 'h' && $link ? 'p' : $open, $text];
            }
            $fresh = false;
        };
        $flush = function () use (&$href, $add): void {
            if ($href !== null) {
                $add(preg_match(self::FILE_RE, $href) ? '[ดาวน์โหลดเอกสาร](' . $href . ')' : $href, true);
                $href = null;
            }
        };
        $re = '~(?<tag>\b\w+\("(?:h[1-6]|p|li|ul|ol|tr|div|table)")'
            . '|_v\("(?<text>(?:[^"\\\\]|\\\\.)*)"\)'
            . '|\bhref:"(?<href>(?:[^"\\\\]|\\\\.)*)"'
            . '|\bopen\w+\("(?<open>(?:https?:)?/[^"]+)"\)'
            . '|\b(?:src|data):(?:\w+\((?<mod>\d+)\)|"(?<src>[^"]+)")'
            . '|_l\(\w+\.(?<loop>\w+),'
            . '|(?:_s\(|innerHTML:|\bdata:)\w+\.(?<var>\w+)\b~u';
        // เฉพาะส่วนเทมเพลต (หลัง _self._c) — ข้ามโค้ดของคอมโพเนนต์กลาง
        $tpl = (int) strpos($js, '_self._c');
        preg_match_all($re, substr($js, $tpl), $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($tokens as $t) {
            if ($t['tag'] !== null) {
                $flush();
                preg_match('~"(\w+)"~', $t['tag'], $tm);
                $open  = match (true) { in_array($tm[1], ['h1', 'h2', 'h3'], true) => 'h', $tm[1] === 'li' => 'li', default => 'p' };
                $fresh = true;
            } elseif ($t['text'] !== null) {
                $s = trim(preg_replace('/[\s\x{200B}]+/u', ' ', self::unescape($t['text'])) ?? '');
                if ($s === '' || !preg_match('/\p{L}|\d/u', $s) || str_starts_with($s, 'mdi-') || ($s === 'ดาวน์โหลด' && $href === null)) {
                    continue;
                }
                if ($href !== null) {
                    $s = $s === $href ? $href : '[' . strtr($s, '[]', '()') . '](' . $href . ')';
                    $href = null;
                    $add($s, true);
                } else {
                    $add($s);
                }
            } elseif (($u = $t['href'] ?? $t['open']) !== null) {
                $flush();
                $u = self::unescape($u);
                if (preg_match('~^https?://~i', $u)) {
                    $href = $u;
                } elseif (str_starts_with($u, '/') && preg_match(self::FILE_RE, $u)) {
                    $href = $site . $u;
                }
            } elseif ($t['mod'] !== null || $t['src'] !== null) {
                $u = $t['mod'] !== null ? ($images[(int) $t['mod']] ?? '') : $t['src'];
                $u = str_starts_with($u, '/') ? $site . $u : $u;
                if (preg_match('~^https?://~i', $u) && preg_match(self::IMAGE_RE, $u) && !($t['mod'] !== null && preg_match('~\.gif$~i', $u))) {   // gif ในโมดูล = ไอคอนตกแต่ง
                    $out[] = ['img', $u];
                    $fresh = true;
                } elseif (preg_match('~^https?://~', $u) && preg_match(self::FILE_RE, $u)) {
                    $out[] = ['li', '[เปิดเอกสาร](' . $u . ')'];
                    $fresh = true;
                }
            } else {
                $key = $t['loop'] ?? $t['var'];
                if (!array_key_exists((string) $key, $data) || isset($used[$key])) {
                    continue;
                }
                $used[$key] = true;
                $v = $data[$key];
                if ($t['loop'] === null && is_string($v) && !self::isUrl($v) && !str_contains($v, '<')) {
                    if (trim($v) !== '') {
                        $add(trim($v));
                    }
                } elseif (($txt = self::dataText($v, $site)) !== '') {
                    $flush();
                    $out[] = ['raw', $txt];
                    $fresh = true;
                }
            }
        }
        $flush();
        // ตัวแปรที่เทมเพลตไม่ได้อ้างตรงๆ (เช่น ไฟล์ที่เปิดผ่านปุ่ม) — เก็บเฉพาะลิงก์และรายการ
        foreach ($data as $k => $v) {
            if (!isset($used[$k]) && (is_array($v) || (is_string($v) && self::isUrl($v))) && !in_array($k, self::SKIP_KEYS, true)
                && ($txt = self::dataText($v, $site)) !== '') {
                $out[] = ['raw', $txt];
            }
        }
        $map = preg_match('~"(https://www\.google\.com/maps/embed\?[^"]+)"~', $js, $mm) ? self::unescape($mm[1]) : '';
        return ['head' => $head, 'text' => self::tidy($out), 'map' => $map];
    }

    /** รวมบล็อกเป็นข้อความ */
    private static function tidy(array $blocks): string
    {
        $text = '';
        $prev = '';
        foreach ($blocks as [$type, $s]) {
            $sep  = ($type === $prev && in_array($type, ['li', 'img'], true)) ? "\n" : "\n\n";
            $text .= ($text === '' ? '' : $sep) . match ($type) { 'h' => '## ' . $s, 'li' => '- ' . $s, 'img' => '![ภาพประกอบ](' . $s . ')', default => $s };
            $prev = $type;
        }
        return self::spaceLists($text);
    }

    /** คั่นรายการ "- " ออกจากย่อหน้าด้วยบรรทัดว่าง เพื่อให้แสดงเป็นรายการถูกต้อง */
    private static function spaceLists(string $text): string
    {
        $out  = [];
        $prev = '';
        foreach (explode("\n", $text) as $l) {
            if ($prev !== '' && $l !== '' && str_starts_with($l, '- ') !== str_starts_with($prev, '- ')) {
                $out[] = '';
            }
            $out[] = $l;
            $prev  = $l;
        }
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)) ?? '');
    }

    /* ------------------------------ ค่าจาก data() ------------------------------ */

    private static function isUrl(string $s): bool
    {
        return (bool) preg_match('~^https?://\S+$~i', $s) || (bool) (preg_match('~^/\S+$~', $s) && preg_match(self::FILE_RE, $s));
    }

    private static function dataText(mixed $v, string $site, int $depth = 0): string
    {
        if (is_string($v)) {
            $v = trim($v);
            if (self::isUrl($v)) {
                return '- [' . (preg_match(self::FILE_RE, $v) ? 'ดาวน์โหลดเอกสาร' : 'เปิดลิงก์') . '](' . ($v[0] === '/' ? $site . $v : $v) . ')';
            }
            if (str_contains($v, '<')) {
                return self::spaceLists(LegacySite::htmlToText($v));
            }
            return preg_match('/\p{L}|\d/u', $v) && !str_starts_with($v, 'mdi-') ? $v : '';
        }
        if (!is_array($v) || $depth > 6) {
            return '';
        }
        if (array_is_list($v)) {
            $out = [];
            foreach ($v as $x) {
                $t = self::dataText($x, $site, $depth + 1);
                if ($t !== '') {
                    $out[] = is_string($x) && !str_starts_with($t, '- ') && !str_contains($t, "\n") ? '- ' . $t : $t;
                }
            }
            return self::spaceLists(implode("\n", $out));
        }
        $label = '';
        $url   = '';
        $more  = [];
        $subs  = [];
        foreach ($v as $k => $x) {
            if (in_array($k, self::SKIP_KEYS, true) || $x === null || $x === '') {
                continue;
            }
            if (is_array($x)) {
                $subs[] = self::dataText($x, $site, $depth + 1);
            } elseif (is_string($x) && self::isUrl($x)) {
                $url = $url ?: ($x[0] === '/' ? $site . $x : $x);
            } elseif (is_string($x) && str_contains($x, '<')) {
                $subs[] = self::dataText($x, $site, $depth + 1);
            } elseif (is_string($x) && str_starts_with($x, '/')) {
                continue;   // ลิงก์ไปหน้าในเว็บเดิม
            } elseif (is_string($x) && preg_match('/\p{L}|\d/u', $x) && !str_starts_with($x, 'mdi-')) {
                $x = trim(preg_replace('/\s+/u', ' ', $x) ?? $x);
                if ($label === '') {
                    $label = $x;
                } else {
                    $more[] = $x;
                }
            }
        }
        $subs = array_values(array_filter($subs, fn($s) => $s !== ''));
        $line = $url !== '' ? '[' . strtr($label ?: 'เปิดลิงก์', '[]', '()') . '](' . $url . ')' : $label;
        if ($more) {
            $line .= ($line !== '' ? ' — ' : '') . implode(' · ', $more);
        }
        if ($subs) {
            return ($line !== '' ? "\n\n## " . $line . "\n\n" : '') . implode("\n\n", $subs) . "\n\n";
        }
        return $line !== '' ? '- ' . $line : '';
    }

    /** ค่าเริ่มต้นใน data:function(){return{…}} เป็น array (ค่าที่เป็นนิพจน์จะเป็น null) */
    private static function data(string $js): array
    {
        // คอมโพเนนต์กลาง (Vuetify) อยู่ต้นไฟล์ก็มี data() เช่นกัน — ตัวสุดท้ายคือของหน้า
        if (!preg_match_all('~data:function\(\)\{(?:var [^{};]*;)?return\s*(?=\{)~', $js, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        [$code, $at] = end($m[0]);
        $p = new self($js, $at + strlen($code));
        $v = $p->value();
        return is_array($v) ? $v : [];
    }

    private function value(): mixed
    {
        $c = $this->src[$this->pos] ?? '';
        if ($c === '{') {
            return $this->object();
        }
        if ($c === '[') {
            $this->pos++;
            $out = [];
            while (($c = $this->src[$this->pos] ?? '') !== ']' && $c !== '') {
                $out[] = $this->value();
                if (($this->src[$this->pos] ?? '') === ',') {
                    $this->pos++;
                }
            }
            $this->pos++;
            return $out;
        }
        if (preg_match('~\G(?:"((?:[^"\\\\]|\\\\.)*+)"|\'((?:[^\'\\\\]|\\\\.)*+)\')(?=[,}\]])~s', $this->src, $m, 0, $this->pos)) {
            $this->pos += strlen($m[0]);
            return self::unescape($m[2] ?? $m[1]);
        }
        if (preg_match('~\G-?[\d.]+(?:e\d+)?(?=[,}\]])~', $this->src, $m, 0, $this->pos)) {
            $this->pos += strlen($m[0]);
            return $m[0] + 0;
        }
        $this->skip();
        return null;
    }

    private function object(): array
    {
        $this->pos++;
        $out = [];
        while (preg_match('~\G(?:"([^"]*)"|([\w$]+))(:?)~', $this->src, $m, 0, $this->pos)) {
            $key = $m[1] !== '' ? $m[1] : $m[2];
            $this->pos += strlen($m[0]);
            if ($m[3] === ':') {
                $out[$key] = $this->value();
            } else {
                $this->skip();   // method หรือ shorthand
            }
            if (($this->src[$this->pos] ?? '') !== ',') {
                break;
            }
            $this->pos++;
        }
        if (($this->src[$this->pos] ?? '') !== '}') {
            $this->skip();
        }
        $this->pos++;
        return $out;
    }

    /** ข้ามนิพจน์ที่ไม่ใช่ค่าคงที่ ไปจนถึง , } ] ในระดับเดียวกัน */
    private function skip(): void
    {
        $depth = 0;
        $len   = strlen($this->src);
        while ($this->pos < $len) {
            $c = $this->src[$this->pos];
            if ($c === '"' || $c === "'") {
                preg_match('~\G' . $c . '(?:[^' . $c . '\\\\]|\\\\.)*+' . $c . '~s', $this->src, $m, 0, $this->pos);
                $this->pos += max(1, strlen($m[0] ?? ''));
                continue;
            }
            if ($depth === 0 && ($c === ',' || $c === '}' || $c === ']')) {
                return;
            }
            $depth += (int) str_contains('({[', $c) - (int) str_contains(')}]', $c);
            $this->pos++;
        }
    }

    private static function unescape(string $s): string
    {
        return preg_replace_callback('~\\\\(?:u([0-9a-fA-F]{4})(?:\\\\u([dD][c-fC-F][0-9a-fA-F]{2}))?|x([0-9a-fA-F]{2})|(.))~su', function ($m) {
            if (($m[4] ?? '') !== '') {
                return ['n' => "\n", 't' => "\t", 'r' => '', 'b' => '', 'f' => '', 'v' => '', "\n" => ''][$m[4]] ?? $m[4];
            }
            if (($m[3] ?? '') !== '') {
                return mb_chr((int) hexdec($m[3]), 'UTF-8');
            }
            return (string) json_decode('"\\u' . $m[1] . (($m[2] ?? '') !== '' ? '\\u' . $m[2] : '') . '"');
        }, $s) ?? $s;
    }
}
