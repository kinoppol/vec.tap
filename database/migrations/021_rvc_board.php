<?php
declare(strict_types=1);

return [
    'name' => 'ลงตารางสอนจาก RVC-ONE บนกระดานอัตโนมัติ: คาบที่ไม่มีกลุ่มเรียน ครูและห้องรายคาบ ครูสอนร่วม และรายงานคาบที่ลงไม่ได้',
    'statements' => [
        // คาบที่ไม่มีกลุ่มเรียน (เช่น ฝึกงาน) ผูกกับภาคเรียนโดยตรง
        'ALTER TABLE timetable_entries MODIFY COLUMN group_id INT UNSIGNED NULL',
        'ALTER TABLE timetable_entries ADD COLUMN IF NOT EXISTS term_id INT UNSIGNED NULL',
        // ครูและห้องของคาบนี้โดยเฉพาะ ว่าง = ใช้ครูและห้องของรายวิชา
        'ALTER TABLE timetable_entries ADD COLUMN IF NOT EXISTS teacher_id INT UNSIGNED NULL',
        'ALTER TABLE timetable_entries ADD COLUMN IF NOT EXISTS room_id INT UNSIGNED NULL',
        'ALTER TABLE timetable_entries ADD KEY IF NOT EXISTS idx_entries_term (school_id, term_id)',
        'ALTER TABLE timetable_entries ADD CONSTRAINT fk_entries_term FOREIGN KEY IF NOT EXISTS (term_id) REFERENCES terms (id) ON DELETE CASCADE',
        'ALTER TABLE timetable_entries ADD CONSTRAINT fk_entries_teacher FOREIGN KEY IF NOT EXISTS (teacher_id) REFERENCES teachers (id) ON DELETE SET NULL',
        'ALTER TABLE timetable_entries ADD CONSTRAINT fk_entries_room FOREIGN KEY IF NOT EXISTS (room_id) REFERENCES rooms (id) ON DELETE SET NULL',
        "CREATE TABLE IF NOT EXISTS timetable_entry_teachers (
            entry_id INT UNSIGNED NOT NULL,
            teacher_id INT UNSIGNED NOT NULL,
            room_id INT UNSIGNED NULL,
            PRIMARY KEY (entry_id, teacher_id),
            KEY idx_entry_teachers_teacher (teacher_id),
            CONSTRAINT fk_entry_teachers_entry FOREIGN KEY (entry_id) REFERENCES timetable_entries (id) ON DELETE CASCADE,
            CONSTRAINT fk_entry_teachers_teacher FOREIGN KEY (teacher_id) REFERENCES teachers (id) ON DELETE CASCADE,
            CONSTRAINT fk_entry_teachers_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS rvc_board_reports (
            school_id INT UNSIGNED NOT NULL,
            term_id INT UNSIGNED NOT NULL,
            placed_at DATETIME NOT NULL,
            summary TEXT NOT NULL,
            issues MEDIUMTEXT NOT NULL,
            removed MEDIUMTEXT NOT NULL,
            PRIMARY KEY (school_id, term_id),
            CONSTRAINT fk_rvc_reports_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
            CONSTRAINT fk_rvc_reports_term FOREIGN KEY (term_id) REFERENCES terms (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ],
];
