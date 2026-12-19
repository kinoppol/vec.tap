<?php
declare(strict_types=1);

/**
 * จัดการบัญชีผู้ใช้: ใครแก้ใครได้ และมอบบทบาทอะไรได้
 * - ผู้ดูแลระบบสูงสุด: ทุกบัญชี ทุกบทบาท
 * - ผู้ดูแลระบบสถานศึกษา: บัญชีในสถานศึกษาตนเอง (ยกเว้นผู้ดูแลระบบสูงสุด) มอบได้ถึงผู้ดูแลระบบสถานศึกษา
 */
final class UserAdmin
{
    public const MANAGERS = ['superadmin', 'school_admin'];

    public static function assignableRoles(array $actor): array
    {
        return $actor['role'] === 'superadmin'
            ? ['superadmin', 'school_admin', 'scheduler', 'teacher']
            : ['school_admin', 'scheduler', 'teacher'];
    }

    public static function canManage(array $actor, array $target): bool
    {
        if ($actor['role'] === 'superadmin') {
            return true;
        }
        return $actor['role'] === 'school_admin'
            && $target['role'] !== 'superadmin'
            && (int) $target['school_id'] === (int) $actor['school_id'];
    }

    /** รายชื่อผู้ใช้ที่ผู้ดูแลคนนี้เห็น กรองด้วยสถานศึกษา บทบาท และคำค้น */
    public static function users(array $actor, int $schoolId, string $role, string $query): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($actor['role'] !== 'superadmin') {
            $where[] = 'u.school_id = :own_school AND u.role <> \'superadmin\'';
            $params['own_school'] = (int) $actor['school_id'];
        } elseif ($schoolId > 0) {
            $where[] = '(u.school_id = :school_id OR u.role = \'superadmin\')';
            $params['school_id'] = $schoolId;
        }
        if (in_array($role, ['superadmin', 'school_admin', 'scheduler', 'teacher'], true)) {
            $where[] = 'u.role = :role';
            $params['role'] = $role;
        }
        if ($query !== '') {
            $where[] = '(u.display_name LIKE :q1 OR u.username LIKE :q2 OR t.name LIKE :q3)';
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        $statement = Database::pdo()->prepare(
            'SELECT u.id, u.school_id, u.teacher_id, u.username, u.display_name, u.role, u.oa_user_id, u.is_active, u.created_at,
                    s.name AS school_name, t.name AS teacher_name, t.oa_position
             FROM users u
             LEFT JOIN schools s ON s.id = u.school_id
             LEFT JOIN teachers t ON t.id = u.teacher_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY FIELD(u.role, \'superadmin\', \'school_admin\', \'scheduler\', \'teacher\'), u.display_name'
        );
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public static function find(int $userId): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id');
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();
        return $row ?: null;
    }

    /** ครูและบุคลากรของสถานศึกษาที่ยังไม่มีบัญชี ใช้เพิ่มบัญชีล่วงหน้า (เช่น มอบสิทธิ์ผู้ดูแลก่อนเข้าครั้งแรก) */
    public static function peopleWithoutAccount(int $schoolId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT t.id, t.name, t.dept, t.oa_user_id, t.oa_position
             FROM teachers t
             WHERE t.school_id = :school_id
               AND NOT EXISTS (SELECT 1 FROM users u WHERE u.teacher_id = t.id)
               AND (t.oa_user_id IS NULL OR NOT EXISTS (SELECT 1 FROM users u2 WHERE u2.oa_user_id = t.oa_user_id))
             ORDER BY t.oa_user_id IS NULL, t.name'
        );
        $statement->execute(['school_id' => $schoolId]);
        return $statement->fetchAll();
    }

    public static function update(array $actor, int $userId, string $role, ?int $oaUserId, bool $active, string $password): void
    {
        $target = self::find($userId);
        if ($target === null || !self::canManage($actor, $target)) {
            throw new RuntimeException('ไม่พบผู้ใช้ หรือไม่มีสิทธิ์จัดการบัญชีนี้');
        }
        if (!in_array($role, self::assignableRoles($actor), true)) {
            throw new RuntimeException('มอบบทบาทนี้ไม่ได้');
        }
        $self = (int) $target['id'] === (int) $actor['id'];
        if ($self && ($role !== $target['role'] || !$active)) {
            throw new RuntimeException('เปลี่ยนบทบาทหรือปิดบัญชีของตัวเองไม่ได้ ให้ผู้ดูแลคนอื่นทำแทน');
        }
        if ($target['role'] === 'superadmin' && ($role !== 'superadmin' || !$active) && self::activeSuperadmins() <= 1) {
            throw new RuntimeException('ต้องมีผู้ดูแลระบบสูงสุดที่เปิดใช้งานอย่างน้อยหนึ่งคน');
        }
        $fields = ['role' => $role, 'oa_user_id' => $oaUserId, 'is_active' => $active ? 1 : 0, 'id' => $userId];
        $sql = 'UPDATE users SET role = :role, oa_user_id = :oa_user_id, is_active = :is_active';
        if ($password !== '') {
            self::assertPassword($password);
            $sql .= ', password_hash = :password_hash';
            $fields['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        try {
            Database::pdo()->prepare($sql . ' WHERE id = :id')->execute($fields);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new RuntimeException('รหัสผู้ใช้ RVC-ONE นี้ผูกกับบัญชีอื่นอยู่แล้ว');
            }
            throw $exception;
        }
    }

    /** เพิ่มบัญชีให้ครูหรือบุคลากรที่ยังไม่เคยเข้าระบบ เมื่อเขาเข้าผ่าน RVC-ONE จะได้บัญชีนี้พร้อมบทบาทที่มอบไว้ */
    public static function createFromPerson(array $actor, int $schoolId, int $teacherId, string $role, string $password): int
    {
        if ($actor['role'] !== 'superadmin' && $schoolId !== (int) $actor['school_id']) {
            throw new RuntimeException('เพิ่มผู้ใช้ได้เฉพาะสถานศึกษาของตนเอง');
        }
        if (!in_array($role, self::assignableRoles($actor), true)) {
            throw new RuntimeException('มอบบทบาทนี้ไม่ได้');
        }
        $person = null;
        foreach (self::peopleWithoutAccount($schoolId) as $row) {
            if ((int) $row['id'] === $teacherId) {
                $person = $row;
                break;
            }
        }
        if ($person === null) {
            throw new RuntimeException('ไม่พบบุคคลนี้ หรือมีบัญชีอยู่แล้ว');
        }
        if ($password !== '') {
            self::assertPassword($password);
        }
        $pdo = Database::pdo();
        $oaId = $person['oa_user_id'] !== null ? (int) $person['oa_user_id'] : null;
        $username = $oaId !== null ? 'rvc-' . $oaId : 'staff-' . $teacherId;
        $exists = $pdo->prepare('SELECT 1 FROM users WHERE username = :username');
        $exists->execute(['username' => $username]);
        if ($exists->fetchColumn()) {
            $username .= '-' . bin2hex(random_bytes(3));
        }
        $id = Auth::insert(
            $pdo,
            $role === 'superadmin' ? null : $schoolId,
            $teacherId,
            $username,
            $password !== '' ? $password : bin2hex(random_bytes(24)),
            (string) $person['name'],
            $role
        );
        if ($oaId !== null) {
            $pdo->prepare('UPDATE users SET oa_user_id = :oa_user_id WHERE id = :id')->execute(['oa_user_id' => $oaId, 'id' => $id]);
        }
        return $id;
    }

    private static function activeSuperadmins(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND is_active = 1")->fetchColumn();
    }

    private static function assertPassword(string $password): void
    {
        if (strlen($password) < 8) {
            throw new RuntimeException('รหัสผ่านต้องยาวอย่างน้อย 8 ตัว');
        }
    }
}
