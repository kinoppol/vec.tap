<?php
declare(strict_types=1);

/**
 * คัดลอกเป็น config.php ผ่านตัวติดตั้ง install.php
 * ไฟล์นี้เป็นเพียงตัวอย่างรูปร่างของการตั้งค่า
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'vec_tap',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app_key' => 'base64:ใส่คีย์ที่ตัวติดตั้งสร้างให้',
    'installed_at' => '',
    // RVC-ONE (SSO และซิงค์ผู้ใช้) ใส่เฉพาะ client_secret ก็พอ ค่าอื่นมีค่าเริ่มต้นใน app/RvcOne.php
    // หรือตั้ง env OA_CLIENT_SECRET แทนก็ได้ ห้าม commit secret
    'oa' => [
        'client_secret' => '',
        // 'base_url' => 'https://workspace.rvc.ac.th/oa',
        // 'client_id' => 'cl_fa828cac75',
        // 'redirect_uri' => 'https://tap.rvc.ac.th/web/auth/callback',
        // 'school_id' => 1,
    ],
];
