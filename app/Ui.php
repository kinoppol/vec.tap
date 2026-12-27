<?php
declare(strict_types=1);

function app_shell(string $currentPage): array
{
    $user = Auth::user();
    $schoolId = $user ? SchoolContext::id() : 0;
    $school = $schoolId > 0 ? SchoolContext::current() : null;
    $settings = $schoolId > 0 ? Repo::ai($schoolId) : null;
    $catalog = ai_catalog();
    $preferred = (int) ($_SESSION['ai_model_id'][$schoolId] ?? 0);
    $working = $schoolId > 0 ? Repo::resolveModel($schoolId, $preferred) : null;
    $providerKey = is_array($working) ? (string) $working['provider'] : 'openrouter';
    $provider = $catalog[$providerKey] ?? $catalog['openrouter'];
    $connected = is_array($working) && ($working['last_test_status'] ?? '') === 'ok';
    $aiModels = $schoolId > 0 ? Repo::enabledModels($schoolId) : [];
    $term = $schoolId > 0 ? Repo::term($schoolId) : null;
    if ($schoolId > 0 && in_array($currentPage, ['schedule', 'print'], true)) {
        $pickedTerm = (int) ($_SESSION['schedule_term'][$schoolId] ?? 0);
        foreach (Repo::terms($schoolId) as $item) {
            if ((int) $item['id'] === $pickedTerm) {
                $term = $item;
                break;
            }
        }
    }

    $item = static function (string $key, string $label, string $icon) use ($currentPage): array {
        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'href' => url('/' . $key),
            'active' => $currentPage === $key,
        ];
    };

    $main = [
        $item('dashboard', 'แดชบอร์ด', 'bi-grid-1x2'),
        $item('schedule', 'จัดตารางเรียน', 'bi-calendar3-week'),
        $item('print', 'พิมพ์ตาราง', 'bi-printer'),
        $item('policies', 'นโยบายการจัดตาราง', 'bi-sliders'),
        $item('skills', 'วิเคราะห์ทักษะครู', 'bi-diagram-3'),
        $item('leaves', 'การลาและไปราชการ', 'bi-calendar-x'),
    ];
    // ครูเห็นเมนูนี้เมื่อเป็นตัวแทนแผนก
    if ($user && $schoolId > 0 && (Claims::isAdmin($user) || (Claims::ready() && Claims::depts($user, $schoolId) !== []))) {
        $main[] = $item('claims', 'เบิกค่าสอน', 'bi-cash-coin');
    }
    // แท็บของหน้าตั้งค่า แต่ละแท็บเป็นหน้าเดิมที่มี URL และสิทธิ์ของตัวเอง
    $settingsTabs = [
        $item('data', 'ข้อมูลพื้นฐาน', 'bi-database'),
        $item('ai', 'ผู้ช่วย AI', 'bi-cpu'),
    ];
    if ($user && in_array($user['role'], ['superadmin', 'school_admin'], true)) {
        $settingsTabs[] = $item('users', 'ผู้ใช้', 'bi-person-gear');
    }
    if ($user && $user['role'] === 'superadmin') {
        $settingsTabs[] = $item('sync', 'ซิงค์ RVC-ONE', 'bi-people');
        $settingsTabs[] = $item('schools', 'สถานศึกษา', 'bi-buildings');
        $settingsTabs[] = $item('migrations', 'ฐานข้อมูล', 'bi-arrow-repeat');
        $settingsTabs[] = $item('update', 'อัปเดตระบบ', 'bi-cloud-arrow-down');
    }
    $inSettings = in_array(true, array_column($settingsTabs, 'active'), true);
    $settingsItem = ['active' => $inSettings] + $item('settings', 'ตั้งค่า', 'bi-gear');

    $prompts = match ($user['role'] ?? '') {
        'teacher' => ['สรุปตารางสอนของฉัน', 'ขอจัดตารางใหม่', 'ตรวจขนาดห้อง'],
        'school_admin', 'superadmin' => ['จัดตารางอัตโนมัติ', 'เพิ่มนโยบาย ครูสอนไม่เกิน 6 ชม./วัน', 'วิเคราะห์ทักษะครู'],
        default => ['จัดตารางอัตโนมัติ', 'วิเคราะห์ทักษะครู', 'แก้นโยบายข้อ 4'],
    };

    return [
        'user' => $user,
        'roleLabel' => $user ? role_label((string) $user['role']) : '',
        'initial' => $user ? user_initial((string) $user['display_name']) : '',
        'school' => $school,
        'schools' => $user && $user['role'] === 'superadmin' ? Repo::schools() : ($school ? [$school] : []),
        'canSwitch' => SchoolContext::canSwitch(),
        'termLabel' => $term['label'] ?? 'ยังไม่มีภาคเรียน',
        'providerName' => is_array($working) ? (string) $working['label'] : $provider['name'],
        'aiConnected' => $connected,
        'aiModels' => $aiModels,
        'aiModelId' => (int) ($working['id'] ?? 0),
        'navMain' => $main,
        'navSettings' => $settingsItem,
        'settingsTabs' => $inSettings ? $settingsTabs : [],
        'prompts' => $prompts,
        'chat' => $_SESSION['chat'][$schoolId] ?? [[
            'ai' => 1,
            'text' => 'สวัสดีค่ะ ฉันเป็นผู้ช่วย AI ของระบบจัดตาราง สั่งงานได้ตามสิทธิ์ของบทบาทคุณ เช่น จัดตารางอัตโนมัติ วิเคราะห์ทักษะครู หรือตรวจขนาดห้องเรียน',
        ]],
        'flash' => flash(),
        'pageTitle' => [
            'dashboard' => 'แดชบอร์ด',
            'schedule' => 'จัดตารางเรียน',
            'print' => 'พิมพ์ตาราง',
            'policies' => 'นโยบายการจัดตาราง',
            'skills' => 'วิเคราะห์ทักษะครูและแบ่งรายวิชา',
            'leaves' => 'การลาและไปราชการ',
            'claims' => 'เบิกค่าสอนเกินภาระงาน',
            'data' => 'ข้อมูลพื้นฐาน',
            'sync' => 'ซิงค์ผู้ใช้ RVC-ONE',
            'users' => 'จัดการผู้ใช้',
            'ai' => 'ตั้งค่าผู้ช่วย AI',
            'schools' => 'สถานศึกษา',
            'migrations' => 'ปรับปรุงฐานข้อมูล',
            'update' => 'อัปเดตระบบ',
        ][$currentPage] ?? '',
    ];
}
