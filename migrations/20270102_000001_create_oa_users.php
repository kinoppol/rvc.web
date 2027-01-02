<?php
declare(strict_types=1);

/** รายชื่อผู้ใช้จาก RVC-ONE (ซิงค์) และการผูกกับบัญชีของเว็บ — เก็บเฉพาะข้อมูลที่ใช้เลือกคนให้สิทธิ์ */
return new class {
    public string $description = 'เพิ่มตารางรายชื่อจาก RVC-ONE และผูกกับบัญชีผู้ใช้ (SSO)';

    public function up(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS oa_users (
            id INT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'user.id ของ RVC-ONE',
            first_name VARCHAR(120) NOT NULL DEFAULT '',
            last_name VARCHAR(120) NOT NULL DEFAULT '',
            department VARCHAR(190) NOT NULL DEFAULT '',
            position VARCHAR(190) NOT NULL DEFAULT '',
            user_type VARCHAR(20) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            remote_updated_at DATETIME NULL,
            KEY idx_type_status (user_type, status),
            KEY idx_name (first_name, last_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!$this->hasColumn($db)) {
            $db->exec('ALTER TABLE users ADD COLUMN oa_user_id INT UNSIGNED NULL, ADD UNIQUE KEY uq_oa_user (oa_user_id)');
        }
    }

    public function down(PDO $db): void
    {
        if ($this->hasColumn($db)) {
            $db->exec('ALTER TABLE users DROP INDEX uq_oa_user, DROP COLUMN oa_user_id');
        }
        $db->exec('DROP TABLE IF EXISTS oa_users');
        $db->exec("DELETE FROM settings WHERE `key` IN ('oa_since', 'oa_last')");
    }

    private function hasColumn(PDO $db): bool
    {
        return (int) $db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'oa_user_id'")->fetchColumn() > 0;
    }
};
