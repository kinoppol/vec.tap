<?php
declare(strict_types=1);

return [
    'name' => 'วันเปิด–ปิดภาคเรียนและวันหยุดจาก RVC-ONE',
    'statements' => [
        // rvc = มาจาก RVC-ONE การซิงค์แก้หรือลบได้ · app = กรอกในระบบหรือนำเข้าเดิม การซิงค์ไม่ลบ
        "ALTER TABLE terms ADD COLUMN IF NOT EXISTS dates_source VARCHAR(8) NOT NULL DEFAULT 'app'",
        "ALTER TABLE holidays ADD COLUMN IF NOT EXISTS source VARCHAR(8) NOT NULL DEFAULT 'app'",
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS calendar_finished_at DATETIME NULL',
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS calendar_ok TINYINT(1) NULL',
        'ALTER TABLE oa_sync_state ADD COLUMN IF NOT EXISTS calendar_message TEXT NULL',
    ],
];
