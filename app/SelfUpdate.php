<?php
declare(strict_types=1);

/**
 * อัปเดตโค้ดของระบบจาก git remote ด้วย fetch + reset --hard
 * คำสั่ง git ทุกตัวเขียนตายตัวในไฟล์นี้และรันแบบ array ผ่าน proc_open (ไม่ผ่าน shell)
 */
final class SelfUpdate
{
    private const SKIP_DIRS = ['storage', 'config', 'node_modules'];

    public static function root(): string
    {
        return app_root();
    }

    public static function historyPath(): string
    {
        return app_root() . '/storage/logs/self-update.log';
    }

    /** คืนเหตุผลที่ใช้ปุ่มไม่ได้ หรือ null ถ้าพร้อม */
    public static function unavailable(): ?string
    {
        $config = config() ?? [];
        if (array_key_exists('self_update', $config) && $config['self_update'] === false) {
            return 'ปิดการอัปเดตผ่านหน้าเว็บไว้ใน config/config.php (self_update => false)';
        }
        if (!is_dir(self::root() . '/.git')) {
            return 'ไม่พบโฟลเดอร์ .git ระบบนี้ไม่ได้ติดตั้งด้วย git clone';
        }
        if (!function_exists('proc_open')) {
            return 'proc_open ถูกปิดใน php.ini (disable_functions) ของเว็บเซิร์ฟเวอร์';
        }
        if (self::gitBinary() === null) {
            return 'ไม่พบคำสั่ง git ที่เว็บเซิร์ฟเวอร์เรียกใช้ได้ ติดตั้ง git หรือกำหนด git_binary ใน config/config.php';
        }
        return null;
    }

    public static function gitBinary(): ?string
    {
        static $found = false;
        static $binary = null;
        if ($found) {
            return $binary;
        }
        $found = true;
        $config = config() ?? [];
        $candidates = [];
        if (!empty($config['git_binary']) && is_string($config['git_binary'])) {
            $candidates[] = $config['git_binary'];
        }
        $candidates[] = 'git';
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = 'C:\\Program Files\\Git\\cmd\\git.exe';
            $candidates[] = 'C:\\Program Files\\Git\\bin\\git.exe';
            $candidates[] = 'C:\\Program Files (x86)\\Git\\cmd\\git.exe';
        } else {
            $candidates[] = '/usr/bin/git';
            $candidates[] = '/usr/local/bin/git';
        }
        foreach ($candidates as $candidate) {
            if ($candidate !== 'git' && !is_file($candidate)) {
                continue;
            }
            $result = self::exec([$candidate, '--version'], 15);
            if ($result['code'] === 0 && str_starts_with($result['out'], 'git version')) {
                $binary = $candidate;
                return $binary;
            }
        }
        return null;
    }

    /** ตรวจว่าบัญชีที่ PHP รันอยู่เขียนไฟล์ของระบบได้ครบ คืนข้อความปัญหาหรือ null */
    public static function permissionProblem(): ?string
    {
        $root = self::root();
        $bad = [];
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                static function (SplFileInfo $file, string $key, RecursiveDirectoryIterator $iterator) use ($root): bool {
                    if (!$iterator->hasChildren()) {
                        return true;
                    }
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    return !in_array($relative, self::SKIP_DIRS, true);
                }
            ),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $bad = self::checkWritable($root, $uid, $bad);
        $objects = str_replace('\\', '/', $root) . '/.git/objects/';
        foreach ($iterator as $file) {
            // git ตั้งไฟล์ object เป็นอ่านอย่างเดียวโดยตั้งใจ ตรวจเฉพาะโฟลเดอร์ที่ต้องสร้างไฟล์ใหม่ได้
            if ($file->isFile() && str_starts_with(str_replace('\\', '/', $file->getPathname()), $objects)) {
                continue;
            }
            $bad = self::checkWritable($file->getPathname(), $uid, $bad);
            if (count($bad) >= 5) {
                break;
            }
        }
        if ($bad === []) {
            return null;
        }
        $list = implode(', ', array_map(
            static fn (string $path): string => str_replace('\\', '/', substr($path, strlen($root) + 1)) ?: '.',
            $bad
        ));
        $who = self::webUser();
        if (PHP_OS_FAMILY === 'Windows') {
            return "บัญชี {$who} เขียนไฟล์ของระบบได้ไม่ครบ (เช่น {$list}) ให้สิทธิ์ Modify กับโฟลเดอร์ {$root} แก่บัญชีที่รัน Apache";
        }
        return "บัญชี {$who} เขียนไฟล์ของระบบได้ไม่ครบ (เช่น {$list}) แก้ด้วยคำสั่ง: sudo chown -R {$who}:{$who} {$root}";
    }

    private static function checkWritable(string $path, ?int $uid, array $bad): array
    {
        if (!is_writable($path) || ($uid !== null && @fileowner($path) !== $uid)) {
            $bad[] = $path;
        }
        return $bad;
    }

    public static function webUser(): string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            $info = posix_getpwuid(posix_geteuid());
            if (is_array($info) && !empty($info['name'])) {
                return (string) $info['name'];
            }
        }
        return (string) (getenv('USERNAME') ?: getenv('USER') ?: get_current_user());
    }

    /** ข้อมูลรุ่นปัจจุบัน ไม่ใช้เครือข่าย */
    public static function status(): array
    {
        $head = self::git(['log', '-1', '--format=%h%x09%H%x09%ad%x09%an%x09%s', '--date=format-local:%Y-%m-%d %H:%M:%S'], 20);
        $parts = explode("\t", trim($head['out']), 5);
        $branch = trim(self::git(['rev-parse', '--abbrev-ref', 'HEAD'], 20)['out']);
        $dirty = self::git(['status', '--porcelain', '--untracked-files=no'], 30);
        $files = [];
        // บรรทัด porcelain เป็น "XY path" ห้าม trim ทั้งก้อนก่อน เพราะ X อาจเป็นช่องว่าง
        foreach (preg_split('/\R/', rtrim($dirty['out'])) ?: [] as $line) {
            if (strlen($line) > 3) {
                $files[] = trim(substr($line, 3), " \"");
            }
        }
        $upstream = self::upstream();
        $ahead = self::git(['rev-list', '--count', $upstream . '..HEAD'], 20);
        return [
            'short' => $parts[0] ?? '',
            'hash' => $parts[1] ?? '',
            'date' => $parts[2] ?? '',
            'author' => $parts[3] ?? '',
            'subject' => $parts[4] ?? '',
            'branch' => $branch,
            'upstream' => $upstream,
            'dirty' => $files,
            'ahead' => $ahead['code'] === 0 ? (int) trim($ahead['out']) : 0,
        ];
    }

    public static function upstream(): string
    {
        $result = self::git(['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}'], 20);
        $name = trim($result['out']);
        if ($result['code'] === 0 && preg_match('#^[A-Za-z0-9._-]+/[A-Za-z0-9._/-]+$#', $name)) {
            return $name;
        }
        return 'origin/main';
    }

    /** fetch แล้วคืนรายการ commit ที่ยังไม่มีในเครื่อง */
    public static function check(): array
    {
        $fetch = self::fetch();
        if (!$fetch['ok']) {
            return $fetch;
        }
        $upstream = self::upstream();
        $log = self::git(['log', '--format=%h%x09%ad%x09%an%x09%s', '--date=format-local:%Y-%m-%d %H:%M:%S', 'HEAD..' . $upstream], 30);
        if ($log['code'] !== 0) {
            return ['ok' => false, 'message' => 'อ่านรายการ commit จาก ' . $upstream . ' ไม่ได้', 'output' => $fetch['output'] . $log['out']];
        }
        $commits = [];
        foreach (preg_split('/\R/', trim($log['out'])) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode("\t", $line, 4);
            $commits[] = [
                'short' => $parts[0] ?? '',
                'date' => $parts[1] ?? '',
                'author' => $parts[2] ?? '',
                'subject' => $parts[3] ?? '',
            ];
        }
        return [
            'ok' => true,
            'message' => $commits === [] ? 'ระบบเป็นรุ่นล่าสุดแล้ว' : 'มีอัปเดตใหม่ ' . count($commits) . ' รายการ',
            'commits' => $commits,
            'output' => $fetch['output'],
        ];
    }

    /** fetch แล้ว reset --hard ไปที่ upstream */
    public static function update(): array
    {
        $before = trim(self::git(['rev-parse', '--short', 'HEAD'], 20)['out']);
        $fetch = self::fetch();
        if (!$fetch['ok']) {
            return $fetch + ['before' => $before, 'after' => $before];
        }
        $upstream = self::upstream();
        $reset = self::git(['reset', '--hard', $upstream], 120);
        $output = $fetch['output'] . '$ git reset --hard ' . $upstream . "\n" . $reset['out'];
        if ($reset['code'] !== 0) {
            return ['ok' => false, 'message' => self::explain($reset['out'], 'git reset --hard ไม่สำเร็จ'), 'output' => $output, 'before' => $before, 'after' => $before];
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $after = trim(self::git(['rev-parse', '--short', 'HEAD'], 20)['out']);
        return [
            'ok' => true,
            'message' => $before === $after ? 'ไม่มีโค้ดใหม่ ระบบเป็นรุ่นล่าสุดแล้ว' : 'อัปเดตจาก ' . $before . ' เป็น ' . $after . ' แล้ว',
            'output' => $output,
            'before' => $before,
            'after' => $after,
        ];
    }

    private static function fetch(): array
    {
        $output = '';
        $result = ['code' => -1, 'out' => '', 'timeout' => false];
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $result = self::git(['fetch', '--prune', 'origin'], 120);
            $output .= '$ git fetch --prune origin' . ($attempt > 1 ? ' (ครั้งที่ ' . $attempt . ')' : '') . "\n" . $result['out'];
            if ($result['code'] === 0) {
                return ['ok' => true, 'output' => $output];
            }
            if (!preg_match('/Could not resolve host|Temporary failure in name resolution/i', $result['out'])) {
                break;
            }
            sleep(2);
        }
        $message = $result['timeout']
            ? 'git fetch ใช้เวลานานเกินกำหนด ตรวจการเชื่อมต่อเครือข่ายของเซิร์ฟเวอร์'
            : self::explain($result['out'], 'git fetch ไม่สำเร็จ');
        return ['ok' => false, 'message' => $message, 'output' => $output];
    }

    public static function explain(string $output, string $fallback): string
    {
        $rules = [
            '/Could not resolve host|Temporary failure in name resolution/i' => 'เซิร์ฟเวอร์แปลงชื่อโฮสต์ของ remote ไม่ได้ (DNS) ตรวจ DNS และไฟร์วอลล์ขาออก',
            '/could not read Username|Authentication failed|terminal prompts disabled/i' => 'ไม่มีสิทธิ์อ่าน repository ตั้ง deploy key หรือ token แบบอ่านอย่างเดียวให้บัญชีที่รันเว็บ',
            '/Permission denied \(publickey\)|Host key verification failed/i' => 'เชื่อม SSH ไปที่ remote ไม่ได้ ตรวจ deploy key และ known_hosts ของบัญชีที่รันเว็บ',
            '/dubious ownership/i' => 'git ปฏิเสธ repository เพราะเจ้าของไฟล์ไม่ตรงกับบัญชีที่รันเว็บ',
            '/index\.lock|cannot lock ref|Unable to create .*\.lock/i' => 'มี git อีกโปรเซสทำงานอยู่ หรือมีไฟล์ .lock ค้าง ถ้าแน่ใจว่าไม่มี git รันอยู่ให้ลบไฟล์ .lock ใน .git',
            '/Permission denied|Operation not permitted|unable to unlink|insufficient permission/i' => 'บัญชีที่รันเว็บเขียนไฟล์ใน .git หรือโฟลเดอร์ระบบไม่ได้',
            '/unknown revision|ambiguous argument/i' => 'ไม่พบ branch ปลายทางบน remote ตั้ง upstream ด้วย git branch -u origin/main',
            '/Failed to connect|Connection timed out|Connection refused|unable to access/i' => 'เชื่อมต่อ remote ไม่ได้ ตรวจเครือข่ายขาออกหรือ proxy ของเซิร์ฟเวอร์',
        ];
        foreach ($rules as $pattern => $message) {
            if (preg_match($pattern, $output)) {
                return $message;
            }
        }
        return $fallback;
    }

    /** คำสั่งสำหรับอัปเดตด้วยมือ เมื่อปุ่มใช้ไม่ได้ */
    public static function manualCommand(): string
    {
        $root = self::root();
        if (PHP_OS_FAMILY === 'Windows') {
            return 'git -C "' . $root . '" fetch --prune origin && git -C "' . $root . '" reset --hard origin/main';
        }
        return 'sudo -u ' . self::webUser() . ' git -C ' . $root . ' pull --ff-only';
    }

    public static function history(int $limit = 20): array
    {
        $path = self::historyPath();
        if (!is_file($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $rows = [];
        foreach (array_reverse(array_slice($lines, -$limit)) as $line) {
            $row = json_decode($line, true);
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    public static function log(array $user, string $action, array $result, array $migrations = []): void
    {
        $dir = dirname(self::historyPath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $row = [
            'at' => date('Y-m-d H:i:s'),
            'user' => (string) ($user['username'] ?? ''),
            'name' => (string) ($user['display_name'] ?? ''),
            'ip' => client_ip(),
            'action' => $action,
            'ok' => !empty($result['ok']),
            'message' => (string) ($result['message'] ?? ''),
            'before' => (string) ($result['before'] ?? ''),
            'after' => (string) ($result['after'] ?? ''),
            'migrations' => $migrations,
            'output' => mb_substr((string) ($result['output'] ?? ''), 0, 8000),
        ];
        @file_put_contents(self::historyPath(), json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    private static function git(array $args, int $timeout): array
    {
        $binary = self::gitBinary() ?? 'git';
        $root = self::root();
        return self::exec(
            [$binary, '-c', 'safe.directory=' . str_replace('\\', '/', $root), '-c', 'core.quotepath=off', ...$args],
            $timeout,
            $root
        );
    }

    /** รันคำสั่งแบบ array (ไม่ผ่าน shell) พร้อม timeout */
    private static function exec(array $argv, int $timeout, ?string $cwd = null): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upd');
        if ($tmp === false) {
            return ['code' => -1, 'out' => 'สร้างไฟล์ชั่วคราวไม่ได้', 'timeout' => false];
        }
        $env = getenv();
        $env['GIT_TERMINAL_PROMPT'] = '0';
        $env['LC_ALL'] = 'C';
        $env['LANG'] = 'C';
        if (empty($env['HOME']) || !is_writable((string) $env['HOME'])) {
            $env['HOME'] = app_root() . '/storage/cache';
        }
        $process = @proc_open(
            $argv,
            [0 => ['pipe', 'r'], 1 => ['file', $tmp, 'w'], 2 => ['redirect', 1]],
            $pipes,
            $cwd ?? self::root(),
            $env,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            @unlink($tmp);
            return ['code' => -1, 'out' => 'เริ่มคำสั่งไม่ได้', 'timeout' => false];
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $exit = -1;
        $timedOut = false;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process);
                break;
            }
            usleep(50000);
        }
        proc_close($process);
        $out = (string) @file_get_contents($tmp);
        @unlink($tmp);
        return ['code' => $timedOut ? -1 : $exit, 'out' => $out, 'timeout' => $timedOut];
    }
}
