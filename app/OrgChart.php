<?php
declare(strict_types=1);

/**
 * ผังองค์กรและบุคลากรจากระบบ RMS (rms.rvc.ac.th/pms_graph.php)
 *
 * อ่านหน้าแผนผังหน้าเดียวซึ่งมีข้อมูลครบทุกหน่วยงาน แล้วเก็บผลไว้ใน storage/cache/orgchart.json
 *   - ดึงใหม่ทุก TTL วินาที ถ้าดึงไม่สำเร็จจะใช้ข้อมูลเดิมไปก่อน และเว้น RETRY วินาทีก่อนลองใหม่
 *   - เก็บเฉพาะชื่อ วิทยฐานะ หน้าที่ และรูป — ไม่นำข้อมูลติดต่อส่วนบุคคลมาด้วย
 *   - หน่วยงานในเว็บจับคู่กับ RMS ด้วย units.rms_dep (รหัส people_dep_id คั่นด้วยจุลภาคได้) ถ้าว่างจะจับคู่จากชื่อ
 */
final class OrgChart
{
    private const BASE  = 'https://rms.rvc.ac.th/';
    private const TTL   = 10800;
    private const RETRY = 600;
    private const MAX   = 5 * 1048576;

    private static ?array $data = null;

    /** ลิงก์ไปหน้า RMS ของหน่วยงาน (ไม่ระบุรหัส = ผังทั้งวิทยาลัย) */
    public static function link(string $dep = ''): string
    {
        return self::BASE . 'pms_graph.php' . ($dep !== '' ? '?school_id=01&people_dep_id=' . rawurlencode($dep) . '#directory' : '');
    }

    /** ['director' => คน|null, 'divisions' => [รหัส => [name, members, units => [รหัส]]], 'units' => [รหัส => [name, members]]] หรือ [] ถ้ายังไม่มีข้อมูล */
    public static function all(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        $dir  = BASE_PATH . '/storage/cache';
        $file = $dir . '/orgchart.json';
        $try  = $dir . '/orgchart.try';
        $old  = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $old  = is_array($old) ? $old : [];
        $fresh  = $old && time() - (int) filemtime($file) < self::TTL;
        $waited = !is_file($try) || time() - (int) filemtime($try) >= self::RETRY;
        if ($fresh || !$waited) {
            return self::$data = $old;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @touch($try);   // ผู้เข้าชมคนอื่นใช้ข้อมูลเดิมระหว่างที่คำขอนี้ดึงข้อมูลใหม่
        try {
            $new = self::parse(self::utf8(self::fetch()));
            write_file_atomic($file, json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            @unlink($try);
            return self::$data = $new;
        } catch (Throwable $ex) {
            log_error('ผังองค์กร RMS: ' . $ex->getMessage());
            return self::$data = $old;
        }
    }

    /** รหัส RMS ของหน่วยงานในเว็บ */
    public static function codes(?string $raw): array
    {
        return array_values(array_unique(preg_split('/\D+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** รหัส RMS ของหน่วยงาน: ใช้ค่าที่ตั้งไว้ ถ้าเว้นว่างจะจับคู่จากชื่อที่ตรงกัน (ไม่นับช่องว่าง) */
    public static function unitCodes(array $u): array
    {
        if ($codes = self::codes($u['rms_dep'] ?? '')) {
            return $codes;
        }
        $key  = fn (string $s): string => (string) preg_replace('/\s+/u', '', $s);
        $name = $key(unit_title($u));
        $all  = self::all();
        foreach (($all['divisions'] ?? []) + ($all['units'] ?? []) as $c => $r) {
            if ($key($r['name']) === $name) {
                return [(string) $c];
            }
        }
        return [];
    }

    /** หน้าย่อยของหน่วยงานในเว็บ: [รหัส RMS => url] */
    public static function pages(): array
    {
        $out  = [];
        $rows = array_merge(...array_values(departments_by_group()), ...array_map(fn ($d) => [$d, ...$d['works']], array_values(divisions_with_works())));
        foreach ($rows as $row) {
            foreach (self::unitCodes($row) as $c) {
                $out[$c] ??= unit_url($row);
            }
        }
        return $out;
    }

    /** เรียงตามสายการบังคับบัญชา: คงลำดับจาก RMS แต่ให้เจ้าหน้าที่และลูกจ้างอยู่ท้ายสุด */
    public static function ordered(array $members): array
    {
        usort($members, fn (array $a, array $b): int => self::isStaff($a) <=> self::isStaff($b));
        return $members;
    }

    private static function isStaff(array $m): int
    {
        return (int) preg_match('/^(เจ้าหน้าที่|ลูกจ้าง)/u', $m['role']);
    }

    /** บุคลากรของหน่วยงาน แยกตามรหัส RMS: [[code, name, count, groups => [หน้าที่ => [คน]]]] */
    public static function forUnit(array $unit): array
    {
        $codes = self::unitCodes($unit);
        $all   = $codes ? self::all() : [];
        $out   = [];
        foreach ($codes as $c) {
            $u = $all['divisions'][$c] ?? $all['units'][$c] ?? null;
            if (!$u || !$u['members']) {
                continue;
            }
            $groups = [];
            foreach (self::ordered($u['members']) as $m) {
                $groups[$m['role']][] = $m;
            }
            $out[] = ['code' => (string) $c, 'name' => $u['name'], 'count' => count($u['members']), 'groups' => $groups];
        }
        return $out;
    }

    /** รูปบุคลากร — ไม่มีรูปหรือโหลดไม่ได้จะเห็นอักษรย่อแทน */
    public static function avatar(array $m): string
    {
        $name = preg_replace('/^(นางสาว|นาย|นาง|ว่าที่\s*ร\.?[ตทอ]\.?\s*(หญิง)?|ผ\.?ศ\.?|ดร\.?)\s*/u', '', $m['name']);
        $ini  = preg_match('/[ก-ฮA-Za-z]/u', (string) $name, $x) ? $x[0] : '•';
        return '<span class="og-av" aria-hidden="true">' . e($ini)
            . ($m['img'] ? '<img src="' . e(self::BASE . $m['img']) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">' : '') . '</span>';
    }

    private static function fetch(): string
    {
        $body = '';
        $ch = curl_init(self::link());
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'rvc-web-orgchart/1.0',
            CURLOPT_ENCODING       => '',
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body) {
                $body .= $chunk;
                return strlen($body) > self::MAX ? 0 : strlen($chunk);
            },
        ]);
        $ok   = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if (!$ok || $code !== 200) {
            throw new RuntimeException('ดึงข้อมูลไม่สำเร็จ (HTTP ' . $code . ') ' . $err);
        }
        return $body;
    }

    /** RMS ส่งหน้าเว็บเป็น windows-874 */
    private static function utf8(string $s): string
    {
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        $map = ["\x85" => '…', "\x91" => '‘', "\x92" => '’', "\x93" => '“', "\x94" => '”', "\x95" => '•', "\x96" => '–', "\x97" => '—', "\xA0" => ' '];
        for ($b = 0x80; $b <= 0xFF; $b++) {
            $map[chr($b)] ??= ($b >= 0xA1 && $b <= 0xDA) || ($b >= 0xDF && $b <= 0xFB) ? mb_chr($b - 0xA0 + 0x0E00, 'UTF-8') : '';
        }
        return strtr($s, $map);
    }

    private static function parse(string $html): array
    {
        $doc  = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $html = (string) preg_replace('~<meta\b[^>]*charset[^>]*>~i', '', $html);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $x    = new DOMXPath($doc);
        $has  = fn (string $c): string => "contains(concat(' ', normalize-space(@class), ' '), ' $c ')";
        $text = fn (string $q, DOMNode $n): string => trim((string) preg_replace('/\s+/u', ' ', $x->query($q, $n)->item(0)?->textContent ?? ''));
        $img  = function (DOMNode $n) use ($x): string {
            $src = (string) $x->evaluate('string(.//img/@src)', $n);
            return preg_match('~^files/[\w.%-]+$~', $src) ? $src : '';
        };
        // วิทยฐานะอยู่ในส่วนทำเนียบบุคลากร อ้างถึงกันด้วย data-p
        $rank = [];
        foreach ($x->query('//article[' . $has('pg-card') . ']') as $a) {
            $rank[(string) $x->evaluate('string(.//@data-p)', $a)] = $text('.//p[' . $has('pg-acad') . ']', $a);
        }
        $people = function (string $q, DOMNode $n) use ($x, $text, $img, $rank): array {
            $out = [];
            foreach ($x->query($q, $n) as $b) {
                $name = $text('.//b', $b);
                if ($name !== '') {
                    $out[] = ['name' => $name, 'role' => $text('.//small', $b) ?: 'บุคลากร', 'rank' => $rank[$b->getAttribute('data-p')] ?? '', 'img' => $img($b)];
                }
            }
            return $out;
        };
        $out = ['director' => null, 'divisions' => [], 'units' => []];
        if ($r = $x->query('//*[@data-node="root"]')->item(0)) {
            $name = $text('.//*[' . $has('pg-root-name') . ']', $r);
            $out['director'] = $name === '' ? null : ['name' => $name, 'role' => $text('.//*[' . $has('pg-root-over') . ']', $r), 'rank' => $text('.//*[' . $has('pg-root-sub') . ']', $r), 'img' => $img($r)];
        }
        foreach ($x->query('//*[' . $has('pg-div') . '][starts-with(@data-node, "d")]') as $d) {
            $out['divisions'][substr($d->getAttribute('data-node'), 1)] = ['name' => $text('.//h3', $d), 'members' => $people('.//button[' . $has('pg-mem') . ']', $d), 'units' => []];
        }
        foreach ($x->query('//*[' . $has('pg-unit') . '][starts-with(@data-node, "u")]') as $u) {
            $name = $text('.//*[' . $has('pg-unit-name') . ']', $u);
            if (str_contains($name, 'สำหรับลบ')) {
                continue;   // หน่วยงานเก่าที่ RMS รอลบ
            }
            $id  = substr($u->getAttribute('data-node'), 1);
            $div = substr($u->getAttribute('data-parent'), 1);
            $out['units'][$id] = ['name' => $name, 'members' => $people('.//button[' . $has('pg-mem') . ']', $u)];
            if (isset($out['divisions'][$div])) {
                $out['divisions'][$div]['units'][] = $id;
            }
        }
        if (!$out['divisions'] || !$out['units']) {
            throw new RuntimeException('รูปแบบหน้าแผนผังเปลี่ยนไป อ่านข้อมูลไม่ได้');
        }
        return $out;
    }
}
