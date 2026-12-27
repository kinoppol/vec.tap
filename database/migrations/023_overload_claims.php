<?php
declare(strict_types=1);

return [
    'name' => 'เบิกค่าสอนเกินภาระงาน: งวดเบิก ตัวแทนแผนก สอนแทน สอนชดเชย และสลับคาบ',
    'statements' => [
        // อัตรา ภาระงาน และผู้ลงชื่อของแต่ละภาคเรียน เก็บเป็น JSON ภาคเรียนใหม่รับค่าจากภาคเรียนล่าสุด
        "CREATE TABLE IF NOT EXISTS claim_settings (
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            data TEXT NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (school_id, term_id),
            CONSTRAINT fk_claim_settings_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_settings_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS claim_delegates (
            school_id INT UNSIGNED NOT NULL,
            dept VARCHAR(190) NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (school_id, dept, teacher_id),
            KEY idx_claim_delegates_teacher (teacher_id),
            CONSTRAINT fk_claim_delegates_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_delegates_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // snapshot คือเอกสารทั้งงวด ณ เวลาที่ปิดงวด พิมพ์ซ้ำได้ตรงเดิมแม้ตารางสอนเปลี่ยน
        "CREATE TABLE IF NOT EXISTS claim_periods (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            dept VARCHAR(190) NOT NULL,
            week_from TINYINT UNSIGNED NOT NULL,
            week_to TINYINT UNSIGNED NOT NULL,
            doc_date DATE NOT NULL,
            snapshot LONGTEXT NULL,
            closed_at DATETIME NULL,
            closed_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_claim_periods (school_id, term_id, dept, week_from),
            CONSTRAINT fk_claim_periods_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_periods_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // การลาที่ตัวแทนแผนกบันทึกเอง ใช้คู่กับ oa_leaves ที่โอนจาก RVC-ONE
        "CREATE TABLE IF NOT EXISTS claim_absences (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            type_id TINYINT UNSIGNED NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_claim_absences_teacher (teacher_id, start_date),
            CONSTRAINT fk_claim_absences_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_absences_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // หนึ่งแถวต่อหนึ่งคาบที่ครูไม่อยู่ เก็บวิชาและกลุ่มไว้ด้วย เพราะครูที่สอนแทนใช้แสดงในใบเบิกของตัวเอง
        "CREATE TABLE IF NOT EXISTS teaching_changes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            kind VARCHAR(12) NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            lesson_date DATE NOT NULL,
            start_period TINYINT UNSIGNED NOT NULL,
            length_periods TINYINT UNSIGNED NOT NULL,
            subject_code VARCHAR(32) NOT NULL,
            subject_name VARCHAR(255) NOT NULL,
            group_names VARCHAR(500) NOT NULL,
            partner_id INT UNSIGNED NULL,
            other_date DATE NULL,
            other_start TINYINT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_teaching_changes (teacher_id, lesson_date, start_period),
            KEY idx_teaching_changes_partner (partner_id),
            KEY idx_teaching_changes_term (school_id, term_id, lesson_date),
            CONSTRAINT fk_teaching_changes_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_teaching_changes_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE,
            CONSTRAINT fk_teaching_changes_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE,
            CONSTRAINT fk_teaching_changes_partner FOREIGN KEY (partner_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        // week = 0 คือค่าประจำของภาคเรียน สัปดาห์อื่นใช้แทนค่าประจำเฉพาะสัปดาห์นั้น
        "CREATE TABLE IF NOT EXISTS claim_plans (
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            week TINYINT UNSIGNED NOT NULL,
            quota TINYINT UNSIGNED NULL,
            hours TEXT NULL,
            PRIMARY KEY (term_id, teacher_id, week),
            KEY idx_claim_plans_school (school_id),
            CONSTRAINT fk_claim_plans_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_plans_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_plans_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS claim_group_counts (
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            group_name VARCHAR(190) NOT NULL,
            students SMALLINT UNSIGNED NOT NULL,
            PRIMARY KEY (term_id, group_name),
            KEY idx_claim_group_counts_school (school_id),
            CONSTRAINT fk_claim_group_counts_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_claim_group_counts_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
];
