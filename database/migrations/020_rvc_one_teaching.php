<?php
declare(strict_types=1);

return [
    'name' => 'เก็บตารางสอนและกลุ่มที่ปรึกษาที่ RVC-ONE ส่งมาตอนครูเข้าสู่ระบบ',
    'statements' => [
        "CREATE TABLE IF NOT EXISTS oa_teaching (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id INT UNSIGNED NOT NULL,
            oa_user_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NULL,
            term_key VARCHAR(16) NOT NULL,
            subject_code VARCHAR(32) NULL,
            subject_name VARCHAR(255) NULL,
            credit VARCHAR(16) NULL,
            day TINYINT UNSIGNED NULL,
            period_from TINYINT UNSIGNED NULL,
            period_to TINYINT UNSIGNED NULL,
            time_from VARCHAR(5) NULL,
            time_to VARCHAR(5) NULL,
            room VARCHAR(64) NULL,
            building VARCHAR(128) NULL,
            group_code VARCHAR(32) NULL,
            group_name VARCHAR(128) NULL,
            fetched_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_oa_teaching_teacher (school_id, teacher_id, term_key),
            KEY idx_oa_teaching_user (school_id, oa_user_id, term_key),
            CONSTRAINT fk_oa_teaching_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS oa_advising (
            school_id INT UNSIGNED NOT NULL,
            oa_user_id INT UNSIGNED NOT NULL,
            term_key VARCHAR(16) NOT NULL,
            group_code VARCHAR(32) NOT NULL,
            group_name VARCHAR(128) NULL,
            grade VARCHAR(64) NULL,
            fetched_at DATETIME NOT NULL,
            PRIMARY KEY (school_id, oa_user_id, term_key, group_code),
            CONSTRAINT fk_oa_advising_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
];
