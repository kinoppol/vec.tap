<?php
declare(strict_types=1);

return [
    'name' => 'เบิกค่าสอน: คาบสอนที่เพิ่มเอง (ป.ตรี) และคาบที่ไม่คิดเบิก',
    'statements' => [
        // คาบที่ RVC-ONE ไม่ส่งมา ใช้เฉพาะการคิดค่าสอน ไม่ลงกระดานจัดตาราง
        "CREATE TABLE IF NOT EXISTS claim_extra_lessons (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            day_index TINYINT UNSIGNED NOT NULL,
            start_period TINYINT UNSIGNED NOT NULL,
            length_periods TINYINT UNSIGNED NOT NULL,
            subject_code VARCHAR(32) NOT NULL,
            subject_name VARCHAR(255) NOT NULL,
            group_name VARCHAR(190) NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_claim_extra_lessons (term_id, teacher_id, day_index, start_period),
            KEY idx_claim_extra_lessons_school (school_id),
            CONSTRAINT fk_claim_extra_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_extra_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_extra_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // ผูกกับวิชาและกลุ่ม ไม่ผูกกับวันเวลา ย้ายคาบแล้วยังมีผล lesson_hash = sha1(รหัสวิชา|กลุ่มเรียงตามชื่อ)
        "CREATE TABLE IF NOT EXISTS claim_exempt_lessons (
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            lesson_hash CHAR(40) NOT NULL,
            subject_code VARCHAR(32) NOT NULL,
            group_names VARCHAR(500) NOT NULL,
            mode VARCHAR(8) NOT NULL,
            reason VARCHAR(190) NOT NULL DEFAULT '',
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (term_id, teacher_id, lesson_hash),
            KEY idx_claim_exempt_school (school_id),
            CONSTRAINT fk_claim_exempt_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_exempt_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_exempt_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
];
