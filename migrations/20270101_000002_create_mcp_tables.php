<?php
declare(strict_types=1);

/** การเชื่อมต่อจากโปรแกรมภายนอกผ่าน MCP (เช่น Claude Desktop): รหัสเชื่อมต่อรายผู้ใช้ และบันทึกการแก้ไข */
return new class {
    public string $description = 'สร้างตาราง mcp_tokens, mcp_log สำหรับเชื่อมต่อ Claude Desktop';

    public function up(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS mcp_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            name VARCHAR(80) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            scope VARCHAR(10) NOT NULL DEFAULT 'read',
            expires_at DATETIME NULL,
            last_used_at DATETIME NULL,
            last_ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hash (token_hash),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS mcp_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_name VARCHAR(80) NOT NULL DEFAULT '',
            tool VARCHAR(40) NOT NULL,
            message VARCHAR(500) NOT NULL DEFAULT '',
            before_json MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_user (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(PDO $db): void
    {
        $db->exec('DROP TABLE IF EXISTS mcp_log');
        $db->exec('DROP TABLE IF EXISTS mcp_tokens');
    }
};
