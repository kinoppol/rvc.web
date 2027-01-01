<?php
declare(strict_types=1);

/** เพิ่มงานในสังกัดฝ่ายที่มีในฐานข้อมูลเว็บเดิม (ตาราง job) แต่ยังไม่มีในเว็บนี้ — รายการที่มีอยู่แล้วไม่ถูกแก้ */
return new class {
    public string $description = 'เพิ่มงานในสังกัดฝ่ายที่มีในเว็บเดิมแต่ยังขาดในเว็บนี้';

    private const WORKS = [
        'academic-division' => [
            ['learning-media', 'งานสื่อการเรียนการสอน'], ['bachelor-program', 'งานอาชีวศึกษาบัณฑิต'],
        ],
        'resource-division' => [
            ['accounting-work', 'งานการบัญชี'], ['buildings', 'งานอาคารสถานที่'], ['public-relations', 'งานประชาสัมพันธ์'],
        ],
        'student-affairs-division' => [
            ['community-service', 'งานโครงการพิเศษและการบริการชุมชน'],
        ],
        'strategy-division' => [
            ['research-innovation', 'งานวิจัย พัฒนานวัตกรรม และสิ่งประดิษฐ์'], ['product-promotion', 'งานส่งเสริมผลิตผล การค้า และประกอบธุรกิจ'],
        ],
    ];

    public function up(PDO $db): void
    {
        $find = $db->prepare("SELECT id FROM units WHERE slug = ? AND kind = 'division'");
        $same = $db->prepare('SELECT COUNT(*) FROM units WHERE parent_id = ? AND name = ?');
        $max  = $db->prepare('SELECT COALESCE(MAX(sort), 0) FROM units WHERE parent_id = ?');
        $add  = $db->prepare("INSERT IGNORE INTO units (parent_id, slug, name, kind, group_key, intro, sort) VALUES (?,?,?,'work','org','',?)");
        foreach (self::WORKS as $division => $works) {
            $find->execute([$division]);
            $pid = (int) $find->fetchColumn();
            $find->closeCursor();
            if (!$pid) {
                continue;   // ฝ่ายนี้ถูกลบหรือเปลี่ยน slug แล้ว
            }
            $max->execute([$pid]);
            $sort = (int) $max->fetchColumn();
            foreach ($works as [$slug, $name]) {
                $same->execute([$pid, $name]);
                if (!(int) $same->fetchColumn()) {
                    $add->execute([$pid, $slug, $name, ++$sort]);
                }
            }
        }
    }

    public function down(PDO $db): void
    {
        $slugs = array_column(array_merge(...array_values(self::WORKS)), 0);
        $db->prepare('DELETE FROM units WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')')->execute($slugs);
    }
};
