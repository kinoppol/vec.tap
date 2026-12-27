<?php
declare(strict_types=1);

/**
 * ซิงค์รายชื่อครู บุคลากร และนักเรียนจาก RVC-ONE User-sync API
 * upsert ด้วย id ของ RVC-ONE (oa_user_id) และขยับ since เฉพาะเมื่อดึงครบทุกหน้าแล้ว
 */
final class UserSync
{
    private const PAGE_LIMIT = 500;
    private const FIRST_PAGE_TIMEOUT = 300;
    private const PAGE_TIMEOUT = 120;
    private const MAX_ATTEMPTS = 3;
    private const MAX_PAGES = 2000;
    /** เพิ่มเมื่อเริ่มเก็บช่องใหม่: รอบถัดไปจะดึงทั้งหมดใหม่ครั้งเดียวเพื่อเติมข้อมูลเก่า */
    // 2 = ข้อมูลบุคคลครบทุกช่อง, 3 = users.php เริ่มส่ง timetable, 4 = กลุ่มเรียนของนักเรียน
    public const DATA_VERSION = 4;

    /** @var array<string, list<int>> ชื่อที่ตัดคำนำหน้าแล้ว => id ครูที่ยังไม่เชื่อม RVC-ONE */
    private static array $nameIndex = [];

    /** @var array<string, string> ภาคเรียนที่ตารางสอนเปลี่ยนในรอบนี้ */
    private static array $boardTerms = [];

    public static function logPath(): string
    {
        return app_root() . '/storage/logs/user-sync.log';
    }

    /**
     * รันหนึ่งรอบ $full = true ดึงทั้งหมดโดยไม่ใช้ since
     * $fetch ใช้แทนการเรียก API จริงในการทดสอบ: fn(array $params, int $timeout): array แบบเดียวกับ RvcOne::users()
     */
    public static function run(bool $full, string $trigger, ?callable $fetch = null): array
    {
        $schoolId = RvcOne::schoolId();
        $counts = self::emptyCounts();
        $result = ['ok' => false, 'full' => $full, 'trigger' => $trigger, 'since' => null, 'server_time' => null, 'counts' => $counts, 'message' => ''];
        if (!SchoolContext::exists($schoolId)) {
            $result['message'] = 'ยังไม่ได้เลือกสถานศึกษาปลายทาง (ไม่พบ school_id ' . $schoolId . ') เลือกได้ที่หน้า ซิงค์ผู้ใช้ RVC-ONE';
            self::log($result);
            return $result;
        }
        if ($fetch === null && !RvcOne::configured()) {
            $result['message'] = 'ยังไม่ได้ตั้ง client_secret ของ RVC-ONE ใน config/config.php';
            self::log($result);
            return $result;
        }
        $lock = self::lock();
        if ($lock === null) {
            $result['message'] = 'มีการซิงค์อีกรอบกำลังทำงานอยู่';
            return $result;
        }
        $live = $fetch === null;
        $fetch ??= static fn (array $params, int $timeout): array => RvcOne::users($params, $timeout);
        $state = self::state($schoolId);
        $forced = $full;
        if ((int) ($state['data_version'] ?? 0) < self::DATA_VERSION) {
            $full = true;
            $result['full'] = true;
        }
        $since = $full ? null : ($state['since_time'] ?? null);
        $result['since'] = $since;
        self::markStarted($schoolId);
        try {
            $serverTime = self::pull($schoolId, $since, $fetch, $counts);
            // ตารางจาก RVC-ONE คือตารางสอนจริง ลงกระดานทุกรอบ รวมข้อมูลของภาคเรียนปัจจุบันที่โอนมาก่อนหน้านี้
            $board = RvcBoard::auto($schoolId, array_values(array_filter([...self::$boardTerms, RvcBoard::currentTermKey($schoolId)])));
            $leaves = $live ? RvcLeave::auto($schoolId, $forced) : '';
            $calendar = $live ? RvcCalendar::auto($schoolId) : '';
            $message = self::summary($counts) . ($board !== '' ? ' · ' . $board : '') . ($leaves !== '' ? ' · ' . $leaves : '') . ($calendar !== '' ? ' · ' . $calendar : '');
            self::saveState($schoolId, $serverTime, true, $message);
            Database::pdo()->prepare('UPDATE oa_sync_state SET data_version = :version WHERE school_id = :school_id')
                ->execute(['version' => RvcGroups::ready() ? self::DATA_VERSION : 3, 'school_id' => $schoolId]);
            $result['ok'] = true;
            $result['server_time'] = $serverTime;
            $result['message'] = $message;
        } catch (Throwable $exception) {
            $message = $exception instanceof RuntimeException ? $exception->getMessage() : 'ซิงค์ไม่สำเร็จ';
            if (!$exception instanceof RuntimeException) {
                app_log('UserSync ' . $exception::class . ' ' . $exception->getMessage());
            }
            // รอบล้มกลางทาง: ไม่ขยับ since
            self::saveState($schoolId, $state['since_time'] ?? null, false, $message);
            $result['message'] = $message;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $result['counts'] = $counts;
        self::log($result);
        return $result;
    }

    private static function pull(int $schoolId, ?string $since, callable $fetch, array &$counts): string
    {
        $restarted = false;
        $cursor = null;
        $serverTime = null;
        $pages = 0;
        self::$nameIndex = self::buildNameIndex($schoolId);
        self::$boardTerms = [];
        while (true) {
            $params = $cursor !== null
                ? ['cursor' => $cursor, 'limit' => self::PAGE_LIMIT]
                : ['since' => $since ?? '', 'limit' => self::PAGE_LIMIT];
            $body = self::page($fetch, $params, $cursor === null ? self::FIRST_PAGE_TIMEOUT : self::PAGE_TIMEOUT);
            if (($body['error'] ?? '') === 'bad_cursor' && !$restarted) {
                // cursor ใช้ไม่ได้แล้ว: เริ่มรอบใหม่จากหน้าแรก (upsert ซ้ำได้โดยไม่เสียหาย)
                $restarted = true;
                $cursor = null;
                $serverTime = null;
                continue;
            }
            if (($body['ok'] ?? false) !== true) {
                throw new RuntimeException(RvcOne::errorMessage((string) ($body['error'] ?? 'unknown')));
            }
            $pageTime = (string) ($body['server_time'] ?? '');
            if ($pageTime === '') {
                throw new RuntimeException('RVC-ONE ไม่ส่ง server_time มา');
            }
            $serverTime ??= $pageTime;
            self::store($schoolId, is_array($body['users'] ?? null) ? $body['users'] : [], $counts);
            $counts['pages']++;
            $pages++;
            if (empty($body['has_more'])) {
                return $serverTime;
            }
            $next = (string) ($body['next_cursor'] ?? '');
            if ($next === '' || $pages >= self::MAX_PAGES) {
                throw new RuntimeException('RVC-ONE แจ้งว่ายังมีหน้าถัดไปแต่ไม่ส่ง next_cursor มา');
            }
            $cursor = $next;
        }
    }

    /** เรียก API หนึ่งหน้า ลองซ้ำเฉพาะปัญหาเครือข่ายหรือฝั่งเซิร์ฟเวอร์ (5xx/429) */
    public static function page(callable $fetch, array $params, int $timeout): array
    {
        $last = '';
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $response = $fetch($params, $timeout);
            $status = (int) ($response['status'] ?? 0);
            $json = $response['json'] ?? null;
            if (($response['transport'] ?? '') === '' && is_array($json) && $status > 0 && $status < 500 && $status !== 429) {
                return $json;
            }
            $last = ($response['transport'] ?? '') !== '' ? (string) $response['transport'] : 'HTTP ' . $status;
            if ($attempt < self::MAX_ATTEMPTS) {
                sleep(3 * $attempt);
            }
        }
        throw new RuntimeException('เชื่อมต่อ RVC-ONE ไม่สำเร็จหลังลอง ' . self::MAX_ATTEMPTS . ' ครั้ง (' . $last . ')');
    }

    private static function store(int $schoolId, array $users, array &$counts): void
    {
        $pdo = Database::pdo();
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            self::storeRows($schoolId, $users, $counts);
        } catch (Throwable $exception) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        if ($own) {
            $pdo->commit();
        }
    }

    private static function storeRows(int $schoolId, array $users, array &$counts): void
    {
        foreach ($users as $user) {
            if (!is_array($user) || (int) ($user['id'] ?? 0) <= 0) {
                $counts['skipped']++;
                continue;
            }
            $type = (string) ($user['user_type'] ?? '');
            if ($type === 'student') {
                self::upsertStudent($schoolId, $user, $counts);
                RvcGroups::capture($schoolId, $user);
            } elseif ($type === 'staff') {
                self::upsertStaff($schoolId, $user, $counts);
                // ถ้า users.php ส่ง timetable มาด้วย (เมื่อแอปได้สิทธิ์ timetable) เก็บตารางสอนของทุกคนในรอบนี้เลย
                if (is_array($user['timetable'] ?? null) && RvcTimetable::capture($schoolId, $user, $changedTerm)) {
                    $counts['timetables'] = ($counts['timetables'] ?? 0) + 1;
                    if ($changedTerm !== null) {
                        self::$boardTerms[$changedTerm] = $changedTerm;
                    }
                }
            } else {
                $counts['skipped']++;
            }
        }
    }

    /** upsert ครู/บุคลากร คืน id ของครูในระบบนี้ */
    public static function upsertStaff(int $schoolId, array $user, ?array &$counts = null): int
    {
        $counts ??= self::emptyCounts();
        $pdo = Database::pdo();
        $oaId = (int) $user['id'];
        $name = self::fullName($user);
        $active = self::isActive($user);
        $nationalId = preg_replace('/\D/', '', (string) ($user['national_id'] ?? '')) ?? '';
        $department = trim((string) ($user['department'] ?? ''));
        $position = self::textOrNull($user['position'] ?? null);
        $updatedAt = self::dateTimeOrNull($user['updated_at'] ?? null);

        $teacher = self::findTeacher($schoolId, $oaId, $nationalId, $name);
        $teaches = $active && !str_contains($name, 'ผู้ดูแลระบบ') ? 1 : 0;
        if ($teacher === null) {
            $pdo->prepare(
                'INSERT INTO teachers (school_id, name, dept, degree, max_hours, rms_people_id, is_active, oa_user_id, oa_position, oa_updated_at)
                 VALUES (:school_id, :name, :dept, \'\', 18, :national_id, :is_active, :oa_user_id, :position, :updated_at)'
            )->execute([
                'school_id' => $schoolId,
                'name' => $name !== '' ? $name : 'ผู้ใช้ RVC-ONE ' . $oaId,
                'dept' => $department,
                'national_id' => self::freeNationalId($schoolId, $nationalId, 0),
                'is_active' => $teaches,
                'oa_user_id' => $oaId,
                'position' => $position,
                'updated_at' => $updatedAt,
            ]);
            $teacherId = (int) $pdo->lastInsertId();
            $counts['staff_added']++;
        } else {
            $teacherId = (int) $teacher['id'];
            $sameName = self::normalizeName((string) $teacher['name']) === self::normalizeName($name);
            $pdo->prepare(
                'UPDATE teachers SET
                    name = :name,
                    dept = IF(:dept_new = \'\', dept, :dept),
                    rms_people_id = COALESCE(NULLIF(rms_people_id, \'\'), :national_id),
                    is_active = :is_active,
                    oa_user_id = :oa_user_id,
                    oa_position = :position,
                    oa_updated_at = :updated_at
                 WHERE id = :id AND school_id = :school_id'
            )->execute([
                // เก็บชื่อเดิม (ที่อาจมีคำนำหน้า) ไว้ถ้าเป็นคนเดียวกัน เปลี่ยนเมื่อชื่อเปลี่ยนจริงเท่านั้น
                'name' => $sameName || $name === '' ? (string) $teacher['name'] : $name,
                'dept' => $department,
                'dept_new' => $department,
                'national_id' => self::freeNationalId($schoolId, $nationalId, $teacherId),
                'is_active' => $teaches,
                'oa_user_id' => $oaId,
                'position' => $position,
                'updated_at' => $updatedAt,
                'id' => $teacherId,
                'school_id' => $schoolId,
            ]);
            $counts['staff_updated']++;
        }
        self::forgetName((string) ($teacher['name'] ?? $name), $teacherId);
        self::saveProfile('teachers', $teacherId, $schoolId, $user, true);
        if (!$active) {
            $counts['suspended']++;
        }

        // เชื่อมบัญชีเข้าใช้ที่ผูกกับครูคนนี้อยู่แล้ว และปิด/เปิดบัญชีตามสถานะใน RVC-ONE
        $pdo->prepare(
            'UPDATE users SET oa_user_id = :oa_user_id
             WHERE teacher_id = :teacher_id AND oa_user_id IS NULL AND role <> \'superadmin\'
               AND NOT EXISTS (SELECT 1 FROM (SELECT oa_user_id FROM users WHERE oa_user_id = :oa_check) taken)
             LIMIT 1'
        )->execute(['oa_user_id' => $oaId, 'teacher_id' => $teacherId, 'oa_check' => $oaId]);
        $pdo->prepare('UPDATE users SET is_active = :active WHERE oa_user_id = :oa_user_id AND role <> \'superadmin\'')
            ->execute(['active' => $active ? 1 : 0, 'oa_user_id' => $oaId]);
        // ชื่อที่แสดงของบัญชีตามชื่อใน RVC-ONE (ใช้ชื่อครูที่เก็บไว้ ซึ่งอาจมีคำนำหน้า)
        $pdo->prepare(
            'UPDATE users u JOIN teachers t ON t.id = :teacher_id SET u.display_name = t.name
             WHERE u.oa_user_id = :oa_user_id AND t.name <> \'\''
        )->execute(['teacher_id' => $teacherId, 'oa_user_id' => $oaId]);
        return $teacherId;
    }

    private static function upsertStudent(int $schoolId, array $user, array &$counts): void
    {
        $pdo = Database::pdo();
        $oaId = (int) $user['id'];
        $code = self::textOrNull($user['student_code'] ?? null);
        $phones = is_array($user['phones'] ?? null) ? array_values(array_filter($user['phones'], 'is_scalar')) : [];
        $fields = [
            'firstname' => self::textOrNull($user['first_name'] ?? null),
            'surname' => self::textOrNull($user['last_name'] ?? null),
            'student_code' => $code,
            'idcard' => self::textOrNull(preg_replace('/\D/', '', (string) ($user['national_id'] ?? '')) ?? null),
            'email' => self::textOrNull($user['email'] ?? null),
            'tel' => self::textOrNull($phones[0] ?? null),
            'major_name' => self::textOrNull($user['department'] ?? null),
            'oa_status' => self::isActive($user) ? 'active' : 'suspended',
        ];
        $find = $pdo->prepare('SELECT id FROM students WHERE school_id = :school_id AND oa_user_id = :oa_user_id LIMIT 1');
        $find->execute(['school_id' => $schoolId, 'oa_user_id' => $oaId]);
        $id = (int) $find->fetchColumn();
        if ($id <= 0 && $code !== null) {
            $byCode = $pdo->prepare(
                'SELECT id FROM students WHERE school_id = :school_id AND oa_user_id IS NULL AND (student_code = :code OR student_id = :code_id) LIMIT 1'
            );
            $byCode->execute(['school_id' => $schoolId, 'code' => $code, 'code_id' => $code]);
            $id = (int) $byCode->fetchColumn();
        }
        if ($id > 0) {
            $pdo->prepare(
                'UPDATE students SET
                    firstname = COALESCE(:firstname, firstname), surname = COALESCE(:surname, surname),
                    student_code = COALESCE(:student_code, student_code), idcard = COALESCE(:idcard, idcard),
                    email = COALESCE(:email, email), tel = COALESCE(:tel, tel), major_name = COALESCE(:major_name, major_name),
                    oa_status = :oa_status, oa_user_id = :oa_user_id
                 WHERE id = :id AND school_id = :school_id'
            )->execute($fields + ['oa_user_id' => $oaId, 'id' => $id, 'school_id' => $schoolId]);
            $counts['students_updated']++;
        } else {
            $pdo->prepare(
                'INSERT INTO students (school_id, student_id, firstname, surname, student_code, idcard, email, tel, major_name, oa_status, oa_user_id)
                 VALUES (:school_id, :student_id, :firstname, :surname, :student_code, :idcard, :email, :tel, :major_name, :oa_status, :oa_user_id)'
            )->execute($fields + ['school_id' => $schoolId, 'student_id' => $code ?? ('rvc-' . $oaId), 'oa_user_id' => $oaId]);
            $id = (int) $pdo->lastInsertId();
            $counts['students_added']++;
        }
        self::saveProfile('students', $id, $schoolId, $user, false);
        if ($fields['oa_status'] === 'suspended') {
            $counts['suspended']++;
        }
    }

    private static function findTeacher(int $schoolId, int $oaId, string $nationalId, string $name): ?array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT * FROM teachers WHERE school_id = :school_id AND oa_user_id = :oa_user_id LIMIT 1');
        $statement->execute(['school_id' => $schoolId, 'oa_user_id' => $oaId]);
        $row = $statement->fetch();
        if ($row) {
            return $row;
        }
        if (preg_match('/^\d{13}$/', $nationalId) === 1) {
            $statement = $pdo->prepare('SELECT * FROM teachers WHERE school_id = :school_id AND oa_user_id IS NULL AND rms_people_id = :national_id LIMIT 1');
            $statement->execute(['school_id' => $schoolId, 'national_id' => $nationalId]);
            $row = $statement->fetch();
            if ($row) {
                return $row;
            }
        }
        if (self::$nameIndex === []) {
            self::$nameIndex = self::buildNameIndex($schoolId);
        }
        $ids = self::$nameIndex[self::normalizeName($name)] ?? [];
        if (count($ids) !== 1) {
            return null; // ไม่พบ หรือชื่อซ้ำกันหลายคน: ไม่เดา
        }
        $statement = $pdo->prepare('SELECT * FROM teachers WHERE id = :id AND school_id = :school_id AND oa_user_id IS NULL');
        $statement->execute(['id' => $ids[0], 'school_id' => $schoolId]);
        $row = $statement->fetch();
        return $row ?: null;
    }

    private static function buildNameIndex(int $schoolId): array
    {
        $statement = Database::pdo()->prepare('SELECT id, name FROM teachers WHERE school_id = :school_id AND oa_user_id IS NULL');
        $statement->execute(['school_id' => $schoolId]);
        $index = [];
        foreach ($statement->fetchAll() as $row) {
            $key = self::normalizeName((string) $row['name']);
            if ($key !== '') {
                $index[$key][] = (int) $row['id'];
            }
        }
        return $index;
    }

    private static function forgetName(string $name, int $teacherId): void
    {
        $key = self::normalizeName($name);
        if (isset(self::$nameIndex[$key])) {
            self::$nameIndex[$key] = array_values(array_diff(self::$nameIndex[$key], [$teacherId]));
        }
    }

    /** ตัดคำนำหน้าชื่อและช่องว่างซ้ำ ใช้จับคู่ชื่อครูเดิมกับผู้ใช้ RVC-ONE */
    public static function normalizeName(string $name): string
    {
        return mb_strtolower(str_replace(' ', '', self::stripNamePrefix($name)));
    }

    public static function stripNamePrefix(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $prefix = '/^(นางสาว|น\.ส\.|นาง|นาย|ว่าที่\s*ร้อยตรีหญิง|ว่าที่\s*ร้อยตรี|ว่าที่\s*ร\.ต\.(หญิง)?|ดร\.|ผ\.?ศ\.|ร\.?ศ\.|ศ\.|รองศาสตราจารย์(พิเศษ)?|ผู้ช่วยศาสตราจารย์|ศาสตราจารย์|mr\.?|mrs\.?|ms\.?|miss)\s*/iu';
        for ($i = 0; $i < 4; $i++) {
            $next = preg_replace($prefix, '', $name) ?? $name;
            if ($next === $name) {
                break;
            }
            $name = trim($next);
        }
        return $name;
    }

    private static function freeNationalId(int $schoolId, string $nationalId, int $teacherId): ?string
    {
        if (preg_match('/^\d{13}$/', $nationalId) !== 1) {
            return null;
        }
        $statement = Database::pdo()->prepare('SELECT id FROM teachers WHERE school_id = :school_id AND rms_people_id = :national_id AND id <> :id LIMIT 1');
        $statement->execute(['school_id' => $schoolId, 'national_id' => $nationalId, 'id' => $teacherId]);
        return $statement->fetchColumn() ? null : $nationalId;
    }

    public static function fullName(array $user): string
    {
        return trim(trim((string) ($user['first_name'] ?? '')) . ' ' . trim((string) ($user['last_name'] ?? '')));
    }

    public static function isActive(array $user): bool
    {
        return (string) ($user['status'] ?? 'active') !== 'suspended';
    }

    /**
     * จำนวนครูและนักเรียนที่เชื่อม RVC-ONE แล้วและมีข้อมูลแต่ละช่อง ใช้ดูว่า RVC-ONE เปิดสิทธิ์ช่องใดให้แอปนี้บ้าง
     * @return array{staff: int, students: int, fields: list<array{label: string, staff: ?int, students: ?int}>}
     */
    public static function coverage(int $schoolId): array
    {
        $pdo = Database::pdo();
        $count = static function (string $sql) use ($pdo, $schoolId): int {
            $statement = $pdo->prepare($sql);
            $statement->execute(['school_id' => $schoolId]);
            return (int) $statement->fetchColumn();
        };
        $staff = static fn (string $where): int => $count('SELECT COUNT(*) FROM teachers WHERE school_id = :school_id AND oa_user_id IS NOT NULL' . ($where !== '' ? ' AND ' . $where : ''));
        $student = static fn (string $where): int => $count('SELECT COUNT(*) FROM students WHERE school_id = :school_id AND oa_user_id IS NOT NULL' . ($where !== '' ? ' AND ' . $where : ''));
        return [
            'staff' => $staff(''),
            'students' => $student(''),
            'fields' => [
                ['label' => 'แผนก', 'staff' => $staff("COALESCE(oa_department, '') <> ''"), 'students' => $student("COALESCE(major_name, '') <> ''")],
                ['label' => 'ตำแหน่ง / วิทยฐานะ', 'staff' => $staff("COALESCE(oa_position, '') <> ''"), 'students' => null],
                ['label' => 'หน้าที่รับผิดชอบ', 'staff' => $staff('oa_duties IS NOT NULL'), 'students' => null],
                ['label' => 'เลขประจำตัวประชาชน', 'staff' => $staff("rms_people_id REGEXP '^[0-9]{13}$'"), 'students' => $student("COALESCE(idcard, '') <> ''")],
                ['label' => 'รหัสนักเรียน', 'staff' => null, 'students' => $student("COALESCE(student_code, '') <> ''")],
                ['label' => 'กลุ่มเรียน', 'staff' => null, 'students' => RvcGroups::ready() ? $student('oa_group_term IS NOT NULL') : 0],
                ['label' => 'อีเมล', 'staff' => $staff('oa_email IS NOT NULL'), 'students' => $student("COALESCE(email, '') <> ''")],
                ['label' => 'Google email', 'staff' => $staff('oa_google_email IS NOT NULL'), 'students' => $student('oa_google_email IS NOT NULL')],
                ['label' => 'ชื่อผู้ใช้ RVC-ONE', 'staff' => $staff('oa_username IS NOT NULL'), 'students' => $student('oa_username IS NOT NULL')],
                ['label' => 'เบอร์โทร', 'staff' => $staff('oa_phones IS NOT NULL'), 'students' => $student('oa_phones IS NOT NULL')],
                ['label' => 'วันเกิด', 'staff' => $staff('oa_birthdate IS NOT NULL'), 'students' => $student('oa_birthdate IS NOT NULL')],
            ],
        ];
    }

    public static function state(int $schoolId): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM oa_sync_state WHERE school_id = :school_id');
        $statement->execute(['school_id' => $schoolId]);
        $row = $statement->fetch();
        return $row ?: null;
    }

    private static function markStarted(int $schoolId): void
    {
        Database::pdo()->prepare(
            'INSERT INTO oa_sync_state (school_id, last_started_at) VALUES (:school_id, NOW())
             ON DUPLICATE KEY UPDATE last_started_at = NOW()'
        )->execute(['school_id' => $schoolId]);
    }

    private static function saveState(int $schoolId, ?string $since, bool $ok, string $message): void
    {
        Database::pdo()->prepare(
            'UPDATE oa_sync_state SET since_time = :since, last_finished_at = NOW(), last_ok = :ok, last_message = :message WHERE school_id = :school_id'
        )->execute(['since' => $since, 'ok' => $ok ? 1 : 0, 'message' => mb_substr($message, 0, 2000), 'school_id' => $schoolId]);
    }

    /** @return resource|null */
    private static function lock()
    {
        $dir = app_root() . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $handle = @fopen($dir . '/user-sync.lock', 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        return $handle;
    }

    private static function emptyCounts(): array
    {
        return ['pages' => 0, 'staff_added' => 0, 'staff_updated' => 0, 'students_added' => 0, 'students_updated' => 0, 'suspended' => 0, 'skipped' => 0];
    }

    public static function summary(array $counts): string
    {
        return sprintf(
            'ซิงค์แล้ว %d หน้า: ครูและบุคลากร เพิ่ม %d อัปเดต %d · นักเรียน เพิ่ม %d อัปเดต %d · ถูกระงับ %d · ข้าม %d',
            $counts['pages'], $counts['staff_added'], $counts['staff_updated'],
            $counts['students_added'], $counts['students_updated'], $counts['suspended'], $counts['skipped']
        ) . (!empty($counts['timetables']) ? ' · ตารางสอน ' . (int) $counts['timetables'] . ' คน' : '');
    }

    public static function history(int $limit = 20): array
    {
        $path = self::logPath();
        if (!is_file($path)) {
            return [];
        }
        $rows = [];
        foreach (array_reverse(array_slice(file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$limit)) as $line) {
            $row = json_decode($line, true);
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    private static function log(array $result): void
    {
        $dir = dirname(self::logPath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $row = ['at' => date('Y-m-d H:i:s')] + $result;
        @file_put_contents(self::logPath(), json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * เก็บช่องเสริมจาก RVC-ONE เฉพาะช่องที่ API ส่งมา (ช่องที่ผู้ดูแลยังไม่เปิดสิทธิ์ให้แอปจะไม่มีใน payload
     * จึงไม่ทับค่าเดิมด้วยค่าว่าง)
     */
    private static function saveProfile(string $table, int $id, int $schoolId, array $user, bool $staff): void
    {
        $columns = [];
        $map = ['email' => $staff ? 'oa_email' : 'email', 'google_email' => 'oa_google_email', 'username' => 'oa_username'];
        foreach ($map as $key => $column) {
            if (array_key_exists($key, $user)) {
                $columns[$column] = self::textOrNull(is_scalar($user[$key]) ? mb_substr((string) $user[$key], 0, 255) : null);
            }
        }
        if (array_key_exists('phones', $user)) {
            $phones = is_array($user['phones']) ? array_values(array_filter(array_map(
                static fn (mixed $phone): string => is_scalar($phone) ? (preg_replace('/[^\d+]/', '', (string) $phone) ?? '') : '',
                $user['phones']
            ))) : [];
            $columns['oa_phones'] = $phones === [] ? null : mb_substr(implode(', ', array_unique($phones)), 0, 255);
        }
        if (array_key_exists('birthdate', $user)) {
            $time = is_string($user['birthdate']) && $user['birthdate'] !== '' ? strtotime($user['birthdate']) : false;
            $columns['oa_birthdate'] = $time === false ? null : date('Y-m-d', $time);
        }
        if ($staff) {
            $columns['oa_department'] = self::textOrNull($user['department'] ?? null);
            if (array_key_exists('duties', $user)) {
                $duties = self::duties($user['duties']);
                $columns['oa_duties'] = $duties === [] ? null : json_encode($duties, JSON_UNESCAPED_UNICODE);
            }
        } else {
            $columns['oa_updated_at'] = self::dateTimeOrNull($user['updated_at'] ?? null);
        }
        if ($columns === [] || $id <= 0) {
            return;
        }
        $set = implode(', ', array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($columns)));
        Database::pdo()->prepare('UPDATE ' . $table . ' SET ' . $set . ' WHERE id = :id AND school_id = :school_id')
            ->execute($columns + ['id' => $id, 'school_id' => $schoolId]);
    }

    /** @return list<array{role: string, unit: ?string, division: ?string, unit_type: ?string}> */
    public static function duties(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        if (!is_array($value)) {
            return [];
        }
        $duties = [];
        foreach ($value as $duty) {
            if (!is_array($duty)) {
                continue;
            }
            $item = [
                'role' => (string) (self::textOrNull($duty['role'] ?? null) ?? ''),
                'unit' => self::textOrNull($duty['unit'] ?? null),
                'division' => self::textOrNull($duty['division'] ?? null),
                'unit_type' => self::textOrNull($duty['unit_type'] ?? null),
            ];
            if ($item['role'] !== '' || $item['unit'] !== null) {
                $duties[] = $item;
            }
        }
        return $duties;
    }

    /** ข้อความสั้นของหน้าที่ เช่น "หัวหน้างาน งานศูนย์ข้อมูลสารสนเทศ" */
    public static function dutyLabel(array $duty): string
    {
        return trim($duty['role'] . ' ' . ($duty['unit'] ?? ''));
    }

    private static function textOrNull(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    }

    private static function dateTimeOrNull(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $time = strtotime($value);
        return $time === false ? null : date('Y-m-d H:i:s', $time);
    }
}
