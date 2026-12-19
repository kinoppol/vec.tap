<?php
declare(strict_types=1);

/**
 * ซิงค์รายชื่อผู้ใช้จาก RVC-ONE จาก cron หรือ Task Scheduler
 *   php scripts/user-sync.php          ดึงเฉพาะที่เปลี่ยนตั้งแต่รอบที่แล้ว
 *   php scripts/user-sync.php --full   ดึงทั้งหมดใหม่
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (!installed()) {
    fwrite(STDERR, "vec-tap: ระบบยังไม่ได้ติดตั้ง\n");
    exit(1);
}
set_time_limit(0);
$result = UserSync::run(in_array('--full', $argv, true), 'cli');
echo ($result['ok'] ? 'OK ' : 'FAIL ') . $result['message'] . PHP_EOL;
exit($result['ok'] ? 0 : 1);
