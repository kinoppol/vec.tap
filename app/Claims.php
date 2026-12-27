<?php
declare(strict_types=1);

/** ข้อมูลและสิทธิ์ของการเบิกค่าสอนเกินภาระงาน การคำนวณอยู่ใน Overload */
final class Claims
{
    public const ADMINS = ['superadmin', 'school_admin', 'scheduler'];
    public const MAX_WEEKS = 5;

    public static function ready(): bool
    {
        return self::rows("SHOW TABLES LIKE 'claim_exempt_lessons'", []) !== [];
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        $statement = Database::pdo()->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private static function rows(string $sql, array $params): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /* ---------- สิทธิ์ ---------- */

    public static function isAdmin(array $user): bool
    {
        return in_array($user['role'], self::ADMINS, true);
    }

    /** แผนกที่ผู้ใช้ทำเอกสารเบิกได้ @return list<string> */
    public static function depts(array $user, int $schoolId): array
    {
        if ($schoolId <= 0) {
            return [];
        }
        if (self::isAdmin($user)) {
            return self::allDepts($schoolId);
        }
        return self::run(
            'SELECT d.dept FROM claim_delegates d JOIN teachers t ON t.id = d.teacher_id AND t.school_id = d.school_id AND t.is_active = 1
             WHERE d.school_id = :school_id AND d.teacher_id = :teacher_id ORDER BY d.dept',
            ['school_id' => $schoolId, 'teacher_id' => (int) ($user['teacher_id'] ?? 0)]
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public static function allDepts(int $schoolId): array
    {
        $depts = array_values(array_unique(array_filter(array_column(self::allTeachers($schoolId), 'dept'))));
        sort($depts, SORT_STRING);
        return $depts;
    }

    public static function delegates(int $schoolId): array
    {
        return self::rows('SELECT d.dept, d.teacher_id, t.name FROM claim_delegates d JOIN teachers t ON t.id = d.teacher_id WHERE d.school_id = :school_id ORDER BY d.dept, t.name', ['school_id' => $schoolId]);
    }

    public static function setDelegate(int $schoolId, string $dept, int $teacherId, bool $on): void
    {
        $params = ['school_id' => $schoolId, 'dept' => $dept, 'teacher_id' => $teacherId];
        if (!$on) {
            self::run('DELETE FROM claim_delegates WHERE school_id = :school_id AND dept = :dept AND teacher_id = :teacher_id', $params);
            return;
        }
        if (!in_array($dept, self::allDepts($schoolId), true) || self::teacher($schoolId, $teacherId) === null) {
            throw new RuntimeException('เลือกแผนกและครูที่จะเป็นตัวแทน');
        }
        self::run('INSERT IGNORE INTO claim_delegates (school_id, dept, teacher_id) VALUES (:school_id, :dept, :teacher_id)', $params);
    }

    /* ---------- ตั้งค่า ---------- */

    public static function settings(int $schoolId, int $termId): array
    {
        $rows = self::rows('SELECT term_id, data FROM claim_settings WHERE school_id = :school_id ORDER BY term_id = :term_id DESC, updated_at DESC LIMIT 1', ['school_id' => $schoolId, 'term_id' => $termId]);
        $saved = $rows !== [] ? json_decode((string) $rows[0]['data'], true) : null;
        $settings = array_replace_recursive(Overload::DEFAULTS, is_array($saved) ? $saved : []);
        if ($rows !== [] && (int) $rows[0]['term_id'] !== $termId) {
            $settings['opens'] = Overload::DEFAULTS['opens'];
        }
        return $settings;
    }

    public static function saveSettings(int $schoolId, int $termId, array $settings): void
    {
        self::run(
            'INSERT INTO claim_settings (school_id, term_id, data) VALUES (:school_id, :term_id, :data) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()',
            ['school_id' => $schoolId, 'term_id' => $termId, 'data' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]
        );
    }

    /** @return array<string, string> */
    public static function holidays(int $schoolId): array
    {
        return self::run('SELECT holiday_date, MIN(name) FROM holidays WHERE school_id = :school_id GROUP BY holiday_date ORDER BY holiday_date', ['school_id' => $schoolId])->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** วันหยุดที่โอนจาก RVC-ONE @return array<string, true> */
    public static function rvcHolidays(int $schoolId): array
    {
        if (self::rows("SHOW COLUMNS FROM holidays LIKE 'source'", []) === []) {
            return [];
        }
        return array_fill_keys(self::run("SELECT holiday_date FROM holidays WHERE school_id = :school_id AND source = 'rvc'", ['school_id' => $schoolId])->fetchAll(PDO::FETCH_COLUMN), true);
    }

    public static function saveHoliday(int $schoolId, int $termId, string $date, string $name): void
    {
        if (isset(self::rvcHolidays($schoolId)[$date])) {
            throw new RuntimeException('วันหยุดนี้มาจาก RVC-ONE ต้องแก้ที่ RMS แล้วซิงค์ใหม่');
        }
        self::run('DELETE FROM holidays WHERE school_id = :school_id AND holiday_date = :date', ['school_id' => $schoolId, 'date' => $date]);
        if ($name !== '') {
            self::run('INSERT INTO holidays (school_id, term_id, holiday_date, name) VALUES (:school_id, :term_id, :date, :name)', ['school_id' => $schoolId, 'term_id' => $termId, 'date' => $date, 'name' => mb_substr($name, 0, 255)]);
        }
    }

    /* ---------- งวดเบิก ---------- */

    public static function periods(int $schoolId, int $termId, string $dept): array
    {
        return self::rows('SELECT * FROM claim_periods WHERE school_id = :school_id AND term_id = :term_id AND dept = :dept ORDER BY week_from', ['school_id' => $schoolId, 'term_id' => $termId, 'dept' => $dept]);
    }

    public static function period(int $schoolId, int $id): ?array
    {
        return self::rows('SELECT * FROM claim_periods WHERE school_id = :school_id AND id = :id', ['school_id' => $schoolId, 'id' => $id])[0] ?? null;
    }

    public static function savePeriod(int $schoolId, int $termId, string $dept, int $id, int $from, int $to, string $docDate): int
    {
        if ($from < 1 || $to < $from || $to > 30 || $to - $from + 1 > self::MAX_WEEKS) {
            throw new RuntimeException('หนึ่งงวดมีได้ 1–' . self::MAX_WEEKS . ' สัปดาห์');
        }
        foreach (self::periods($schoolId, $termId, $dept) as $other) {
            if ((int) $other['id'] !== $id && $from <= (int) $other['week_to'] && $to >= (int) $other['week_from']) {
                throw new RuntimeException("สัปดาห์ซ้อนกับงวดสัปดาห์ที่ {$other['week_from']}–{$other['week_to']} จะเบิกซ้ำไม่ได้");
            }
        }
        $params = ['school_id' => $schoolId, 'week_from' => $from, 'week_to' => $to, 'doc_date' => $docDate];
        if ($id > 0) {
            self::run('UPDATE claim_periods SET week_from = :week_from, week_to = :week_to, doc_date = :doc_date WHERE id = :id AND school_id = :school_id AND closed_at IS NULL', $params + ['id' => $id]);
            return $id;
        }
        self::run('INSERT INTO claim_periods (school_id, term_id, dept, week_from, week_to, doc_date) VALUES (:school_id, :term_id, :dept, :week_from, :week_to, :doc_date)', $params + ['term_id' => $termId, 'dept' => $dept]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function deletePeriod(int $schoolId, int $id): void
    {
        self::run('DELETE FROM claim_periods WHERE school_id = :school_id AND id = :id AND closed_at IS NULL', ['school_id' => $schoolId, 'id' => $id]);
    }

    public static function setClosed(int $schoolId, int $id, ?array $documents, int $userId): void
    {
        self::run(
            'UPDATE claim_periods SET snapshot = :snapshot, closed_at = IF(:closed = 1, NOW(), NULL), closed_by = :user_id WHERE school_id = :school_id AND id = :id',
            ['snapshot' => $documents !== null ? json_encode($documents, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, 'closed' => $documents !== null ? 1 : 0, 'user_id' => $documents !== null ? $userId : null, 'school_id' => $schoolId, 'id' => $id]
        );
    }

    /** งวดที่ปิดแล้วของแผนกครูคนนี้ในวันนั้น แก้ข้อมูลของวันนั้นไม่ได้จนกว่าจะเปิดงวด */
    public static function assertOpen(int $schoolId, array $term, array $teacher, string $date): void
    {
        foreach (self::periods($schoolId, (int) $term['id'], trim((string) $teacher['dept'])) as $period) {
            $start = Overload::monday((string) $term['start_date'], (int) $period['week_from']);
            $end = Overload::addDays(Overload::monday((string) $term['start_date'], (int) $period['week_to']), 6);
            if ($period['closed_at'] !== null && $date >= $start && $date <= $end) {
                throw new RuntimeException("งวดสัปดาห์ที่ {$period['week_from']}–{$period['week_to']} ของ{$teacher['dept']}ปิดแล้ว ต้องยกเลิกการปิดงวดก่อนจึงแก้ข้อมูลของวันที่ " . Overload::shortDate($date) . ' ได้');
            }
        }
    }

    /* ---------- ครู ตารางสอน การลา ---------- */

    /** ช่อง dept ของครูที่ได้จากคลาสนี้เป็นชื่อแผนกวิชาแผนกเดียว ไม่ใช่ข้อความรวมของ RVC-ONE */
    private static function withDept(array $teacher): array
    {
        return ['dept' => trim((string) ($teacher['claim_dept'] ?? '')) ?: PrintSheet::dept($teacher)] + $teacher;
    }

    public static function allTeachers(int $schoolId): array
    {
        return array_map([self::class, 'withDept'], self::rows('SELECT * FROM teachers WHERE school_id = :school_id AND is_active = 1 ORDER BY name', ['school_id' => $schoolId]));
    }

    public static function teacher(int $schoolId, int $id): ?array
    {
        $row = self::rows('SELECT * FROM teachers WHERE school_id = :school_id AND id = :id AND is_active = 1', ['school_id' => $schoolId, 'id' => $id])[0] ?? null;
        return $row !== null ? self::withDept($row) : null;
    }

    /** กำหนดแผนกของครูเอง ว่าง = กลับไปใช้แผนกจาก RVC-ONE */
    public static function setTeacherDept(int $schoolId, int $teacherId, string $dept): void
    {
        $teacher = self::teacher($schoolId, $teacherId);
        if ($teacher === null || !array_key_exists('claim_dept', $teacher)) {
            throw new RuntimeException($teacher === null ? 'เลือกครู' : 'ต้องปรับปรุงฐานข้อมูลก่อน (ตั้งค่า › ฐานข้อมูล)');
        }
        if ($dept !== '' && !in_array($dept, self::allDepts($schoolId), true)) {
            throw new RuntimeException('เลือกแผนกวิชาจากรายการ');
        }
        self::run('UPDATE teachers SET claim_dept = :dept WHERE school_id = :school_id AND id = :id', ['dept' => $dept !== '' ? $dept : null, 'school_id' => $schoolId, 'id' => $teacherId]);
    }

    public static function teachersOf(int $schoolId, string $dept): array
    {
        return array_values(array_filter(self::allTeachers($schoolId), static fn (array $teacher): bool => $teacher['dept'] === $dept));
    }

    /** @return array<int, list<array>> คาบของครูแต่ละคนในภาคเรียน รวมกลุ่มที่เรียนพร้อมกันแล้ว */
    public static function lessons(int $schoolId, array $term): array
    {
        $termId = (int) $term['id'];
        $board = Repo::placedLessons($schoolId, $termId);
        $termKey = RvcTimetable::termKeyFor($term);
        $rvc = $termKey !== null ? print_rvc_lessons($schoolId, $termId, $termKey)['lessons'] : [];
        $counts = [];
        $named = [];
        foreach (Repo::groups($schoolId) as $group) {
            $counts[(int) $group['id']] = (int) $group['student_count'];
            if ((int) $group['term_id'] === $termId) {
                $named[Overload::groupName((string) $group['name'])] = (int) $group['student_count'];
            }
        }
        $typed = self::groupCounts($schoolId, $termId);
        $byTeacher = [];
        foreach (array_merge($board, print_missing_lessons($rvc, $board)) as $lesson) {
            if ((int) ($lesson['teacher_id'] ?? 0) > 0) {
                $lesson['loose_key'] = self::looseKey((int) $lesson['teacher_id'], (string) $lesson['subject_code']);
                $lesson['student_count'] = $typed[Overload::groupName((string) ($lesson['group_name'] ?? '')) ?: $lesson['loose_key']] ?? $counts[(int) ($lesson['group_id'] ?? 0)] ?? 0;
                $byTeacher[(int) $lesson['teacher_id']][] = $lesson;
            }
        }
        $extraIds = [];
        foreach (self::rows('SELECT * FROM claim_extra_lessons WHERE school_id = :school_id AND term_id = :term_id ORDER BY id', ['school_id' => $schoolId, 'term_id' => $termId]) as $extra) {
            $teacherId = (int) $extra['teacher_id'];
            foreach ($byTeacher[$teacherId] ?? [] as $lesson) {
                // ตารางสอนมีวิชานี้ในเวลาเดียวกันแล้ว ไม่นับซ้ำ
                if (!isset($lesson['extra']) && (int) $lesson['day_index'] === (int) $extra['day_index'] && trim((string) $lesson['subject_code']) === $extra['subject_code']
                    && (int) $lesson['start_period'] < (int) $extra['start_period'] + (int) $extra['length_periods'] && (int) $extra['start_period'] < (int) $lesson['start_period'] + (int) $lesson['length_periods']) {
                    continue 2;
                }
            }
            $byTeacher[$teacherId][] = ['extra' => true, 'student_count' => $typed[$extra['group_name']] ?? $named[$extra['group_name']] ?? 0] + $extra;
            $extraIds[$teacherId][$extra['day_index'] . '-' . $extra['start_period'] . '-' . $extra['subject_code']] = (int) $extra['id'];
        }
        $exempts = self::exempts($schoolId, $termId);
        $merged = [];
        foreach ($byTeacher as $teacherId => $lessons) {
            foreach (Overload::mergeLessons($lessons) as $lesson) {
                $hash = self::lessonHash($lesson['code'], array_keys($lesson['groups']));
                $merged[$teacherId][] = $lesson + ['hash' => $hash, 'exempt' => $exempts[$teacherId][$hash] ?? null, 'extra_id' => $extraIds[$teacherId][$lesson['key']] ?? 0];
            }
        }
        return $merged;
    }

    /* ---------- คาบที่ไม่คิดเบิก และคาบที่เพิ่มเอง ---------- */

    private static function lessonHash(string $code, array $groups): string
    {
        $groups = array_map('strval', $groups);
        sort($groups, SORT_STRING);
        return sha1(trim($code) . '|' . implode(',', $groups));
    }

    /** @return array<int, array<string, array{mode: string, reason: string, code: string, groups: string}>> ครู => คาบ */
    public static function exempts(int $schoolId, int $termId): array
    {
        $found = [];
        foreach (self::rows('SELECT * FROM claim_exempt_lessons WHERE school_id = :school_id AND term_id = :term_id ORDER BY subject_code', ['school_id' => $schoolId, 'term_id' => $termId]) as $row) {
            $found[(int) $row['teacher_id']][$row['lesson_hash']] = ['mode' => $row['mode'], 'reason' => $row['reason'], 'code' => $row['subject_code'], 'groups' => $row['group_names']];
        }
        return $found;
    }

    public static function saveExempt(int $schoolId, array $term, array $teacher, string $key, string $mode, string $reason, int $userId): void
    {
        if (!isset(Overload::EXEMPTS[$mode]) || mb_strlen($reason) > 190) {
            throw new RuntimeException('เลือกวิธีคิดของคาบนี้');
        }
        foreach (self::lessons($schoolId, $term)[(int) $teacher['id']] ?? [] as $lesson) {
            if ($lesson['key'] === $key) {
                self::run(
                    'INSERT INTO claim_exempt_lessons (school_id, term_id, teacher_id, lesson_hash, subject_code, group_names, mode, reason, created_by)
                     VALUES (:school_id, :term_id, :teacher_id, :hash, :code, :groups, :mode, :reason, :user_id) ON DUPLICATE KEY UPDATE mode = VALUES(mode), reason = VALUES(reason), created_by = VALUES(created_by)',
                    [
                        'school_id' => $schoolId, 'term_id' => (int) $term['id'], 'teacher_id' => (int) $teacher['id'], 'hash' => $lesson['hash'], 'code' => $lesson['code'],
                        'groups' => mb_substr(implode(',', array_keys($lesson['groups'])), 0, 500), 'mode' => $mode, 'reason' => $reason, 'user_id' => $userId,
                    ]
                );
                return;
            }
        }
        throw new RuntimeException('ไม่พบคาบสอนนี้');
    }

    public static function deleteExempt(int $schoolId, int $termId, int $teacherId, string $hash): void
    {
        self::run('DELETE FROM claim_exempt_lessons WHERE school_id = :school_id AND term_id = :term_id AND teacher_id = :teacher_id AND lesson_hash = :hash', ['school_id' => $schoolId, 'term_id' => $termId, 'teacher_id' => $teacherId, 'hash' => $hash]);
    }

    /** $form: day, start, hours, code, name, group, students (null = ใช้จำนวนที่มีอยู่) */
    public static function addExtra(int $schoolId, array $term, array $teacher, array $form, int $userId): void
    {
        $code = trim((string) $form['code']);
        $code = preg_match('/^\d{9}$/', $code) === 1 ? substr($code, 0, 5) . '-' . substr($code, 5) : $code;
        $name = trim((string) $form['name']);
        $group = Overload::groupName(trim((string) $form['group']));
        if (Overload::level($code) === 0 || mb_strlen($code) > 32) {
            throw new RuntimeException('รหัสวิชาต้องขึ้นต้นด้วย 2 (ปวช.) 3 (ปวส.) หรือ 4 (ป.ตรี) เพื่อใช้หาอัตรา');
        }
        if ($name === '' || mb_strlen($name) > 255 || $group === '' || mb_strlen($group) > 190 || str_starts_with($group, '@')) {
            throw new RuntimeException('กรอกชื่อวิชาและกลุ่มเรียน');
        }
        ['day' => $day, 'start' => $start, 'hours' => $hours] = $form;
        if ($day < 0 || $day >= count(ScheduleEngine::DAYS) || $start < 1 || $hours < 1 || $start + $hours - 1 > ScheduleEngine::LAST_PERIOD) {
            throw new RuntimeException('วันหรือคาบไม่ถูกต้อง คาบสุดท้ายของวันคือคาบ ' . ScheduleEngine::LAST_PERIOD);
        }
        foreach (self::lessons($schoolId, $term)[(int) $teacher['id']] ?? [] as $lesson) {
            if ($lesson['day'] === $day && $lesson['start'] < $start + $hours && $start < $lesson['start'] + $lesson['hours']) {
                throw new RuntimeException('เวลานี้มีคาบ ' . $lesson['code'] . ' อยู่แล้ว');
            }
        }
        // แถวเดิมที่ถูกตารางสอนจริงแทนที่จนไม่แสดง อาจค้างอยู่ในช่องเวลานี้
        self::run(
            'REPLACE INTO claim_extra_lessons (school_id, term_id, teacher_id, day_index, start_period, length_periods, subject_code, subject_name, group_name, created_by)
             VALUES (:school_id, :term_id, :teacher_id, :day, :start, :hours, :code, :name, :group, :user_id)',
            ['school_id' => $schoolId, 'term_id' => (int) $term['id'], 'teacher_id' => (int) $teacher['id'], 'day' => $day, 'start' => $start, 'hours' => $hours, 'code' => $code, 'name' => $name, 'group' => $group, 'user_id' => $userId]
        );
        if ($form['students'] !== null) {
            self::saveGroupCount($schoolId, (int) $term['id'], $group, $form['students']);
        }
    }

    public static function deleteExtra(int $schoolId, int $termId, int $teacherId, int $id): void
    {
        $key = ['school_id' => $schoolId, 'term_id' => $termId, 'teacher_id' => $teacherId, 'id' => $id];
        $used = self::rows(
            'SELECT c.id FROM claim_extra_lessons x JOIN teaching_changes c ON c.term_id = x.term_id
               AND ((c.teacher_id = x.teacher_id AND c.start_period = x.start_period AND WEEKDAY(c.lesson_date) = x.day_index)
                 OR (c.kind = \'swap\' AND c.partner_id = x.teacher_id AND c.other_start = x.start_period AND WEEKDAY(c.other_date) = x.day_index))
             WHERE x.school_id = :school_id AND x.term_id = :term_id AND x.teacher_id = :teacher_id AND x.id = :id LIMIT 1',
            $key
        );
        if ($used !== []) {
            throw new RuntimeException('คาบนี้มีการสอนแทน/ชดเชย/สลับคาบอยู่ ยกเลิกรายการเหล่านั้นก่อน');
        }
        self::run('DELETE FROM claim_extra_lessons WHERE school_id = :school_id AND term_id = :term_id AND teacher_id = :teacher_id AND id = :id', $key);
    }

    /** คาบที่ RVC-ONE ไม่ส่งกลุ่มเรียนมา เก็บจำนวนผู้เรียนตามครูและรหัสวิชาแทนชื่อกลุ่ม */
    private static function looseKey(int $teacherId, string $code): string
    {
        return '@' . $teacherId . ':' . trim($code);
    }

    /** @return array<string, int> จำนวนผู้เรียนที่กรอกเอง ใช้แทนจำนวนในข้อมูลกลุ่ม */
    public static function groupCounts(int $schoolId, int $termId): array
    {
        return array_map('intval', self::run('SELECT group_name, students FROM claim_group_counts WHERE school_id = :school_id AND term_id = :term_id', ['school_id' => $schoolId, 'term_id' => $termId])->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public static function saveGroupCount(int $schoolId, int $termId, string $group, ?int $students): void
    {
        $params = ['school_id' => $schoolId, 'term_id' => $termId, 'name' => $group];
        if ($students === null) {
            self::run('DELETE FROM claim_group_counts WHERE school_id = :school_id AND term_id = :term_id AND group_name = :name', $params);
            return;
        }
        self::run('INSERT INTO claim_group_counts (school_id, term_id, group_name, students) VALUES (:school_id, :term_id, :name, :students) ON DUPLICATE KEY UPDATE students = VALUES(students)', $params + ['students' => $students]);
    }

    /**
     * วันที่ครูไม่อยู่ในช่วงนั้น จาก RVC-ONE และที่บันทึกเอง ถ้าวันเดียวมีหลายประเภท ใช้ประเภทที่เข้มกว่า (ลาป่วยก่อน)
     * @return array<int, array<string, array{type_id: int, label: string, partial: bool}>>
     */
    public static function absences(int $schoolId, string $from, string $to): array
    {
        $range = ['school_id' => $schoolId, 'from' => $from, 'to' => $to];
        $rows = array_merge(
            self::rows('SELECT teacher_id, type_id, start_date, end_date, NULL AS days FROM claim_absences WHERE school_id = :school_id AND start_date <= :to AND end_date >= :from', $range),
            self::rows(
                'SELECT t.id AS teacher_id, l.type_id, l.start_date, l.end_date, l.days FROM oa_leaves l JOIN teachers t ON t.school_id = l.school_id AND t.rms_people_id = l.people_id
                 WHERE l.school_id = :school_id AND l.start_date <= :to AND l.end_date >= :from AND l.type_id BETWEEN 1 AND 4',
                $range
            )
        );
        $order = [Overload::SICK => 0, Overload::MATERNITY => 1, Overload::PERSONAL => 2, Overload::OFFICIAL => 3];
        $found = [];
        foreach ($rows as $row) {
            $type = (int) $row['type_id'];
            $days = $row['days'] !== null ? (float) $row['days'] : 0.0;
            for ($date = max($from, (string) $row['start_date']); $date <= min($to, (string) $row['end_date']); $date = Overload::addDays($date, 1)) {
                $have = $found[(int) $row['teacher_id']][$date] ?? null;
                if ($have === null || $order[$type] < $order[$have['type_id']]) {
                    $found[(int) $row['teacher_id']][$date] = ['type_id' => $type, 'label' => Overload::ABSENCES[$type], 'partial' => floor($days) !== $days];
                }
            }
        }
        return $found;
    }

    public static function typedAbsences(int $schoolId, string $dept, string $from, string $to): array
    {
        $ids = array_flip(array_column(self::teachersOf($schoolId, $dept), 'id'));
        return array_values(array_filter(self::rows(
            'SELECT a.*, t.name FROM claim_absences a JOIN teachers t ON t.id = a.teacher_id
             WHERE a.school_id = :school_id AND a.start_date <= :to AND a.end_date >= :from ORDER BY a.start_date, t.name',
            ['school_id' => $schoolId, 'from' => $from, 'to' => $to]
        ), static fn (array $row): bool => isset($ids[$row['teacher_id']])));
    }

    public static function addAbsence(int $schoolId, array $term, array $teacher, int $type, string $from, string $to, int $userId): void
    {
        if (!isset(Overload::ABSENCES[$type]) || $to < $from || strtotime($to) - strtotime($from) > 120 * 86400) {
            throw new RuntimeException('ประเภทหรือช่วงวันที่ลาไม่ถูกต้อง');
        }
        for ($date = $from; $date <= $to; $date = Overload::addDays($date, 1)) {
            self::assertOpen($schoolId, $term, $teacher, $date);
        }
        self::run(
            'INSERT INTO claim_absences (school_id, teacher_id, type_id, start_date, end_date, created_by) VALUES (:school_id, :teacher_id, :type_id, :from, :to, :user_id)',
            ['school_id' => $schoolId, 'teacher_id' => (int) $teacher['id'], 'type_id' => $type, 'from' => $from, 'to' => $to, 'user_id' => $userId]
        );
    }

    public static function deleteAbsence(int $schoolId, array $term, string $dept, int $id): void
    {
        $row = self::rows('SELECT * FROM claim_absences WHERE school_id = :school_id AND id = :id', ['school_id' => $schoolId, 'id' => $id])[0] ?? null;
        $teacher = $row !== null ? self::teacher($schoolId, (int) $row['teacher_id']) : null;
        if ($teacher === null || $teacher['dept'] !== $dept) {
            throw new RuntimeException('ไม่พบรายการลา');
        }
        for ($date = (string) $row['start_date']; $date <= $row['end_date']; $date = Overload::addDays($date, 1)) {
            self::assertOpen($schoolId, $term, $teacher, $date);
        }
        $changes = self::rows('SELECT id FROM teaching_changes WHERE school_id = :school_id AND teacher_id = :teacher_id AND lesson_date BETWEEN :from AND :to LIMIT 1', ['school_id' => $schoolId, 'teacher_id' => (int) $row['teacher_id'], 'from' => $row['start_date'], 'to' => $row['end_date']]);
        if ($changes !== []) {
            throw new RuntimeException('ช่วงวันลานี้มีการสอนแทน/ชดเชย/สลับคาบอยู่ ยกเลิกรายการเหล่านั้นก่อน');
        }
        self::run('DELETE FROM claim_absences WHERE school_id = :school_id AND id = :id', ['school_id' => $schoolId, 'id' => $id]);
    }

    /* ---------- สอนแทน สอนชดเชย สลับคาบ ---------- */

    public static function changes(int $schoolId, int $termId): array
    {
        return self::rows(
            'SELECT c.*, t.name AS teacher_name, p.name AS partner_name FROM teaching_changes c JOIN teachers t ON t.id = c.teacher_id LEFT JOIN teachers p ON p.id = c.partner_id
             WHERE c.school_id = :school_id AND c.term_id = :term_id ORDER BY c.lesson_date, c.start_period',
            ['school_id' => $schoolId, 'term_id' => $termId]
        );
    }

    /**
     * $form: kind, partner_id, other_date, other_start
     * ตรวจกติกา: ลาป่วยสอนแทนได้อย่างเดียว ครูที่รับสอนต้องว่างและไม่ลา และห้ามแตะงวดที่ปิดแล้ว
     */
    public static function saveChange(int $schoolId, array $term, array $teacher, string $date, int $start, array $form, int $userId): void
    {
        $teacherId = (int) $teacher['id'];
        $lessons = self::lessons($schoolId, $term);
        $holidays = self::holidays($schoolId);
        $changes = array_values(array_filter(self::changes($schoolId, (int) $term['id']), static fn (array $row): bool => !((int) $row['teacher_id'] === $teacherId && $row['lesson_date'] === $date && (int) $row['start_period'] === $start)));
        $lesson = self::lessonAt($lessons[$teacherId] ?? [], $date, $start);
        if ($lesson === null || isset($holidays[$date])) {
            throw new RuntimeException('ไม่พบคาบสอนนี้ในวันที่เลือก');
        }
        foreach ($changes as $row) {
            if ($row['kind'] === 'swap' && (int) $row['partner_id'] === $teacherId && $row['other_date'] === $date && (int) $row['other_start'] === $start) {
                throw new RuntimeException('คาบนี้ถูกใช้สลับกับ ' . $row['teacher_name'] . ' แล้ว');
            }
        }
        $other = max($date, $form['other_date'] ?: $date);
        $absences = self::absences($schoolId, min($date, $form['other_date'] ?: $date), $other);
        $absence = $absences[$teacherId][$date] ?? null;
        if ($absence === null) {
            throw new RuntimeException('วันนั้นครูไม่ได้ลาหรือไปราชการ บันทึกการลาก่อน');
        }
        $kind = (string) $form['kind'];
        if (!in_array($kind, Overload::allowedKinds($absence), true)) {
            throw new RuntimeException($absence['label'] . 'เลือก' . (Overload::KINDS[$kind] ?? 'แบบนี้') . 'ไม่ได้');
        }
        self::assertOpen($schoolId, $term, $teacher, $date);
        $partnerId = null;
        $otherDate = null;
        $otherStart = null;
        if ($kind === 'substitute' || $kind === 'swap') {
            $partnerId = (int) $form['partner_id'];
            $partner = self::teacher($schoolId, $partnerId);
            if ($partner === null || $partnerId === $teacherId) {
                throw new RuntimeException('เลือกครูที่มาสอนแทนหรือสลับคาบ');
            }
            self::assertOpen($schoolId, $term, $partner, $date);
            if (isset($absences[$partnerId][$date])) {
                throw new RuntimeException($partner['name'] . ' ' . $absences[$partnerId][$date]['label'] . 'ในวันนั้น');
            }
            self::assertFree($lessons, $changes, $partner, $date, $start, $lesson['hours'], null);
        }
        if ($kind === 'makeup' || $kind === 'swap') {
            $otherDate = (string) $form['other_date'];
            $otherStart = (int) $form['other_start'];
            if ($otherDate === '' || $otherStart < 1) {
                throw new RuntimeException($kind === 'makeup' ? 'ระบุวันและคาบที่สอนชดเชย' : 'ระบุวันและคาบของครูที่สลับด้วย');
            }
            if (isset($holidays[$otherDate]) && $kind === 'swap') {
                throw new RuntimeException('วันที่ ' . Overload::shortDate($otherDate) . ' เป็นวันหยุด');
            }
            if (isset($absences[$teacherId][$otherDate])) {
                throw new RuntimeException('วันที่ ' . Overload::shortDate($otherDate) . ' ' . $teacher['name'] . ' ' . $absences[$teacherId][$otherDate]['label']);
            }
            $hours = $lesson['hours'];
            if ($kind === 'swap') {
                $theirs = self::lessonAt($lessons[$partnerId] ?? [], $otherDate, $otherStart);
                if ($theirs === null) {
                    $day = array_filter($lessons[$partnerId] ?? [], static fn (array $item): bool => $item['day'] === (int) date('N', strtotime($otherDate)) - 1);
                    $list = implode(', ', array_map(static fn (array $item): string => "คาบ {$item['start']} ({$item['code']})", $day));
                    throw new RuntimeException($partner['name'] . ' ไม่มีคาบเริ่มที่คาบ ' . $otherStart . ' ในวันนั้น' . ($list !== '' ? ' มีเฉพาะ ' . $list : ''));
                }
                foreach ($changes as $row) {
                    if (((int) $row['teacher_id'] === $partnerId && $row['lesson_date'] === $otherDate && (int) $row['start_period'] === $otherStart)
                        || ($row['kind'] === 'swap' && (int) $row['partner_id'] === $partnerId && $row['other_date'] === $otherDate && (int) $row['other_start'] === $otherStart)) {
                        throw new RuntimeException('คาบของ ' . $partner['name'] . ' ถูกจัดสอนแทน/สลับไปแล้ว');
                    }
                }
                if ($theirs['hours'] !== $hours) {
                    throw new RuntimeException("จำนวนคาบไม่เท่ากัน ({$hours} กับ {$theirs['hours']} คาบ) สลับกันไม่ได้");
                }
                self::assertOpen($schoolId, $term, $partner, $otherDate);
            }
            if ($otherStart + $hours - 1 > ScheduleEngine::LAST_PERIOD) {
                throw new RuntimeException('คาบที่เลือกเกินคาบสุดท้ายของวัน');
            }
            self::assertFree($lessons, $changes, $teacher, $otherDate, $otherStart, $hours, [$date, $start], isset($holidays[$otherDate]));
        }
        self::run(
            'INSERT INTO teaching_changes (school_id, term_id, kind, teacher_id, lesson_date, start_period, length_periods, subject_code, subject_name, group_names, partner_id, other_date, other_start, created_by)
             VALUES (:school_id, :term_id, :kind, :teacher_id, :lesson_date, :start_period, :length_periods, :subject_code, :subject_name, :group_names, :partner_id, :other_date, :other_start, :user_id)
             ON DUPLICATE KEY UPDATE kind = VALUES(kind), length_periods = VALUES(length_periods), subject_code = VALUES(subject_code), subject_name = VALUES(subject_name), group_names = VALUES(group_names),
                partner_id = VALUES(partner_id), other_date = VALUES(other_date), other_start = VALUES(other_start), created_by = VALUES(created_by), created_at = NOW()',
            [
                'school_id' => $schoolId, 'term_id' => (int) $term['id'], 'kind' => $kind, 'teacher_id' => $teacherId, 'lesson_date' => $date, 'start_period' => $start,
                'length_periods' => $lesson['hours'], 'subject_code' => $lesson['code'], 'subject_name' => $lesson['name'], 'group_names' => mb_substr(implode(',', array_keys($lesson['groups'])), 0, 500),
                'partner_id' => $partnerId, 'other_date' => $otherDate, 'other_start' => $otherStart, 'user_id' => $userId,
            ]
        );
    }

    public static function deleteChange(int $schoolId, array $term, string $dept, int $id): void
    {
        $row = self::rows('SELECT * FROM teaching_changes WHERE school_id = :school_id AND term_id = :term_id AND id = :id', ['school_id' => $schoolId, 'term_id' => (int) $term['id'], 'id' => $id])[0] ?? null;
        $teacher = $row !== null ? self::teacher($schoolId, (int) $row['teacher_id']) : null;
        if ($teacher === null || $teacher['dept'] !== $dept) {
            throw new RuntimeException('ไม่พบรายการ');
        }
        self::assertOpen($schoolId, $term, $teacher, (string) $row['lesson_date']);
        $partner = $row['partner_id'] !== null ? self::teacher($schoolId, (int) $row['partner_id']) : null;
        if ($partner !== null) {
            self::assertOpen($schoolId, $term, $partner, (string) ($row['kind'] === 'swap' ? $row['other_date'] : $row['lesson_date']));
        }
        self::run('DELETE FROM teaching_changes WHERE school_id = :school_id AND id = :id', ['school_id' => $schoolId, 'id' => $id]);
    }

    private static function lessonAt(array $lessons, string $date, int $start): ?array
    {
        foreach ($lessons as $lesson) {
            if ($lesson['day'] === (int) date('N', strtotime($date)) - 1 && $lesson['start'] === $start) {
                return $lesson;
            }
        }
        return null;
    }

    /** ครูต้องไม่มีสอนทับช่วงคาบนั้น ทั้งคาบตามตารางและคาบที่รับแทน ชดเชย หรือสลับไว้ $except คือคาบที่กำลังย้ายออก */
    private static function assertFree(array $lessons, array $changes, array $teacher, string $date, int $start, int $hours, ?array $except, bool $holiday = false): void
    {
        $id = (int) $teacher['id'];
        $hit = static fn (int $from, int $length): bool => $from < $start + $hours && $start < $from + $length;
        $moved = [];
        $busy = false;
        foreach ($changes as $row) {
            $length = (int) $row['length_periods'];
            if ((int) $row['teacher_id'] === $id) {
                if (in_array($row['kind'], ['substitute', 'swap', 'makeup'], true)) {
                    $moved[$row['lesson_date'] . '/' . $row['start_period']] = true;
                }
                $busy = $busy || ($row['other_date'] === $date && $hit((int) $row['other_start'], $length));
            } elseif ((int) ($row['partner_id'] ?? 0) === $id) {
                if ($row['kind'] === 'swap') {
                    $moved[$row['other_date'] . '/' . $row['other_start']] = true;
                }
                $busy = $busy || ($row['lesson_date'] === $date && $hit((int) $row['start_period'], $length));
            }
        }
        foreach ($holiday ? [] : ($lessons[$id] ?? []) as $lesson) {
            if ($lesson['day'] === (int) date('N', strtotime($date)) - 1 && !isset($moved[$date . '/' . $lesson['start']]) && [$date, $lesson['start']] !== $except) {
                $busy = $busy || $hit($lesson['start'], $lesson['hours']);
            }
        }
        if ($busy) {
            throw new RuntimeException($teacher['name'] . ' มีสอนอยู่แล้วในวันที่ ' . Overload::shortDate($date) . ' ช่วงคาบ ' . $start . '–' . ($start + $hours - 1));
        }
    }

    /* ---------- แผนการแบ่งคาบเบิก ---------- */

    /** @return array<int, array<int, array{quota: ?int, hours: ?array<string, int>}>> [ครู][สัปดาห์] สัปดาห์ 0 = ค่าประจำ */
    public static function plans(int $schoolId, int $termId): array
    {
        $plans = [];
        foreach (self::rows('SELECT * FROM claim_plans WHERE school_id = :school_id AND term_id = :term_id', ['school_id' => $schoolId, 'term_id' => $termId]) as $row) {
            $hours = $row['hours'] !== null ? json_decode((string) $row['hours'], true) : null;
            $plans[(int) $row['teacher_id']][(int) $row['week']] = ['quota' => $row['quota'] !== null ? (int) $row['quota'] : null, 'hours' => is_array($hours) ? $hours : null];
        }
        return $plans;
    }

    public static function savePlan(int $schoolId, int $termId, int $teacherId, int $week, ?int $quota, ?array $hours): void
    {
        $key = ['term_id' => $termId, 'teacher_id' => $teacherId, 'week' => $week];
        if ($quota === null && $hours === null) {
            self::run('DELETE FROM claim_plans WHERE school_id = :school_id AND term_id = :term_id AND teacher_id = :teacher_id AND week = :week', $key + ['school_id' => $schoolId]);
            return;
        }
        self::run(
            'INSERT INTO claim_plans (school_id, term_id, teacher_id, week, quota, hours) VALUES (:school_id, :term_id, :teacher_id, :week, :quota, :hours) ON DUPLICATE KEY UPDATE quota = VALUES(quota), hours = VALUES(hours)',
            $key + ['school_id' => $schoolId, 'quota' => $quota, 'hours' => $hours !== null ? json_encode((object) $hours, JSON_THROW_ON_ERROR) : null]
        );
    }

    /* ---------- เอกสารทั้งงวด ---------- */

    /** งวดที่ปิดแล้วใช้ฉบับที่เก็บไว้ งวดที่ยังเปิดคำนวณใหม่ทุกครั้ง */
    public static function documents(int $schoolId, array $term, array $period): array
    {
        if ($period['closed_at'] !== null) {
            $saved = json_decode((string) $period['snapshot'], true);
            if (is_array($saved)) {
                return $saved;
            }
        }
        $termId = (int) $term['id'];
        $dept = (string) $period['dept'];
        $settings = self::settings($schoolId, $termId);
        $lessons = self::lessons($schoolId, $term);
        $holidays = self::holidays($schoolId);
        $plans = self::plans($schoolId, $termId);
        $from = Overload::monday((string) $term['start_date'], (int) $period['week_from']);
        $to = Overload::addDays(Overload::monday((string) $term['start_date'], (int) $period['week_to']), 4);
        $absences = self::absences($schoolId, $from, $to);
        $counts = self::knownCounts($lessons);
        $typed = self::groupCounts($schoolId, $termId);
        $exempts = self::exempts($schoolId, $termId);
        $changes = [];
        $cover = [];
        foreach (self::changes($schoolId, $termId) as $row) {
            $changes[(int) $row['teacher_id']][$row['lesson_date']][(int) $row['start_period']] = ['kind' => $row['kind'], 'partner' => PrintSheet::firstName((string) $row['partner_name'])];
            if ($row['kind'] === 'swap') {
                $changes[(int) $row['partner_id']][$row['other_date']][(int) $row['other_start']] = ['kind' => 'swap', 'partner' => PrintSheet::firstName((string) $row['teacher_name'])];
            } elseif ($row['kind'] === 'substitute' && isset($absences[(int) $row['teacher_id']][$row['lesson_date']])) {
                $groups = [];
                foreach (array_filter(explode(',', (string) $row['group_names'])) as $group) {
                    $groups[$group] = $counts[$group] ?? 0;
                }
                $loose = self::looseKey((int) $row['teacher_id'], (string) $row['subject_code']);
                $cover[(int) $row['partner_id']][] = [
                    'key' => 'c' . $row['id'], 'date' => $row['lesson_date'], 'for' => PrintSheet::firstName((string) $row['teacher_name']), 'start' => (int) $row['start_period'], 'hours' => (int) $row['length_periods'],
                    'code' => $row['subject_code'], 'name' => $row['subject_name'], 'level' => Overload::level((string) $row['subject_code']), 'groups' => $groups, 'loose_key' => $loose, 'loose' => $typed[$loose] ?? 0,
                    'exempt' => $exempts[(int) $row['teacher_id']][self::lessonHash((string) $row['subject_code'], array_keys($groups))] ?? null,
                ];
            }
        }
        $people = [];
        foreach (self::teachersOf($schoolId, $dept) as $teacher) {
            $id = (int) $teacher['id'];
            if (($lessons[$id] ?? []) === [] && ($cover[$id] ?? []) === []) {
                continue;
            }
            $weeks = [];
            for ($no = (int) $period['week_from']; $no <= (int) $period['week_to']; $no++) {
                $weeks[] = Overload::week(
                    $no, Overload::monday((string) $term['start_date'], $no), $lessons[$id] ?? [], $cover[$id] ?? [], $holidays, $absences[$id] ?? [], $changes[$id] ?? [], $settings,
                    $plans[$id][0]['quota'] ?? null, $plans[$id][$no]['quota'] ?? null, $plans[$id][$no]['hours'] ?? $plans[$id][0]['hours'] ?? null
                );
            }
            $people[] = [
                'id' => $id, 'name' => trim((string) $teacher['name']), 'position' => trim((string) ($teacher['oa_position'] ?? '')),
                'duty' => implode(', ', array_slice(array_values(array_filter(array_map([PrintSheet::class, 'dutyText'], UserSync::duties($teacher['oa_duties'] ?? null)))), 0, 1)),
                'weeks' => $weeks, 'summary' => Overload::summary($weeks),
            ];
        }
        $posts = PrintSheet::posts(Repo::teachers($schoolId), $dept);
        $signers = [];
        foreach ($settings['signers'] as $post => $name) {
            $signers[$post] = $name !== '' ? $name : $posts[$post];
        }
        $signers['head'] = ($settings['heads'][$dept] ?? '') !== '' ? $settings['heads'][$dept] : $posts['head'];
        return [
            'school' => (string) (SchoolContext::current()['name'] ?? ''), 'dept' => $dept, 'term' => PrintSheet::termText((string) $term['label']), 'doc_date' => (string) $period['doc_date'],
            'week_from' => (int) $period['week_from'], 'week_to' => (int) $period['week_to'], 'start' => $from, 'end' => $to,
            'rates' => $settings['rates'], 'full' => $settings['full'], 'signers' => $signers, 'people' => $people,
            'total' => round(array_sum(array_map(static fn (array $person): float => (float) $person['summary']['total'], $people)), 2),
        ];
    }

    /** @return array<string, int> */
    private static function knownCounts(array $lessons): array
    {
        $counts = [];
        foreach ($lessons as $mine) {
            foreach ($mine as $lesson) {
                $counts += $lesson['groups'];
            }
        }
        return $counts;
    }
}
