<?php
declare(strict_types=1);

/* ข้อมูลกลางของเนื้อหา: กลุ่มสาขา หมวดข่าว สถานะ และการดึงข้อมูลที่ใช้หลายหน้า */

/** กลุ่มสาขา => [ชื่อ, สีหลัก, สีอ่อน(บนพื้นเข้ม), สีพื้น, ไอคอน SVG path] */
const UNIT_GROUPS = [
    'biz'  => ['บริหารธุรกิจ', '#0e7a5a', '#4cc39a', '#e3f3ed', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6'],
    'home' => ['คหกรรม', '#b0442a', '#f08a6c', '#f9e8e2', 'M6 14h12l-1 7H7zM8 14a4 4 0 1 1 8 0M12 3v3'],
    'art'  => ['ศิลปกรรม', '#a32a6b', '#e88bbb', '#f8e4ef', 'M12 3a9 9 0 1 0 0 18c1.5 0 2-1 1.5-2-.6-1.4.2-3 2-3H18a3 3 0 0 0 3-3c0-5.5-4-10-9-10zM7.5 12h.01M9.5 7.5h.01M14.5 7.5h.01'],
    'tour' => ['อุตสาหกรรมการท่องเที่ยว', '#9a5b00', '#e6a93a', '#fbf0dc', 'M3 21h18M4 21V10h16v11M8 10V6h8v4M9 14h2M13 14h2M9 17h2M13 17h2'],
    'it'   => ['เทคโนโลยีสารสนเทศฯ', '#5b3bb0', '#a98cf0', '#ece7f8', 'M3 5h18v11H3zM8 20h8M12 16v4'],
    'gen'  => ['สามัญสัมพันธ์', '#3f5f7f', '#9db8d3', '#e8eef4', 'M4 5h6a2 2 0 0 1 2 2v13a2 2 0 0 0-2-2H4zM20 5h-6a2 2 0 0 0-2 2v13a2 2 0 0 1 2-2h6z'],
    'bac'  => ['เทคโนโลยีบัณฑิต', '#0f6f82', '#5cc3d4', '#e0f2f5', 'M2 9l10-5 10 5-10 5zM6 11v5c3 3 9 3 12 0v-5M22 9v6'],
    'org'  => ['หน่วยงานสนับสนุน', '#1f5aa6', '#8fb4e6', '#e8f0fb', 'M12 3v5M5 13V9h14v4M3 13h4v5H3zM10 13h4v5h-4zM17 13h4v5h-4z'],
];

const UNIT_KINDS = ['department' => 'แผนกวิชา', 'division' => 'ฝ่าย', 'work' => 'งาน'];

const NEWS_CATEGORIES = [
    'hot'         => 'ฮอตอัพเดต',
    'pr'          => 'ประชาสัมพันธ์',
    'activity'    => 'กิจกรรม',
    'award'       => 'ผลงานนักศึกษา',
    'procurement' => 'จัดซื้อจัดจ้าง',
    'jobs'        => 'รับสมัครงาน',
];

const POPUP_PLACEMENTS = [
    'home' => 'หน้าแรกเท่านั้น',
    'site' => 'ทุกหน้าของเว็บไซต์หลัก',
    'all'  => 'หน้าแรก + เว็บไซต์ย่อยทุกหน่วยงาน',
];

/** เงื่อนไขข่าวที่เผยแพร่แล้ว (ใช้กับ alias n) */
const NEWS_PUBLIC = "n.status = 'published' AND n.published_at <= NOW()";

/** หมวดข่าวที่แสดงบนเว็บไซต์ — ผู้ดูแลปิดกลุ่มฮอตอัพเดตได้ (ตัวข่าวยังอยู่ในรายการข่าวทั้งหมด) */
function public_categories(): array
{
    $list = NEWS_CATEGORIES;
    if (Settings::get('hot_enabled', '1') === '0') {
        unset($list['hot']);
    }
    return $list;
}

function unit_group(?string $key): array
{
    [$label, $color, $light, $tint, $icon] = UNIT_GROUPS[$key] ?? UNIT_GROUPS['org'];
    return compact('label', 'color', 'light', 'tint', 'icon');
}

/** ชื่อเต็มของหน่วยงาน เช่น "แผนกวิชาการบัญชี" */
function unit_title(array $u): string
{
    // ระดับปริญญาตรีใช้ชื่อ "ภาควิชา..." จึงไม่เติมคำว่าแผนกวิชา
    return ($u['kind'] ?? '') === 'department' && !str_starts_with($u['name'], 'ภาควิชา') ? 'แผนกวิชา' . $u['name'] : $u['name'];
}

function unit_url(array $u): string
{
    return url('unit.php', ['u' => $u['slug']]);
}

function news_url(array $n): string
{
    return url('news_view.php', ['id' => $n['id']]);
}

function page_url(string $slug): string
{
    return url('page.php', ['p' => $slug]);
}

/** ป้ายสถานะข่าว [ข้อความ, พื้น, ตัวอักษร] */
function news_state(array $n): array
{
    return match (true) {
        $n['status'] === 'draft'   => ['ฉบับร่าง', '#e9eef6', '#4a5a74'],
        $n['status'] === 'pending' => ['รออนุมัติ', '#e8f0fb', '#1f5aa6'],
        $n['published_at'] !== null && strtotime($n['published_at']) > time() => ['ตั้งเวลาไว้', '#fcefd9', '#9a5800'],
        default => ['เผยแพร่แล้ว', '#e2f3e8', '#1d7a3e'],
    };
}

/** ป้ายสถานะป๊อปอัพ */
function popup_state(array $p): array
{
    $now = time();
    return match (true) {
        (bool) $p['is_draft']               => ['ฉบับร่าง', '#e9eef6', '#4a5a74'],
        !$p['is_enabled']                   => ['ปิดใช้งาน', '#e9eef6', '#4a5a74'],
        strtotime($p['end_at']) < $now      => ['หมดเวลาแสดง', '#fbe5e3', '#b42318'],
        strtotime($p['start_at']) > $now    => ['ตั้งเวลาไว้', '#fcefd9', '#9a5800'],
        default                             => ['กำลังแสดง', '#e2f3e8', '#1d7a3e'],
    };
}

/** ช่วงเวลาแบบย่อ เช่น 1 – 7 ธ.ค. 2569 */
function date_range(string $a, string $b): string
{
    $ta = strtotime($a);
    $tb = strtotime($b);
    if (date('Y-m', $ta) === date('Y-m', $tb)) {
        return date('j', $ta) . ' – ' . thai_date($b);
    }
    return date('Y', $ta) === date('Y', $tb)
        ? date('j', $ta) . ' ' . TH_MONTHS_SHORT[(int) date('n', $ta) - 1] . ' – ' . thai_date($b)
        : thai_date($a) . ' – ' . thai_date($b);
}

/**
 * ป๊อปอัพที่ต้องแสดงในหน้าปัจจุบัน
 * @param string $where home = หน้าแรก · site = หน้าอื่นของเว็บหลัก · unit = เว็บไซต์ย่อยหน่วยงาน
 */
function active_popup(string $where): ?array
{
    $allowed = match ($where) {
        'home'  => ['home', 'site', 'all'],
        'site'  => ['site'],
        'unit'  => ['all'],
        default => [],
    };
    if (!$allowed) {
        return null;
    }
    $in = implode(',', array_fill(0, count($allowed), '?'));
    try {
        return Database::one("SELECT * FROM popups WHERE is_enabled = 1 AND is_draft = 0
            AND start_at <= NOW() AND end_at >= NOW() AND placement IN ($in)
            ORDER BY start_at DESC, id DESC LIMIT 1", $allowed);
    } catch (Throwable) {
        return null;
    }
}

/** ข่าวที่เผยแพร่ (กรองหมวด/หน่วยงานได้) */
function latest_news(int $limit, ?string $category = null, ?int $unitId = null, bool $withCover = false): array
{
    $where  = [NEWS_PUBLIC];
    $params = [];
    if ($category !== null) {
        $where[]  = 'n.category = ?';
        $params[] = $category;
    }
    if ($unitId !== null) {
        $where[]  = 'n.unit_id = ?';
        $params[] = $unitId;
    }
    if ($withCover) {
        $where[] = "n.cover IS NOT NULL AND n.cover <> ''";
    }
    return Database::all('SELECT n.*, u.name AS unit_name, u.kind AS unit_kind, u.group_key
        FROM news n LEFT JOIN units u ON u.id = n.unit_id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY n.pinned DESC, n.published_at DESC, n.id DESC LIMIT ' . max(1, $limit), $params);
}

/** ป้ายหมวดของข่าว: ใช้ชื่อแผนก (ถ้ามี) และสีกลุ่ม */
function news_tag(array $n): array
{
    if (!empty($n['unit_name']) && ($n['unit_kind'] ?? '') === 'department') {
        $g = unit_group($n['group_key'] ?? 'org');
        return [$n['unit_name'], $g['color'], $g['tint']];
    }
    if ($n['category'] === 'hot') {
        return [NEWS_CATEGORIES['hot'], '#b42318', '#fdecea'];
    }
    if ($n['category'] === 'award') {
        return [NEWS_CATEGORIES['award'], '#9a5b00', '#fbf0dc'];
    }
    return [NEWS_CATEGORIES[$n['category']] ?? 'ข่าว', '#1f5aa6', '#e3eaf4'];
}

/** แผนกวิชาแยกตามกลุ่ม */
function departments_by_group(): array
{
    $out = [];
    foreach (Database::all("SELECT * FROM units WHERE kind = 'department' AND is_active = 1 ORDER BY sort, name") as $u) {
        $out[$u['group_key']][] = $u;
    }
    return array_intersect_key(array_replace(array_fill_keys(array_keys(UNIT_GROUPS), []), $out), $out);
}

/** ฝ่าย พร้อมงานในสังกัด (สำหรับเมนูหน่วยงาน) */
function divisions_with_works(): array
{
    $rows = Database::all("SELECT * FROM units WHERE kind IN ('division','work') AND is_active = 1 ORDER BY sort, name");
    $divs = [];
    foreach ($rows as $r) {
        if ($r['kind'] === 'division') {
            $divs[$r['id']] = $r + ['works' => []];
        }
    }
    foreach ($rows as $r) {
        if ($r['kind'] === 'work' && isset($divs[$r['parent_id']])) {
            $divs[$r['parent_id']]['works'][] = $r;
        }
    }
    return array_values($divs);
}

/** นับผู้เข้าชม (ครั้งละหนึ่งต่อ session) */
function visit_counter(): int
{
    try {
        if (empty($_SESSION['_counted'])) {
            Database::run("INSERT INTO settings (`key`, `value`) VALUES ('visit_count', '1')
                           ON DUPLICATE KEY UPDATE `value` = CAST(`value` AS UNSIGNED) + 1");
            $_SESSION['_counted'] = 1;
        }
        return (int) Database::value("SELECT `value` FROM settings WHERE `key` = 'visit_count'");
    } catch (Throwable) {
        return 0;
    }
}

/** ใส่ข่าวตัวอย่าง (เลือกได้ตอนติดตั้ง) — ใส่เฉพาะเมื่อยังไม่มีข่าว */
function seed_sample_news(PDO $db, int $authorId): int
{
    if ((int) $db->query('SELECT COUNT(*) FROM news')->fetchColumn() > 0) {
        return 0;
    }
    $unit = fn(string $slug) => ($id = $db->query('SELECT id FROM units WHERE slug = ' . $db->quote($slug))->fetchColumn()) ? (int) $id : null;
    $items = [
        ['ประกาศรับสมัครนักเรียน นักศึกษา ปีการศึกษา 2570 รอบโควตา', 'pr', null, 1, 1],
        ['นักศึกษาฝึกประสบการณ์วิชาชีพในสถานประกอบการ', 'activity', 'hotel', 0, 3],
        ['อบรมทักษะดิจิทัลสำหรับชุมชน', 'activity', 'information-technology', 0, 7],
        ['ผลงานการแข่งขันทักษะวิชาชีพระดับภาค', 'pr', 'food-nutrition', 0, 9],
        ['บริการทำบัญชีครัวเรือนแก่ชุมชน', 'activity', 'accounting', 0, 15],
        ['ประกาศผู้ชนะการเสนอราคา', 'procurement', null, 0, 2],
        ['แผนการจัดซื้อจัดจ้าง ปีงบประมาณ 2570', 'procurement', null, 0, 8],
        ['รับสมัครครูอัตราจ้าง', 'jobs', null, 0, 6],
        ['ประกาศรายชื่อผู้มีสิทธิ์สอบคัดเลือก', 'jobs', null, 0, 12],
    ];
    $st = $db->prepare("INSERT INTO news (title, excerpt, body, category, unit_id, status, published_at, pinned, author_id)
                        VALUES (?,?,?,?,?,'published', NOW() - INTERVAL ? DAY, ?, ?)");
    foreach ($items as [$title, $cat, $slug, $pin, $ago]) {
        $body = "[ตัวอย่าง] {$title}\n\nเนื้อหาข่าวตัวอย่าง แก้ไขหรือลบได้จากระบบจัดการ › ข่าวและประกาศ";
        $st->execute(['[ตัวอย่าง] ' . $title, 'เนื้อหาข่าวตัวอย่าง แก้ไขหรือลบได้จากระบบจัดการ', $body, $cat, $slug ? $unit($slug) : null, $ago, $pin, $authorId]);
    }
    return count($items);
}

/**
 * ไฟล์ PDF ที่แนบในเนื้อข่าว (ลิงก์ไปยังไฟล์ใน uploads/ ของเว็บนี้ และมีไฟล์อยู่จริง)
 * @return list<array{path:string, label:string}>
 */
function news_pdfs(array $n): array
{
    static $cache = [];
    $key = (int) ($n['id'] ?? 0) . ':' . md5((string) ($n['body'] ?? ''));
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $out = [];
    if (preg_match_all('~\[([^\]\n]{1,300})\]\((uploads/[A-Za-z0-9/_.\-]+\.pdf)\)~iu', (string) ($n['body'] ?? ''), $m, PREG_SET_ORDER)) {
        foreach ($m as [, $label, $path]) {
            if (!str_contains($path, '..') && !isset($out[$path]) && is_file(BASE_PATH . '/' . $path)) {
                $out[$path] = ['path' => $path, 'label' => $label];
            }
        }
    }
    return $cache[$key] = array_values($out);
}

/**
 * แอตทริบิวต์ภาพหน้าปกข่าวสำหรับกล่องรูปย่อ
 *   มีภาพหน้าปก → ใช้ภาพนั้น · ไม่มีแต่แนบ PDF → แสดงหน้าแรกของ PDF (site.js วาดด้วย PDF.js)
 *   ไม่มีทั้งสองอย่าง → ภาพสัญลักษณ์เอกสาร
 */
function news_cover_attr(array $n, string $tint = ''): string
{
    $bg = $tint !== '' ? 'background-color:' . e($tint) . ';' : '';
    if (!empty($n['cover'])) {
        return ' data-sk style="' . $bg . 'background-image:url(' . e(upload_url($n['cover'])) . ')"';
    }
    $pdf = news_pdfs($n)[0]['path'] ?? null;
    return ' data-doc' . ($pdf ? ' data-sk data-pdf="' . e(url($pdf)) . '"' : '') . ($bg !== '' ? ' style="' . $bg . '"' : '');
}

/** ภาพสไลด์ที่แสดงอยู่ตอนนี้ (เปิดใช้ และอยู่ในช่วงเวลาที่กำหนด ถ้ามี) */
function active_slides(): array
{
    try {
        return Database::all('SELECT * FROM slides WHERE is_enabled = 1
                                AND (start_at IS NULL OR start_at <= NOW()) AND (end_at IS NULL OR end_at >= NOW())
                              ORDER BY sort, id LIMIT 12');
    } catch (Throwable) {
        return [];   // ยังไม่ได้รัน migration
    }
}

function slide_state(array $s): array
{
    $now = time();
    return match (true) {
        !$s['is_enabled'] => ['ปิดใช้งาน', '#e9eef6', '#4a5a74'],
        $s['end_at'] !== null && strtotime($s['end_at']) < $now => ['หมดเวลาแสดง', '#fbe5e3', '#b42318'],
        $s['start_at'] !== null && strtotime($s['start_at']) > $now => ['ตั้งเวลาไว้', '#fcefd9', '#9a5800'],
        default => ['กำลังแสดง', '#e2f3e8', '#1d7a3e'],
    };
}
