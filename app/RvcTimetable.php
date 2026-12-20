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

    /** คาบสอนทั้งหมดของภาคเรียนนี้ตาม RVC-ONE ใช้รวมกับตารางในระบบบนหน้าพิมพ์ */
    public static function forTerm(int $schoolId, string $termKey): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT o.*, t.name AS teacher_name FROM oa_teaching o
             LEFT JOIN teachers t ON t.id = o.teacher_id AND t.school_id = o.school_id
             WHERE o.school_id = :school_id AND o.term_key = :term_key
             ORDER BY o.day IS NULL, o.day, o.period_from, o.time_from, o.subject_code'
        );
        $statement->execute(['school_id' => $schoolId, 'term_key' => $termKey]);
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

    /** คีย์ภาคเรียนแบบ "2/2569" ของแถว terms (rms_key หรือแกะจากชื่อ "ภาคเรียนที่ 2/2569") */
    public static function termKeyFor(array $term): ?string
    {
        $key = trim((string) ($term['rms_key'] ?? ''));
        if ($key === '' && preg_match('#(\d)\s*/\s*(\d{4})#u', (string) ($term['label'] ?? ''), $match) === 1) {
            $key = $match[1] . '/' . $match[2];
        }
        return $key !== '' ? $key : null;
    }

    /** จำนวนรายการตารางสอนจาก RVC-ONE ของภาคเรียนนี้ (ทั้งหมด หรือเฉพาะกลุ่มเรียนรหัสนี้) */
    public static function countFor(int $schoolId, string $termKey, ?string $groupCode = null): int
    {
        $sql = 'SELECT COUNT(*) FROM oa_teaching WHERE school_id = :school_id AND term_key = :term_key';
        $params = ['school_id' => $schoolId, 'term_key' => $termKey];
        if ($groupCode !== null) {
            $sql .= ' AND group_code = :group_code';
            $params['group_code'] = $groupCode;
        }
        $statement = Database::pdo()->prepare($sql);
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    /**
     * ลงตารางสอนจาก RVC-ONE บนกระดานจัดตารางของภาคเรียนนี้ เป็นคาบล็อก (ลงด้วยมือ) ที่ source = rvc
     * - ลงซ้ำได้: ลบคาบ source = rvc เดิมของกลุ่มที่มีข้อมูลก่อนทุกครั้ง
     * - $replace = true: ลบทุกคาบของกลุ่มที่มีข้อมูลใน RVC-ONE ก่อนลง
     *   $replace = false: เก็บคาบที่จัดในระบบไว้ คาบ RVC-ONE ที่ชนจะข้าม
     * - จับคู่กลุ่มด้วย rms_group_code, วิชาด้วยรหัสในแผนการเรียนของกลุ่ม (ไม่มีจะเพิ่มให้), ครูด้วย oa_user_id, ห้องด้วยรหัสห้อง
     * @return array{placed: int, merged: int, groups: int, conflicts: int, unscheduled: int, missing_groups: list<string>, skipped: int}
     */
    public static function placeOnBoard(int $schoolId, array $term, bool $replace, ?int $onlyGroupId = null): array
    {
        $termId = (int) ($term['id'] ?? 0);
        $termKey = self::termKeyFor($term);
        if ($termId <= 0 || $termKey === null) {
            throw new RuntimeException('ภาคเรียนนี้ไม่มีรหัสภาคเรียน (เช่น 2/2569) จึงจับคู่กับตารางจาก RVC-ONE ไม่ได้');
        }
        $pdo = Database::pdo();
        $sql = 'SELECT * FROM oa_teaching WHERE school_id = :school_id AND term_key = :term_key';
        $params = ['school_id' => $schoolId, 'term_key' => $termKey];
        $groupFilter = null;
        if ($onlyGroupId !== null) {
            $find = $pdo->prepare('SELECT rms_group_code FROM student_groups WHERE id = :id AND school_id = :school_id');
            $find->execute(['id' => $onlyGroupId, 'school_id' => $schoolId]);
            $groupFilter = trim((string) $find->fetchColumn());
            if ($groupFilter === '') {
                throw new RuntimeException('กลุ่มเรียนนี้ไม่มีรหัสกลุ่ม RMS จึงจับคู่กับตารางจาก RVC-ONE ไม่ได้');
            }
            $sql .= ' AND group_code = :group_code';
            $params['group_code'] = $groupFilter;
        }
        $statement = $pdo->prepare($sql . ' ORDER BY group_code, day, period_from, id');
        $statement->execute($params);
        $rows = $statement->fetchAll();
        $result = ['placed' => 0, 'merged' => 0, 'groups' => 0, 'conflicts' => 0, 'unscheduled' => 0, 'missing_groups' => [], 'skipped' => 0];
        if ($rows === []) {
            throw new RuntimeException($onlyGroupId !== null
                ? 'ยังไม่มีตารางของกลุ่มเรียนนี้จาก RVC-ONE ในภาคเรียน ' . $termKey
                : 'ยังไม่มีตารางสอนจาก RVC-ONE ในภาคเรียน ' . $termKey . ' ซิงค์ผู้ใช้ RVC-ONE ก่อน');
        }
        $lastPeriod = ScheduleEngine::LAST_PERIOD;

        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $groupStatement = $pdo->prepare(
                'SELECT id, plan_id FROM student_groups WHERE school_id = :school_id AND term_id = :term_id AND rms_group_code = :code LIMIT 1'
            );
            $groups = [];
            foreach ($rows as $row) {
                $code = (string) ($row['group_code'] ?? '');
                if ($code === '' || isset($groups[$code])) {
                    continue;
                }
                $groupStatement->execute(['school_id' => $schoolId, 'term_id' => $termId, 'code' => $code]);
                $groups[$code] = $groupStatement->fetch() ?: null;
            }
            $rvcPlan = null;
            foreach ($groups as $code => $group) {
                if ($group === null) {
                    $result['missing_groups'][] = $code;
                    continue;
                }
                $result['groups']++;
                $pdo->prepare(
                    'DELETE FROM timetable_entries WHERE school_id = :school_id AND group_id = :group_id' . ($replace ? '' : ' AND source = \'rvc\'')
                )->execute(['school_id' => $schoolId, 'group_id' => (int) $group['id']]);
                if ($replace) {
                    $pdo->prepare('DELETE FROM schedule_states WHERE group_id = :group_id')->execute(['group_id' => (int) $group['id']]);
                }
                if (empty($group['plan_id'])) {
                    $rvcPlan ??= self::ensurePlan($schoolId, $termId, 'แผนจาก RVC-ONE ' . $termKey);
                    $pdo->prepare('UPDATE student_groups SET plan_id = :plan_id WHERE id = :id AND school_id = :school_id')
                        ->execute(['plan_id' => $rvcPlan, 'id' => (int) $group['id'], 'school_id' => $schoolId]);
                    $groups[$code]['plan_id'] = $rvcPlan;
                }
            }
            if ($rvcPlan !== null) {
                // แผนที่สร้างจากตาราง: ชั่วโมงของวิชานับใหม่จากคาบที่ลงในรอบนี้
                $pdo->prepare('UPDATE subjects SET theory = 0, practice = 0 WHERE school_id = :school_id AND plan_id = :plan_id')
                    ->execute(['school_id' => $schoolId, 'plan_id' => $rvcPlan]);
            }
            $seen = [];
            foreach ($rows as $row) {
                $group = $groups[(string) ($row['group_code'] ?? '')] ?? null;
                if ($group === null) {
                    $result['skipped']++;
                    continue;
                }
                $day = (int) ($row['day'] ?? 0);
                $from = (int) ($row['period_from'] ?? 0);
                $to = max($from, (int) ($row['period_to'] ?? $from));
                if ($day < 1 || $day > count(ScheduleEngine::DAYS) || $from < 1 || $to > $lastPeriod) {
                    $result['unscheduled']++;
                    continue;
                }
                $code = trim((string) ($row['subject_code'] ?? ''));
                $name = trim((string) ($row['subject_name'] ?? ''));
                if ($code === '') {
                    $result['skipped']++;
                    continue;
                }
                // ครูสอนร่วม: คาบเดียวกันมาจากครูหลายคน ลงครั้งเดียว
                $slot = $group['id'] . '|' . $code . '|' . $day . '|' . $from . '|' . $to;
                if (isset($seen[$slot])) {
                    continue;
                }
                $seen[$slot] = true;
                $planId = (int) $group['plan_id'];
                $subjectId = self::ensureSubject($schoolId, $planId, $code, $name !== '' ? $name : $code, $to - $from + 1, $planId === $rvcPlan,
                    $row['teacher_id'] !== null ? (int) $row['teacher_id'] : null, self::ensureRoom($schoolId, (string) ($row['room'] ?? ''), (string) ($row['building'] ?? '')));
                $outcome = self::placeEntry($schoolId, (int) $group['id'], $subjectId, $day - 1, $from, $to);
                $result[$outcome]++;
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
        return $result;
    }

    /** ข้อความสรุปผลการลงกระดาน */
    public static function placeSummary(array $result): string
    {
        $text = sprintf('ลงตารางจาก RVC-ONE แล้ว %d กลุ่ม %d คาบ', $result['groups'], $result['placed'] + $result['merged']);
        if ($result['conflicts'] > 0) {
            $text .= ' · ข้าม ' . $result['conflicts'] . ' คาบที่ชนกับคาบที่จัดไว้ในระบบ';
        }
        if ($result['unscheduled'] > 0) {
            $text .= ' · ' . $result['unscheduled'] . ' รายการยังไม่ลงเวลาใน RMS';
        }
        if ($result['missing_groups'] !== []) {
            $text .= ' · ไม่พบกลุ่มเรียนในภาคเรียนนี้ ' . count($result['missing_groups']) . ' กลุ่ม (' . implode(', ', array_slice($result['missing_groups'], 0, 8))
                . (count($result['missing_groups']) > 8 ? ' …' : '') . ') นำเข้ากลุ่มได้ที่ข้อมูลพื้นฐาน';
        }
        return $text;
    }

    /** @return 'placed'|'merged'|'conflicts' */
    private static function placeEntry(int $schoolId, int $groupId, int $subjectId, int $dayIndex, int $from, int $to): string
    {
        $pdo = Database::pdo();
        $clash = $pdo->prepare(
            'SELECT id, subject_id, source, start_period, length_periods FROM timetable_entries
             WHERE school_id = :school_id AND group_id = :group_id AND day_index = :day_index
               AND start_period <= :touch_end AND start_period + length_periods >= :touch_start
             ORDER BY start_period, id'
        );
        $clash->execute(['school_id' => $schoolId, 'group_id' => $groupId, 'day_index' => $dayIndex, 'touch_end' => $to + 1, 'touch_start' => $from]);
        $merge = [];
        foreach ($clash->fetchAll() as $other) {
            $otherFrom = (int) $other['start_period'];
            $otherTo = $otherFrom + (int) $other['length_periods'] - 1;
            $overlaps = $otherFrom <= $to && $otherTo >= $from;
            if ((int) $other['subject_id'] === $subjectId && $other['source'] === 'rvc') {
                $merge[] = $other; // คาบวิชาเดียวกันที่ติดกันหรือซ้อนกัน รวมเป็นคาบเดียว
            } elseif ($overlaps) {
                return 'conflicts';
            }
        }
        if ($merge !== []) {
            $keep = (int) $merge[0]['id'];
            foreach ($merge as $other) {
                $from = min($from, (int) $other['start_period']);
                $to = max($to, (int) $other['start_period'] + (int) $other['length_periods'] - 1);
                if ((int) $other['id'] !== $keep) {
                    $pdo->prepare('DELETE FROM timetable_entries WHERE id = :id AND school_id = :school_id')->execute(['id' => (int) $other['id'], 'school_id' => $schoolId]);
                }
            }
            $pdo->prepare('UPDATE timetable_entries SET start_period = :start, length_periods = :length WHERE id = :id AND school_id = :school_id')
                ->execute(['start' => $from, 'length' => $to - $from + 1, 'id' => $keep, 'school_id' => $schoolId]);
            return 'merged';
        }
        $pdo->prepare(
            'INSERT INTO timetable_entries (school_id, group_id, subject_id, day_index, start_period, length_periods, is_manual, source)
             VALUES (:school_id, :group_id, :subject_id, :day_index, :start_period, :length_periods, 1, \'rvc\')'
        )->execute(['school_id' => $schoolId, 'group_id' => $groupId, 'subject_id' => $subjectId, 'day_index' => $dayIndex, 'start_period' => $from, 'length_periods' => $to - $from + 1]);
        return 'placed';
    }

    private static function ensureSubject(int $schoolId, int $planId, string $code, string $name, int $hours, bool $countHours, ?int $teacherId, ?int $roomId): int
    {
        $pdo = Database::pdo();
        $code = mb_substr($code, 0, 32);
        $find = $pdo->prepare('SELECT id FROM subjects WHERE school_id = :school_id AND plan_id = :plan_id AND code = :code LIMIT 1');
        $find->execute(['school_id' => $schoolId, 'plan_id' => $planId, 'code' => $code]);
        $id = (int) $find->fetchColumn();
        if ($id > 0) {
            $pdo->prepare(
                'UPDATE subjects SET teacher_id = COALESCE(teacher_id, :teacher_id), room_id = COALESCE(room_id, :room_id)'
                . ($countHours ? ', theory = theory + :hours' : '') . ' WHERE id = :id AND school_id = :school_id'
            )->execute(['teacher_id' => $teacherId, 'room_id' => $roomId, 'id' => $id, 'school_id' => $schoolId] + ($countHours ? ['hours' => $hours] : []));
            return $id;
        }
        $pdo->prepare(
            'INSERT INTO subjects (school_id, plan_id, code, name, theory, practice, extra, sort_order, teacher_id, room_id)
             VALUES (:school_id, :plan_id, :code, :name, :theory, 0, 0, 0, :teacher_id, :room_id)'
        )->execute(['school_id' => $schoolId, 'plan_id' => $planId, 'code' => $code, 'name' => mb_substr($name, 0, 255), 'theory' => $hours, 'teacher_id' => $teacherId, 'room_id' => $roomId]);
        return (int) $pdo->lastInsertId();
    }

    private static function ensurePlan(int $schoolId, int $termId, string $name): int
    {
        $pdo = Database::pdo();
        $find = $pdo->prepare('SELECT id FROM study_plans WHERE school_id = :school_id AND term_id = :term_id AND name = :name LIMIT 1');
        $find->execute(['school_id' => $schoolId, 'term_id' => $termId, 'name' => $name]);
        $id = (int) $find->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        $pdo->prepare('INSERT INTO study_plans (school_id, term_id, name, credits) VALUES (:school_id, :term_id, :name, 0)')
            ->execute(['school_id' => $schoolId, 'term_id' => $termId, 'name' => $name]);
        return (int) $pdo->lastInsertId();
    }

    private static function ensureRoom(int $schoolId, string $room, string $building): ?int
    {
        $code = mb_substr(trim($room), 0, 32);
        if ($code === '') {
            return null;
        }
        $pdo = Database::pdo();
        $find = $pdo->prepare('SELECT id FROM rooms WHERE school_id = :school_id AND code = :code LIMIT 1');
        $find->execute(['school_id' => $schoolId, 'code' => $code]);
        $id = (int) $find->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        $buildingId = null;
        $building = trim($building);
        if ($building !== '') {
            $findBuilding = $pdo->prepare('SELECT id FROM buildings WHERE school_id = :school_id AND name = :name LIMIT 1');
            $findBuilding->execute(['school_id' => $schoolId, 'name' => $building]);
            $buildingId = (int) $findBuilding->fetchColumn() ?: null;
            if ($buildingId === null) {
                $pdo->prepare('INSERT INTO buildings (school_id, name, short_name) VALUES (:school_id, :name, :short_name)')
                    ->execute(['school_id' => $schoolId, 'name' => mb_substr($building, 0, 255), 'short_name' => mb_substr($building, 0, 64)]);
                $buildingId = (int) $pdo->lastInsertId();
            }
        }
        $pdo->prepare('INSERT INTO rooms (school_id, building_id, code, room_type, capacity) VALUES (:school_id, :building_id, :code, \'\', 0)')
            ->execute(['school_id' => $schoolId, 'building_id' => $buildingId, 'code' => $code]);
        return (int) $pdo->lastInsertId();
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
