<?php
declare(strict_types=1);

return [
    'name' => 'กลุ่มเรียนของนักเรียนจาก RVC-ONE ใช้สร้างกลุ่มและนับจำนวนผู้เรียน',
    'statements' => [
        // ว่าง = group_code มาจากการนำเข้า RMS เดิม ไม่ใช้นับ
        'ALTER TABLE students ADD COLUMN IF NOT EXISTS oa_group_term VARCHAR(16) NULL',
    ],
];
