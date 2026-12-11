<?php
declare(strict_types=1);

/** รูปและชื่อผู้อำนวยการ (ดร. โกศล เลิศล้ำ) — ตั้งให้เฉพาะช่องที่ยังว่าง เปลี่ยนได้จากระบบจัดการ › ตั้งค่าเว็บไซต์ */
return new class {
    public string $description = 'ตั้งรูปและชื่อผู้อำนวยการในสารจากผู้อำนวยการ';

    private const VALUES = [
        'director_photo' => 'assets/director.jpg',
        'director_name'  => 'ดร. โกศล เลิศล้ำ',
    ];

    public function up(PDO $db): void
    {
        $st = $db->prepare("INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE `value` = IF(COALESCE(TRIM(`value`), '') = '', VALUES(`value`), `value`)");
        foreach (self::VALUES as $k => $v) {
            $st->execute([$k, $v]);
        }
    }

    public function down(PDO $db): void
    {
        $st = $db->prepare("UPDATE settings SET `value` = '' WHERE `key` = ? AND `value` = ?");
        foreach (self::VALUES as $k => $v) {
            $st->execute([$k, $v]);
        }
    }
};
