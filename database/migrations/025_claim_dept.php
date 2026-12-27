<?php
declare(strict_types=1);

return [
    'name' => 'แผนกวิชาที่ใช้ทำเอกสารเบิกค่าสอน แยกจากงานอื่นที่ RVC-ONE ส่งรวมมา',
    'statements' => [
        // แผนกที่ผู้ดูแลกำหนดเอง ใช้เมื่อครูอยู่หลายแผนกหรือ RVC-ONE ไม่ส่งแผนกมา การซิงค์ไม่แตะคอลัมน์นี้
        'ALTER TABLE teachers ADD COLUMN IF NOT EXISTS claim_dept VARCHAR(190) NULL',
        // งวดและตัวแทนที่สร้างไว้ด้วยข้อความรวม «แผนกวิชา…, งาน…»
        "UPDATE IGNORE claim_periods SET dept = TRIM(SUBSTRING_INDEX(dept, ',', 1)) WHERE dept LIKE 'แผนก%,%'",
        "UPDATE IGNORE claim_delegates SET dept = TRIM(SUBSTRING_INDEX(dept, ',', 1)) WHERE dept LIKE 'แผนก%,%'",
    ],
];
