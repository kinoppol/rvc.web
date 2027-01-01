<?php
declare(strict_types=1);

/** รหัสหน่วยงานในระบบ RMS (people_dep_id) สำหรับแสดงผังบุคลากรในหน้าหน่วยงาน */
return new class {
    public string $description = 'เพิ่มรหัสหน่วยงาน RMS สำหรับผังองค์กร';

    private const MAP = [
        'academic-division' => '2', 'strategy-division' => '3', 'resource-division' => '4', 'student-affairs-division' => '5',
        'general-education' => '200', 'fashion-textile' => '201', 'food-nutrition' => '202', 'home-economics' => '203',
        'accounting' => '204', 'marketing' => '207', 'logistics' => '208', 'retail' => '209', 'digital-business-technology' => '210',
        'design' => '211', 'fine-arts' => '212', 'hotel' => '213', 'tourism' => '214', 'information-technology' => '215',
        'computer-graphics' => '216', 'bachelor-marketing' => '218', 'bachelor-business-computer' => '219', 'bachelor-accounting' => '220',
        'general-admin' => '300', 'personnel' => '303', 'finance' => '304', 'accounting-work' => '305', 'supplies' => '306,328',
        'buildings' => '307,400,401,402,403,404,405', 'library' => '308', 'planning-budget' => '310', 'information-center' => '311',
        'research-innovation' => '313', 'product-promotion' => '315', 'discipline-safety' => '316', 'student-activities' => '317',
        'student-welfare' => '319', 'guidance' => '320', 'community-service' => '321', 'curriculum' => '322',
        'quality-assurance' => '323', 'registration' => '324', 'assessment' => '325', 'dual-vocational' => '327',
    ];

    public function up(PDO $db): void
    {
        $has = (int) $db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'units' AND column_name = 'rms_dep'")->fetchColumn();
        if (!$has) {
            $db->exec("ALTER TABLE units ADD COLUMN rms_dep VARCHAR(80) NOT NULL DEFAULT ''");
        }
        $st = $db->prepare("UPDATE units SET rms_dep = ? WHERE slug = ? AND rms_dep = ''");
        foreach (self::MAP as $slug => $code) {
            $st->execute([$code, $slug]);
        }
    }

    public function down(PDO $db): void
    {
        $db->exec('ALTER TABLE units DROP COLUMN rms_dep');
    }
};
