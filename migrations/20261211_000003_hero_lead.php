<?php
declare(strict_types=1);

/** คำโปรยหน้าแรกใหม่ — เปลี่ยนเฉพาะเว็บที่ยังใช้ข้อความตั้งต้นเดิม ข้อความที่แก้เองในระบบจัดการคงไว้ */
return new class {
    public string $description = 'เปลี่ยนคำโปรยตั้งต้นของหน้าแรก';

    private const OLD = 'สถานศึกษาสายบริหารธุรกิจ คหกรรม ท่องเที่ยวและการโรงแรม และเทคโนโลยีสารสนเทศ ของจังหวัดร้อยเอ็ด';
    private const NEW = 'ก้าวสู่อนาคตไปด้วยกัน ด้วยทักษะวิชาชีพที่ใช้ได้จริง';

    public function up(PDO $db): void
    {
        $this->swap($db, self::OLD, self::NEW);
    }

    public function down(PDO $db): void
    {
        $this->swap($db, self::NEW, self::OLD);
    }

    private function swap(PDO $db, string $from, string $to): void
    {
        $db->prepare("UPDATE settings SET `value` = ? WHERE `key` = 'hero_lead' AND TRIM(`value`) = ?")->execute([$to, $from]);
    }
};
