<?php
declare(strict_types=1);

return [
    'name' => 'เก็บข้อมูลบุคคลจาก RVC-ONE ให้ครบทุกช่อง (อีเมล ชื่อผู้ใช้ เบอร์โทร วันเกิด แผนก และหน้าที่รับผิดชอบ)',
    'statements' => [
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_department VARCHAR(255) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_email VARCHAR(255) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_google_email VARCHAR(255) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_username VARCHAR(128) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_phones VARCHAR(255) NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_birthdate DATE NULL',
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS oa_duties TEXT NULL',

        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_google_email VARCHAR(255) NULL',
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_username VARCHAR(128) NULL',
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_phones VARCHAR(255) NULL',
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_birthdate DATE NULL',
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_updated_at DATETIME NULL',

        // รอบซิงค์ถัดไปต้องดึงทั้งหมดใหม่ เพื่อเติมช่องที่เพิ่งเริ่มเก็บ (UserSync::DATA_VERSION)
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS data_version INT UNSIGNED NOT NULL DEFAULT 0',
    ],
];
