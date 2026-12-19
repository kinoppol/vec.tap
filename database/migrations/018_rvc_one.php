<?php
declare(strict_types=1);

return [
    'name' => 'เชื่อมผู้ใช้กับ RVC-ONE (SSO และซิงค์รายชื่อครู บุคลากร และนักเรียน)',
    'statements' => [
        'ALTER TABLE users ADD COLUMN IF NOT EXISTS oa_user_id INT UNSIGNED NULL',
        'ALTER TABLE users ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1',
        'ALTER TABLE users ADD UNIQUE KEY IF NOT EXISTS uq_users_oa (oa_user_id)',

        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_user_id INT UNSIGNED NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_position VARCHAR(255) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_updated_at DATETIME NULL',
        'ALTER TABLE teachers ADD UNIQUE KEY IF NOT EXISTS uq_teachers_oa (school_id, oa_user_id)',

        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_user_id INT UNSIGNED NULL',
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_status VARCHAR(16) NULL',
        'ALTER TABLE students ADD UNIQUE KEY IF NOT EXISTS uq_students_oa (school_id, oa_user_id)',

        "CREATE TABLE IF NOT EXISTS oa_sync_state (
            school_id INT UNSIGNED NOT NULL,
            since_time VARCHAR(40) NULL,
            last_started_at DATETIME NULL,
            last_finished_at DATETIME NULL,
            last_ok TINYINT(1) NULL,
            last_message TEXT NULL,
            PRIMARY KEY (school_id),
            CONSTRAINT fk_oa_sync_state_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
];
