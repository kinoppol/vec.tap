<?php
declare(strict_types=1);

final class Auth
{
    public static function insert(
        PDO $pdo,
        ?int $schoolId,
        ?int $teacherId,
        string $username,
        string $password,
        string $displayName,
        string $role
    ): int {
        $statement = $pdo->prepare(
            'INSERT INTO users (school_id, teacher_id, username, password_hash, display_name, role)
             VALUES (:school_id, :teacher_id, :username, :password_hash, :display_name, :role)'
        );
        $statement->execute([
            'school_id' => $schoolId,
            'teacher_id' => $teacherId,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'display_name' => $displayName,
            'role' => $role,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public const MODE_BOTH = 'sso_password';
    public const MODE_SSO_ONLY = 'sso_only';

    /** SSO พร้อมใช้เมื่อตั้ง secret แล้วและซิงค์ผู้ใช้จาก RVC-ONE ครบอย่างน้อยหนึ่งรอบ */
    public static function ssoReady(): bool
    {
        if (!RvcOne::configured()) {
            return false;
        }
        $state = UserSync::state(RvcOne::schoolId());
        return $state !== null && !empty($state['since_time']);
    }

    /** ค่าที่ผู้ดูแลเลือกไว้ใน config */
    public static function loginModeSetting(): string
    {
        $mode = (string) ((config() ?? [])['login_mode'] ?? self::MODE_BOTH);
        return $mode === self::MODE_SSO_ONLY ? self::MODE_SSO_ONLY : self::MODE_BOTH;
    }

    /** โหมดที่ใช้จริง: SSO เท่านั้นได้ต่อเมื่อ SSO พร้อมใช้ ไม่อย่างนั้นเปิดรหัสผ่านไว้ให้ทุกคนเข้าได้ */
    public static function loginMode(): string
    {
        return self::loginModeSetting() === self::MODE_SSO_ONLY && self::ssoReady() ? self::MODE_SSO_ONLY : self::MODE_BOTH;
    }

    public static function setLoginMode(string $mode): void
    {
        if (!in_array($mode, [self::MODE_BOTH, self::MODE_SSO_ONLY], true)) {
            throw new RuntimeException('วิธีเข้าสู่ระบบไม่ถูกต้อง');
        }
        if ($mode === self::MODE_SSO_ONLY && !self::ssoReady()) {
            throw new RuntimeException('ตั้งเป็น SSO เท่านั้นได้หลังตั้ง client_secret และซิงค์ผู้ใช้จาก RVC-ONE สำเร็จอย่างน้อยหนึ่งรอบ');
        }
        config_save(['login_mode' => $mode]);
    }

    /**
     * เข้าด้วยชื่อผู้ใช้และรหัสผ่าน
     * $adminOnly = true (ลิงก์ผู้ดูแลระบบ) หรือโหมด SSO เท่านั้น: รับเฉพาะผู้ดูแลระบบสูงสุด
     */
    public static function attempt(string $username, string $password, bool $adminOnly = false): bool
    {
        $adminOnly = $adminOnly || self::loginMode() === self::MODE_SSO_ONLY;
        $statement = Database::pdo()->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash']) || (int) ($user['is_active'] ?? 1) !== 1) {
            return false;
        }
        if ($adminOnly && $user['role'] !== 'superadmin') {
            return false;
        }
        self::start($user);
        return true;
    }

    /**
     * สร้าง session จากผู้ใช้ที่ RVC-ONE ยืนยันแล้ว (object user จาก verify_token)
     * คืนข้อความปฏิเสธ หรือ null เมื่อเข้าสู่ระบบสำเร็จ
     */
    public static function loginFromRvcOne(array $oaUser): ?string
    {
        $pdo = Database::pdo();
        $oaId = (int) ($oaUser['id'] ?? 0);
        if ($oaId <= 0) {
            return 'ข้อมูลผู้ใช้จาก RVC-ONE ไม่ครบ';
        }
        $find = $pdo->prepare('SELECT * FROM users WHERE oa_user_id = :oa_user_id LIMIT 1');
        $find->execute(['oa_user_id' => $oaId]);
        $user = $find->fetch();
        if (!$user) {
            if (($oaUser['user_type'] ?? '') === 'student') {
                return 'ระบบจัดตารางเรียนเปิดให้ครูและบุคลากรเท่านั้น';
            }
            if (!UserSync::isActive($oaUser)) {
                return 'บัญชี RVC-ONE นี้ถูกระงับ';
            }
            $user = self::linkRvcOne($oaUser);
            if ($user === null) {
                return 'ไม่พบข้อมูลครูหรือบุคลากรที่ตรงกับบัญชี RVC-ONE นี้ กรุณาติดต่อผู้ดูแลระบบ';
            }
        }
        if ((int) ($user['is_active'] ?? 1) !== 1) {
            return 'บัญชีนี้ถูกระงับการใช้งาน';
        }
        self::refreshFromRvcOne($oaUser);
        self::start($user);
        return null;
    }

    /**
     * ข้อมูลจาก verify_token ใหม่กว่ารอบซิงค์ จึงอัปเดตข้อมูลครูและเก็บตารางสอนทุกครั้งที่เข้าสู่ระบบ
     * ถ้าเก็บไม่สำเร็จ ยังให้เข้าสู่ระบบได้ตามปกติ
     */
    private static function refreshFromRvcOne(array $oaUser): void
    {
        $schoolId = RvcOne::schoolId();
        if (($oaUser['user_type'] ?? 'staff') === 'student' || !SchoolContext::exists($schoolId)) {
            return;
        }
        try {
            UserSync::upsertStaff($schoolId, $oaUser);
            RvcTimetable::capture($schoolId, $oaUser, $changedTerm);
            if ($changedTerm !== null) {
                RvcBoard::auto($schoolId, [$changedTerm], 5);
            }
        } catch (Throwable $exception) {
            app_log('RvcOne refresh ' . $exception::class . ' ' . $exception->getMessage());
        }
    }

    /** หา/สร้างบัญชีให้ผู้ใช้ RVC-ONE ที่เข้าครั้งแรก: จับคู่อีเมลกับบัญชีเดิม หรือจับคู่กับครู แล้วสร้างบัญชีครู */
    private static function linkRvcOne(array $oaUser): ?array
    {
        $pdo = Database::pdo();
        $oaId = (int) $oaUser['id'];
        $link = $pdo->prepare('UPDATE users SET oa_user_id = :oa_user_id WHERE id = :id AND oa_user_id IS NULL');
        foreach (['email', 'google_email', 'username'] as $field) {
            $value = trim((string) ($oaUser[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            $statement = $pdo->prepare(
                'SELECT * FROM users WHERE LOWER(username) = LOWER(:username) AND oa_user_id IS NULL AND role <> \'superadmin\' LIMIT 1'
            );
            $statement->execute(['username' => $value]);
            $user = $statement->fetch();
            if ($user) {
                $link->execute(['oa_user_id' => $oaId, 'id' => $user['id']]);
                $user['oa_user_id'] = $oaId;
                return $user;
            }
        }
        $schoolId = RvcOne::schoolId();
        if (!SchoolContext::exists($schoolId)) {
            return null;
        }
        $teacherId = UserSync::upsertStaff($schoolId, $oaUser);
        $statement = $pdo->prepare('SELECT * FROM users WHERE oa_user_id = :oa_user_id OR (teacher_id = :teacher_id AND oa_user_id IS NULL) ORDER BY oa_user_id IS NULL LIMIT 1');
        $statement->execute(['oa_user_id' => $oaId, 'teacher_id' => $teacherId]);
        $user = $statement->fetch();
        if ($user) {
            if ($user['oa_user_id'] === null) {
                $link->execute(['oa_user_id' => $oaId, 'id' => $user['id']]);
                $user['oa_user_id'] = $oaId;
            }
            return $user;
        }
        $id = self::insert($pdo, $schoolId, $teacherId, self::freeUsername($oaUser), bin2hex(random_bytes(24)), UserSync::fullName($oaUser) ?: 'ผู้ใช้ RVC-ONE ' . $oaId, 'teacher');
        $pdo->prepare('UPDATE users SET oa_user_id = :oa_user_id WHERE id = :id')->execute(['oa_user_id' => $oaId, 'id' => $id]);
        $statement = $pdo->prepare('SELECT * FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    private static function freeUsername(array $oaUser): string
    {
        $exists = Database::pdo()->prepare('SELECT 1 FROM users WHERE LOWER(username) = LOWER(:username)');
        foreach ([$oaUser['username'] ?? '', $oaUser['email'] ?? '', 'rvc-' . (int) $oaUser['id']] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate === '' || !valid_username($candidate)) {
                continue;
            }
            $exists->execute(['username' => $candidate]);
            if (!$exists->fetchColumn()) {
                return $candidate;
            }
        }
        return 'rvc-' . (int) $oaUser['id'] . '-' . bin2hex(random_bytes(3));
    }

    private static function start(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        if ($user['role'] === 'superadmin') {
            $schoolId = (int) Database::pdo()->query('SELECT id FROM schools ORDER BY id LIMIT 1')->fetchColumn();
            $_SESSION['school_id'] = $schoolId > 0 ? $schoolId : 0;
        } else {
            $_SESSION['school_id'] = (int) $user['school_id'];
        }
        unset($_SESSION['pick'], $_SESSION['selected_entry'], $_SESSION['chat'], $_SESSION['pending_action']);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
        }
        session_destroy();
    }

    public static function id(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public static function user(): ?array
    {
        $id = self::id();
        if ($id <= 0) {
            return null;
        }
        static $cached = null;
        static $cachedId = 0;
        if ($cachedId === $id && is_array($cached)) {
            return $cached;
        }
        $statement = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();
        if (!$user || (int) ($user['is_active'] ?? 1) !== 1) {
            return null;
        }
        $cached = $user;
        $cachedId = $id;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireUser(): array
    {
        $user = self::user();
        if ($user === null) {
            redirect('/login');
        }
        return $user;
    }

    public static function requireRole(array $roles): array
    {
        $user = self::requireUser();
        if (!in_array($user['role'], $roles, true)) {
            http_response_code(403);
            render('forbidden', ['currentPage' => ''], 'app');
            exit;
        }
        return $user;
    }
}
