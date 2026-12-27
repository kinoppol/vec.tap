<?php
declare(strict_types=1);

return [
    'name' => 'ประวัติการลาและการไปราชการของครูและบุคลากรจาก RVC-ONE',
    'statements' => [
        // people_id คือเลขประจำตัวประชาชน จับคู่กับ teachers.rms_people_id ตอนอ่าน ครูที่ซิงค์มาทีหลังจึงเห็นประวัติเดิมด้วย
        "CREATE TABLE IF NOT EXISTS oa_leaves (
            school_id INT UNSIGNED NOT NULL,
            people_late_id INT UNSIGNED NOT NULL,
            people_id VARCHAR(13) NOT NULL,
            type_id INT UNSIGNED NOT NULL,
            type_name VARCHAR(100) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days DECIMAL(6,1) NOT NULL DEFAULT 0,
            synced_at DATETIME NOT NULL,
            PRIMARY KEY (school_id, people_late_id),
            KEY idx_oa_leaves_person (school_id, people_id, start_date),
            KEY idx_oa_leaves_date (school_id, start_date),
            CONSTRAINT fk_oa_leaves_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS leave_since VARCHAR(40) NULL',
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS leave_finished_at DATETIME NULL',
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS leave_ok TINYINT(1) NULL',
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS leave_message TEXT NULL',
    ],
];
