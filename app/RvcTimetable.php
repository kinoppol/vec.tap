<?php
declare(strict_types=1);

/**
 * ตารางสอนจาก RVC-ONE: verify_token ส่ง user.timetable ของภาคเรียนปัจจุบันมาเฉพาะคนที่กำลังเข้าสู่ระบบ
 * (เมื่อผู้ดูแลเปิดสิทธิ์ timetable ให้แอป) จึงเก็บไว้ทีละคนทุกครั้งที่ครูเข้าสู่ระบบ ข้อมูลทั้งวิทยาลัยจะครบเมื่อครูเข้าครบ
 */
final class RvcTimetable
{
    /** เก็บ teaching[] และ advising[] ของผู้ใช้คนนี้ แทนที่ข้อมูลภาคเรียนเดียวกันที่เคยเก็บไว้ */
    public static function capture(int $schoolId, array $oaUser): bool
    {
        $timetable = $oaUser['timetable'] ?? null;
        $oaId = (int) ($oaUser['id'] ?? 0);
        if (!is_array($timetable) || $oaId <= 0 || ($oaUser['user_type'] ?? 'staff') === 'student') {
            return false;
        }
        $termKey = self::termKey($timetable['semester'] ?? null, $timetable['academic_year'] ?? null);
        if ($termKey === null) {
            return false;
        }
        $pdo = Database::pdo();
        $teacher = $pdo->prepare('SELECT id FROM teachers WHERE school_id = :school_id AND oa_user_id = :oa_user_id LIMIT 1');
        $teacher->execute(['school_id' => $schoolId, 'oa_user_id' => $oaId]);
        $teacherId = (int) $teacher->fetchColumn() ?: null;
        $teaching = is_array($timetable['teaching'] ?? null) ? $timetable['teaching'] : [];
        $advising = is_array($timetable['advising'] ?? null) ? $timetable['advising'] : [];
        $now = date('Y-m-d H:i:s');

        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $key = ['school_id' => $schoolId, 'oa_user_id' => $oaId, 'term_key' => $termKey];
            $pdo->prepare('DELETE FROM oa_teaching WHERE school_id = :school_id AND oa_user_id = :oa_user_id AND term_key = :term_key')->execute($key);
            $pdo->prepare('DELETE FROM oa_advising WHERE school_id = :school_id AND oa_user_id = :oa_user_id AND term_key = :term_key')->execute($key);
            $insert = $pdo->prepare(
                'INSERT INTO oa_teaching (school_id, oa_user_id, teacher_id, term_key, subject_code, subject_name, credit, day, period_from, period_to,
                    time_from, time_to, room, building, group_code, group_name, fetched_at)
                 VALUES (:school_id, :oa_user_id, :teacher_id, :term_key, :subject_code, :subject_name, :credit, :day, :period_from, :period_to,
                    :time_from, :time_to, :room, :building, :group_code, :group_name, :fetched_at)'
            );
            foreach ($teaching as $class) {
                if (!is_array($class)) {
                    continue;
                }
                $insert->execute($key + [
                    'teacher_id' => $teacherId,
                    'subject_code' => self::text($class['subject_code'] ?? null, 32),
                    'subject_name' => self::text($class['subject_name'] ?? null, 255),
                    'credit' => self::text($class['credit'] ?? null, 16),
                    'day' => self::number($class['day'] ?? null, 1, 7),
                    'period_from' => self::number($class['period_from'] ?? null, 1, 20),
                    'period_to' => self::number($class['period_to'] ?? null, 1, 20),
                    'time_from' => self::time($class['time_from'] ?? null),
                    'time_to' => self::time($class['time_to'] ?? null),
                    'room' => self::text($class['room'] ?? null, 64),
                    'building' => self::text($class['building'] ?? null, 128),
                    'group_code' => self::text($class['group_code'] ?? null, 32),
                    'group_name' => self::text($class['group_name'] ?? null, 128),
                    'fetched_at' => $now,
                ]);
            }
            $advise = $pdo->prepare(
                'INSERT IGNORE INTO oa_advising (school_id, oa_user_id, term_key, group_code, group_name, grade, fetched_at)
                 VALUES (:school_id, :oa_user_id, :term_key, :group_code, :group_name, :grade, :fetched_at)'
            );
            foreach ($advising as $group) {
                $code = is_array($group) ? self::text($group['code'] ?? null, 32) : null;
                if ($code === null) {
                    continue;
                }
                $advise->execute($key + ['group_code' => $code, 'group_name' => self::text($group['name'] ?? null, 128), 'grade' => self::text($group['grade'] ?? null, 64), 'fetched_at' => $now]);
                if ($teacherId !== null) {
                    // ตั้งครูที่ปรึกษาของกลุ่มเรียนในภาคเรียนเดียวกัน
                    $pdo->prepare(
                        'UPDATE student_groups g JOIN terms t ON t.id = g.term_id AND t.school_id = g.school_id
                         SET g.advisor_id = :teacher_id
                         WHERE g.school_id = :school_id AND g.rms_group_code = :code AND t.rms_key = :term_key'
                    )->execute(['teacher_id' => $teacherId, 'school_id' => $schoolId, 'code' => $code, 'term_key' => $termKey]);
                }
            }
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        return true;
    }

    /** คาบสอนของครูตาม RVC-ONE ในภาคเรียนนี้ เรียงตามวันและคาบ */
    public static function forTeacher(int $schoolId, int $teacherId, string $termKey): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT * FROM oa_teaching WHERE school_id = :school_id AND teacher_id = :teacher_id AND term_key = :term_key
             ORDER BY day IS NULL, day, period_from, time_from, subject_code'
        );
        $statement->execute(['school_id' => $schoolId, 'teacher_id' => $teacherId, 'term_key' => $termKey]);
        return $statement->fetchAll();
    }

    /** @return array{teachers: int, classes: int, last: ?string, terms: list<string>} */
    public static function summary(int $schoolId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT COUNT(DISTINCT oa_user_id) AS teachers, COUNT(*) AS classes, MAX(fetched_at) AS last, GROUP_CONCAT(DISTINCT term_key ORDER BY term_key) AS terms
             FROM oa_teaching WHERE school_id = :school_id'
        );
        $statement->execute(['school_id' => $schoolId]);
        $row = $statement->fetch() ?: [];
        return [
            'teachers' => (int) ($row['teachers'] ?? 0),
            'classes' => (int) ($row['classes'] ?? 0),
            'last' => $row['last'] ?? null,
            'terms' => array_values(array_filter(explode(',', (string) ($row['terms'] ?? '')))),
        ];
    }

    /** "2/2569" แบบเดียวกับ terms.rms_key */
    public static function termKey(mixed $semester, mixed $year): ?string
    {
        $semester = is_scalar($semester) ? trim((string) $semester) : '';
        $year = is_scalar($year) ? (int) $year : 0;
        if ($semester === '' || $year <= 0) {
            return null;
        }
        if ($year < 2400) {
            $year += 543;
        }
        return mb_substr($semester, 0, 4) . '/' . $year;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private static function number(mixed $value, int $min, int $max): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }
        $number = (int) $value;
        return $number >= $min && $number <= $max ? $number : null;
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{1,2}):(\d{2})/', $value, $match) === 1
            ? sprintf('%02d:%s', (int) $match[1], $match[2])
            : null;
    }
}
