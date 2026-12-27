<?php
declare(strict_types=1);

/**
 * ลงตารางสอนจาก RVC-ONE (oa_teaching) บนกระดานจัดตาราง ทำทั้งภาคเรียนทุกครั้งที่โอนข้อมูล
 * - คาบ source = 'rvc' ตรงกับ RVC-ONE เสมอ: เพิ่ม แก้ หรือนำออกตามข้อมูลล่าสุด (ลงซ้ำแล้วไม่เกิดคาบซ้ำ)
 * - คาบที่จัดในระบบไม่ถูกแตะ คาบ RVC-ONE ที่ชนจะข้ามและบันทึกเหตุผลใน rvc_board_reports
 *   เว้นแต่ผู้ใช้สั่ง $replace เอง
 * - ครูและห้องเก็บรายคาบ ครูสอนร่วมอยู่ใน timetable_entry_teachers คาบที่ไม่มีกลุ่มเรียนผูกกับภาคเรียน
 */
final class RvcBoard
{
    private const REMOVED_KEEP = 200;
    private const WEEK = ['จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์', 'อาทิตย์'];

    /**
     * ลงกระดานหลังโอนข้อมูล ไม่โยน exception เพราะต้องไม่ทำให้การซิงค์หรือการเข้าสู่ระบบล้ม
     * @param list<string> $termKeys
     */
    public static function auto(int $schoolId, array $termKeys, int $lockWait = 60): string
    {
        $messages = [];
        foreach (array_values(array_unique($termKeys)) as $termKey) {
            if (RvcTimetable::countFor($schoolId, $termKey) === 0) {
                continue;
            }
            $term = self::termByKey($schoolId, $termKey);
            if ($term === null) {
                $messages[] = 'ยังลงกระดานไม่ได้: ไม่มีภาคเรียน ' . $termKey . ' ในระบบ';
                continue;
            }
            try {
                $messages[] = self::summary(self::place($schoolId, $term, false, $lockWait));
            } catch (Throwable $exception) {
                app_log('RvcBoard ' . $exception::class . ' ' . $exception->getMessage());
                $messages[] = 'ลงกระดานภาคเรียน ' . $termKey . ' ไม่สำเร็จ'
                    . ($exception instanceof RuntimeException && !$exception instanceof PDOException ? ': ' . $exception->getMessage() : '');
            }
        }
        return implode(' · ', $messages);
    }

    public static function termByKey(int $schoolId, string $termKey): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM terms WHERE school_id = :school_id ORDER BY is_current DESC, id');
        $statement->execute(['school_id' => $schoolId]);
        foreach ($statement->fetchAll() as $term) {
            if (RvcTimetable::termKeyFor($term) === $termKey) {
                return $term;
            }
        }
        return null;
    }

    public static function currentTermKey(int $schoolId): ?string
    {
        $statement = Database::pdo()->prepare('SELECT * FROM terms WHERE school_id = :school_id AND is_current = 1 ORDER BY id LIMIT 1');
        $statement->execute(['school_id' => $schoolId]);
        $term = $statement->fetch();
        return $term ? RvcTimetable::termKeyFor($term) : null;
    }

    /**
     * จับคู่กลุ่มเรียนของภาคเรียนนี้ ด้วยรหัสกลุ่ม RMS ก่อน ถ้าไม่พบรหัสใช้กลุ่มที่เพิ่มเอง (ไม่มีรหัส) ชื่อตรงกันพอดี
     * ถ้า RVC-ONE ไม่ส่งรหัสมาใช้ชื่อที่ตรงกันพอดีของกลุ่มใดก็ได้
     * @return callable(array): ?array
     */
    public static function groupFinder(int $schoolId, int $termId): callable
    {
        $statement = Database::pdo()->prepare('SELECT * FROM student_groups WHERE school_id = :school_id AND term_id = :term_id ORDER BY id');
        $statement->execute(['school_id' => $schoolId, 'term_id' => $termId]);
        $byCode = [];
        $byName = [];
        $manual = [];
        foreach ($statement->fetchAll() as $group) {
            $code = trim((string) ($group['rms_group_code'] ?? ''));
            if ($code !== '') {
                $byCode[$code] ??= $group;
            } else {
                $manual[trim((string) $group['name'])] ??= $group;
            }
            $byName[trim((string) $group['name'])] ??= $group;
        }
        return static function (array $row) use ($byCode, $byName, $manual): ?array {
            $code = trim((string) ($row['group_code'] ?? ''));
            $name = trim((string) ($row['group_name'] ?? ''));
            return $code !== '' ? ($byCode[$code] ?? $manual[$name] ?? null) : ($byName[$name] ?? null);
        };
    }

    /**
     * @param bool|int $replace true = ลบคาบที่จัดในระบบของทุกกลุ่มที่มีข้อมูลใน RVC-ONE ก่อนลง, int = เฉพาะกลุ่มนี้
     * @return array{term_key: string, added: int, updated: int, removed: list<array>, on_board: int, existing: int, issues: list<array>, groups: array<int, int>, groups_added: int}
     */
    public static function place(int $schoolId, array $term, bool|int $replace = false, int $lockWait = 60): array
    {
        $termKey = RvcTimetable::termKeyFor($term);
        if ((int) ($term['id'] ?? 0) <= 0 || $termKey === null) {
            throw new RuntimeException('ภาคเรียนนี้ไม่มีรหัสภาคเรียน (เช่น 2/2569) จึงจับคู่กับตารางจาก RVC-ONE ไม่ได้');
        }
        $pdo = Database::pdo();
        // กันสองคำขอลงกระดานพร้อมกัน (เช่น ครูหลายคนเข้าสู่ระบบพร้อมรอบซิงค์) จนเกิดคาบซ้ำ
        $name = 'vec-tap-board-' . $schoolId . '-' . (int) $term['id'];
        $lock = $pdo->prepare('SELECT GET_LOCK(CONCAT(DATABASE(), :name), :wait)');
        $lock->execute(['name' => $name, 'wait' => $lockWait]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('มีการลงกระดานอีกรอบกำลังทำงานอยู่');
        }
        try {
            $own = !$pdo->inTransaction();
            if ($own) {
                $pdo->beginTransaction();
            }
            try {
                $added = RvcGroups::sync($schoolId, (int) $term['id'], $termKey);
                $result = self::mirror($schoolId, (int) $term['id'], $termKey, $replace) + ['groups_added' => $added];
                self::saveReport($schoolId, (int) $term['id'], $result);
                if ($own) {
                    $pdo->commit();
                }
                return $result;
            } catch (Throwable $exception) {
                if ($own && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(CONCAT(DATABASE(), :name))')->execute(['name' => $name]);
        }
    }

    public static function summary(array $result): string
    {
        $text = sprintf('ลงกระดานภาคเรียน %s แล้ว %d รายการ (เพิ่ม %d แก้ %d นำออก %d)',
            $result['term_key'], $result['on_board'], $result['added'], $result['updated'], count($result['removed']));
        if (($result['groups_added'] ?? 0) > 0) {
            $text .= ' · เพิ่มกลุ่มเรียน ' . $result['groups_added'] . ' กลุ่ม';
        }
        if ($result['existing'] > 0) {
            $text .= ' · ตรงกับคาบที่จัดไว้แล้ว ' . $result['existing'] . ' รายการ';
        }
        if ($result['issues'] !== []) {
            $text .= ' · มี ' . count($result['issues']) . ' รายการที่ต้องตรวจ ดูเหตุผลที่หน้าจัดตาราง';
        }
        return $text;
    }

    /** @return array{placed_at: string, summary: string, issues: list<array>, removed: list<array>}|null */
    public static function report(int $schoolId, int $termId): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM rvc_board_reports WHERE school_id = :school_id AND term_id = :term_id');
        $statement->execute(['school_id' => $schoolId, 'term_id' => $termId]);
        $row = $statement->fetch();
        if (!$row) {
            return null;
        }
        foreach (['issues', 'removed'] as $key) {
            $list = json_decode((string) $row[$key], true);
            $row[$key] = is_array($list) ? $list : [];
        }
        return $row;
    }

    private static function saveReport(int $schoolId, int $termId, array $result): void
    {
        // คาบที่นำออกเก็บต่อเนื่องข้ามรอบ ไม่เช่นนั้นรอบถัดไปที่ไม่มีอะไรเปลี่ยนจะลบประวัติก่อนมีคนเห็น
        $now = date('Y-m-d H:i:s');
        $removed = array_map(static fn (array $item): array => $item + ['at' => $now], $result['removed']);
        $removed = array_slice(array_merge($removed, self::report($schoolId, $termId)['removed'] ?? []), 0, self::REMOVED_KEEP);
        Database::pdo()->prepare(
            'INSERT INTO rvc_board_reports (school_id, term_id, placed_at, summary, issues, removed)
             VALUES (:school_id, :term_id, :placed_at, :summary, :issues, :removed)
             ON DUPLICATE KEY UPDATE placed_at = VALUES(placed_at), summary = VALUES(summary), issues = VALUES(issues), removed = VALUES(removed)'
        )->execute([
            'school_id' => $schoolId,
            'term_id' => $termId,
            'placed_at' => $now,
            'summary' => self::summary($result),
            'issues' => json_encode($result['issues'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'removed' => json_encode($removed, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    private static function mirror(int $schoolId, int $termId, string $termKey, bool|int $replace): array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'SELECT o.*, t.id AS teacher_id, t.name AS teacher_name FROM oa_teaching o
             LEFT JOIN teachers t ON t.school_id = o.school_id AND t.oa_user_id = o.oa_user_id
             WHERE o.school_id = :school_id AND o.term_key = :term_key
             ORDER BY o.group_code, o.day, o.period_from, o.subject_code, t.name, o.id'
        );
        $statement->execute(['school_id' => $schoolId, 'term_key' => $termKey]);
        $rows = $statement->fetchAll();
        if ($rows === []) {
            // ไม่มีข้อมูลเลยอาจเป็นเพราะ RVC-ONE ขัดข้อง จึงไม่ล้างกระดาน
            throw new RuntimeException('ยังไม่มีตารางสอนจาก RVC-ONE ในภาคเรียน ' . $termKey . ' ซิงค์ผู้ใช้ RVC-ONE ก่อน');
        }
        $issues = [];
        $runs = self::runs($rows, self::groupFinder($schoolId, $termId), $issues);
        self::attachSubjects($schoolId, $termId, $termKey, $runs);

        $current = $pdo->prepare(
            'SELECT e.*, s.code, s.name, g.name AS group_name, s.teacher_id AS subject_teacher_id, t.name AS teacher_name, r.code AS room_code,
                    (SELECT GROUP_CONCAT(CONCAT(x.teacher_id, \':\', COALESCE(x.room_id, 0)) ORDER BY x.teacher_id) FROM timetable_entry_teachers x WHERE x.entry_id = e.id) AS extras
             FROM timetable_entries e
             JOIN subjects s ON s.id = e.subject_id
             LEFT JOIN student_groups g ON g.id = e.group_id
             LEFT JOIN teachers t ON t.id = COALESCE(e.teacher_id, s.teacher_id)
             LEFT JOIN rooms r ON r.id = COALESCE(e.room_id, s.room_id)
             WHERE e.school_id = :school_id AND COALESCE(g.term_id, e.term_id) = :term_id
             ORDER BY e.id'
        );
        $current->execute(['school_id' => $schoolId, 'term_id' => $termId]);
        $withData = [];
        foreach ($runs as $run) {
            if ($run['group_id'] !== null) {
                $withData[$run['group_id']] = true;
            }
        }
        $delete = $pdo->prepare('DELETE FROM timetable_entries WHERE id = :id AND school_id = :school_id');
        $taken = [];
        $placed = [];
        foreach ($current->fetchAll() as $entry) {
            if ($entry['source'] === 'rvc') {
                $placed[self::slot(self::entryScope($entry), (string) $entry['code'], (int) $entry['day_index'], (int) $entry['start_period'], (int) $entry['length_periods'])][] = $entry;
                continue;
            }
            $groupId = (int) $entry['group_id'];
            if (isset($withData[$groupId]) && ($replace === true || $replace === $groupId)) {
                $delete->execute(['id' => (int) $entry['id'], 'school_id' => $schoolId]);
                continue;
            }
            for ($i = 0; $i < (int) $entry['length_periods']; $i++) {
                $taken['g' . $groupId][(int) $entry['day_index']][(int) $entry['start_period'] + $i] = $entry;
            }
        }
        foreach (array_keys($withData) as $groupId) {
            if ($replace === true || $replace === $groupId) {
                $pdo->prepare('DELETE FROM schedule_states WHERE group_id = :group_id')->execute(['group_id' => $groupId]);
            }
        }

        $accepted = [];
        $existing = 0;
        $byGroup = [];
        $covered = [];
        foreach ($runs as $run) {
            $reason = self::clash($run, $taken[$run['scope']][$run['day']] ?? []);
            if ($reason === 'existing') {
                $existing++;
                continue;
            }
            if ($reason !== null) {
                $issues[] = self::issue($run, $reason);
                continue;
            }
            for ($period = $run['from']; $period <= $run['to']; $period++) {
                $taken[$run['scope']][$run['day']][$period] = ['source' => 'rvc', 'code' => $run['code'], 'name' => $run['name']];
                $covered[$run['scope'] . '|' . self::fold($run['code']) . '|' . $run['day'] . '|' . $period] = true;
            }
            if ($run['group_id'] !== null) {
                $byGroup[$run['group_id']] = ($byGroup[$run['group_id']] ?? 0) + 1;
            }
            if (in_array(0, array_column($run['teachers'], 'id'), true)) {
                $issues[] = self::issue($run, 'ลงกระดานแล้ว แต่จับคู่ครูไม่ได้ (ไม่พบครูที่เชื่อมกับผู้ใช้ RVC-ONE นี้)');
            }
            $accepted[] = $run;
        }

        $added = 0;
        $updated = 0;
        foreach ($accepted as $run) {
            $slot = self::slot($run['scope'], $run['code'], $run['day'], $run['from'], $run['to'] - $run['from'] + 1);
            $entry = isset($placed[$slot]) ? array_shift($placed[$slot]) : null;
            if ($entry === null) {
                self::save($schoolId, $termId, $run, null);
                $added++;
            } elseif (self::differs($run, $entry)) {
                self::save($schoolId, $termId, $run, (int) $entry['id']);
                $updated++;
            }
        }
        $removed = [];
        foreach ($placed as $entries) {
            foreach ($entries as $entry) {
                $delete->execute(['id' => (int) $entry['id'], 'school_id' => $schoolId]);
                $from = (int) $entry['start_period'];
                $to = $from + (int) $entry['length_periods'] - 1;
                for ($period = $from; $period <= $to; $period++) {
                    if (!isset($covered[self::entryScope($entry) . '|' . self::fold((string) $entry['code']) . '|' . (int) $entry['day_index'] . '|' . $period])) {
                        $removed[] = [
                            'day' => self::WEEK[(int) $entry['day_index']] ?? '', 'from' => $from, 'to' => $to,
                            'code' => (string) $entry['code'], 'name' => (string) $entry['name'],
                            'group' => (string) ($entry['group_name'] ?? ''), 'group_id' => $entry['group_id'] !== null ? (int) $entry['group_id'] : null,
                            'teacher' => (string) ($entry['teacher_name'] ?? ''), 'room' => (string) ($entry['room_code'] ?? ''),
                            'reason' => 'ไม่มีคาบนี้ใน RVC-ONE แล้ว จึงนำออกจากกระดาน',
                        ];
                        break;
                    }
                }
            }
        }
        return [
            'term_key' => $termKey, 'added' => $added, 'updated' => $updated, 'removed' => $removed,
            'on_board' => count($accepted), 'existing' => $existing, 'issues' => $issues, 'groups' => $byGroup,
        ];
    }

    /**
     * รวมแถวของครูแต่ละคนเป็นคาบบนกระดาน: ครูสอนร่วมอยู่คาบเดียวกัน คาบติดกันที่ครูและห้องเหมือนกันรวมเป็นคาบยาว
     * คาบที่ไม่มีกลุ่มเรียนแยกตามครู เพราะครูแต่ละคนนิเทศหรือสอนกันคนละงาน
     */
    private static function runs(array $rows, callable $findGroup, array &$issues): array
    {
        $cells = [];
        $meta = [];
        $issueKeys = [];
        foreach ($rows as $row) {
            $code = mb_substr(trim((string) ($row['subject_code'] ?? '')), 0, 32);
            $name = trim((string) ($row['subject_name'] ?? ''));
            $day = (int) ($row['day'] ?? 0);
            $from = (int) ($row['period_from'] ?? 0);
            $to = max($from, (int) ($row['period_to'] ?? $from));
            $teacherId = (int) ($row['teacher_id'] ?? 0);
            $groupCode = trim((string) ($row['group_code'] ?? ''));
            $groupName = trim((string) ($row['group_name'] ?? ''));
            $hasGroup = $groupCode !== '' || $groupName !== '';
            $group = $hasGroup ? $findGroup($row) : null;
            $reason = null;
            if ($day < 1 || $from < 1) {
                $reason = 'RVC-ONE ยังไม่ระบุวันหรือคาบ';
            } elseif ($day > count(ScheduleEngine::DAYS)) {
                $reason = 'อยู่นอกวันจันทร์–ศุกร์ กระดานไม่มีวันนี้';
            } elseif ($to > ScheduleEngine::LAST_PERIOD) {
                $reason = 'เกินคาบ ' . ScheduleEngine::LAST_PERIOD . ' ซึ่งเป็นคาบสุดท้ายของกระดาน';
            } elseif ($code === '') {
                $reason = 'จับคู่วิชาไม่ได้ (RVC-ONE ไม่ส่งรหัสวิชา)';
            } elseif ($hasGroup && $group === null) {
                $reason = 'ไม่พบกลุ่มเรียน ' . ($groupCode !== '' ? 'รหัส ' . $groupCode : $groupName) . ' ในภาคเรียนนี้ เพิ่มกลุ่มแล้วโอนอีกครั้ง';
            } elseif (!$hasGroup && $teacherId === 0) {
                $reason = 'ไม่มีกลุ่มเรียน และจับคู่ครูไม่ได้ (ไม่พบครูที่เชื่อมกับผู้ใช้ RVC-ONE นี้)';
            }
            if ($reason !== null) {
                $issue = [
                    'day' => self::WEEK[$day - 1] ?? '', 'from' => $from, 'to' => $to, 'code' => $code, 'name' => $name,
                    'group' => $group !== null ? (string) $group['name'] : ($groupName !== '' ? $groupName : $groupCode),
                    'group_id' => $group !== null ? (int) $group['id'] : null,
                    'teacher' => (string) ($row['teacher_name'] ?? ''), 'room' => (string) ($row['room'] ?? ''), 'reason' => $reason,
                ];
                $key = json_encode($issue);
                if (!isset($issueKeys[$key])) {
                    $issueKeys[$key] = true;
                    $issues[] = $issue;
                }
                continue;
            }
            $scope = $group !== null ? 'g' . (int) $group['id'] : 't' . $teacherId;
            $key = $scope . '|' . self::fold($code);
            $meta[$key] ??= ['scope' => $scope, 'group' => $group, 'code' => $code, 'name' => $name !== '' ? $name : $code];
            for ($period = $from; $period <= $to; $period++) {
                $cells[$key][$day - 1][$period][$teacherId] ??= [
                    'id' => $teacherId, 'name' => (string) ($row['teacher_name'] ?? ''),
                    'room' => trim((string) ($row['room'] ?? '')), 'building' => trim((string) ($row['building'] ?? '')),
                ];
            }
        }
        $runs = [];
        foreach ($cells as $key => $days) {
            foreach ($days as $day => $periods) {
                ksort($periods);
                $open = null;
                foreach ($periods as $period => $teachers) {
                    ksort($teachers);
                    $signature = implode(',', array_map(static fn (array $t): string => $t['id'] . ':' . self::fold($t['room']), $teachers));
                    if ($open !== null && $open['to'] === $period - 1 && $open['signature'] === $signature) {
                        $open['to'] = $period;
                        continue;
                    }
                    if ($open !== null) {
                        $runs[] = $open;
                    }
                    // ครูที่จับคู่ได้มาก่อน คาบจึงมีครูหลักเสมอเมื่อมีอย่างน้อยหนึ่งคน
                    $list = array_values($teachers);
                    usort($list, static fn (array $a, array $b): int => [$a['id'] === 0, $a['id']] <=> [$b['id'] === 0, $b['id']]);
                    $open = $meta[$key] + [
                        'group_id' => $meta[$key]['group'] !== null ? (int) $meta[$key]['group']['id'] : null,
                        'day' => $day, 'from' => $period, 'to' => $period, 'teachers' => $list, 'signature' => $signature,
                    ];
                }
                $runs[] = $open;
            }
        }
        usort($runs, static fn (array $a, array $b): int => [$a['scope'], $a['day'], $a['from'], $a['code']] <=> [$b['scope'], $b['day'], $b['from'], $b['code']]);
        return $runs;
    }

    /** เติม subject_id และ room_id ให้ทุกคาบ วิชาหรือห้องที่ยังไม่มีในระบบจะเพิ่มให้ */
    private static function attachSubjects(int $schoolId, int $termId, string $termKey, array &$runs): void
    {
        $pdo = Database::pdo();
        $rooms = [];
        $roomRows = $pdo->prepare('SELECT id, code FROM rooms WHERE school_id = :school_id ORDER BY id DESC');
        $roomRows->execute(['school_id' => $schoolId]);
        foreach ($roomRows->fetchAll() as $room) {
            $rooms[self::fold((string) $room['code'])] = (int) $room['id'];
        }
        $groupPlanName = 'แผนจาก RVC-ONE ' . $termKey;
        $loosePlanName = 'วิชาที่ไม่มีกลุ่มเรียนจาก RVC-ONE ' . $termKey;
        $own = [];
        $planOf = [];
        $hours = [];
        foreach ($runs as &$run) {
            foreach ($run['teachers'] as &$teacher) {
                $code = mb_substr($teacher['room'], 0, 32);
                $teacher['room_id'] = $code === '' ? null : ($rooms[self::fold($code)] ??= self::addRoom($schoolId, $code, $teacher['building']));
            }
            unset($teacher);
            if ($run['group_id'] === null) {
                $run['plan_id'] = $own[$loosePlanName] ??= self::ensurePlan($schoolId, $termId, $loosePlanName);
            } else {
                $planId = $planOf[$run['group_id']] ??= (int) ($run['group']['plan_id'] ?? 0);
                if ($planId === 0) {
                    // แผนแยกรายกลุ่ม ไม่เช่นนั้นวิชาของกลุ่มอื่นจะขึ้นว่ายังลงไม่ครบ และ AI จะลงวิชาผิดกลุ่ม
                    $label = trim((string) ($run['group']['rms_group_code'] ?? '') . ' ' . (string) $run['group']['name']);
                    $planId = self::ensurePlan($schoolId, $termId, mb_substr($groupPlanName . ' · ' . $label, 0, 255));
                    $planOf[$run['group_id']] = $planId;
                    $pdo->prepare('UPDATE student_groups SET plan_id = :plan_id WHERE id = :id AND school_id = :school_id')
                        ->execute(['plan_id' => $planId, 'id' => $run['group_id'], 'school_id' => $schoolId]);
                }
                $run['plan_id'] = $planId;
            }
            $key = $run['plan_id'] . '|' . self::fold($run['code']);
            $hours[$key][$run['scope']] = ($hours[$key][$run['scope']] ?? 0) + $run['to'] - $run['from'] + 1;
        }
        unset($run);
        $planIds = array_values(array_unique(array_column($runs, 'plan_id')));
        if ($planIds === []) {
            return;
        }
        $marks = implode(',', array_fill(0, count($planIds), '?'));
        $names = $pdo->prepare("SELECT id FROM study_plans WHERE id IN ($marks) AND (name = ? OR name LIKE ?)");
        $names->execute([...$planIds, $loosePlanName, $groupPlanName . '%']);
        $ownIds = array_map('intval', $names->fetchAll(PDO::FETCH_COLUMN));
        $find = $pdo->prepare("SELECT id, plan_id, code, theory, practice FROM subjects WHERE plan_id IN ($marks)");
        $find->execute($planIds);
        $subjects = [];
        foreach ($find->fetchAll() as $subject) {
            $subjects[$subject['plan_id'] . '|' . self::fold((string) $subject['code'])] = $subject;
        }
        $done = [];
        foreach ($runs as &$run) {
            $key = $run['plan_id'] . '|' . self::fold($run['code']);
            $need = min(255, max($hours[$key]));
            if (!isset($subjects[$key])) {
                $pdo->prepare(
                    'INSERT INTO subjects (school_id, plan_id, code, name, theory, practice, extra, sort_order, teacher_id, room_id)
                     VALUES (:school_id, :plan_id, :code, :name, :theory, 0, 0, 0, :teacher_id, :room_id)'
                )->execute([
                    'school_id' => $schoolId, 'plan_id' => $run['plan_id'], 'code' => $run['code'], 'name' => mb_substr($run['name'], 0, 255), 'theory' => $need,
                    // วิชาที่ไม่มีกลุ่มใช้ร่วมกันหลายครู ครูและห้องจึงอยู่ที่คาบเท่านั้น
                    'teacher_id' => $run['group_id'] === null ? null : ($run['teachers'][0]['id'] ?: null),
                    'room_id' => $run['group_id'] === null ? null : $run['teachers'][0]['room_id'],
                ]);
                $subjects[$key] = ['id' => (int) $pdo->lastInsertId()];
            } elseif (!isset($done[$key]) && in_array($run['plan_id'], $ownIds, true)
                && (int) $subjects[$key]['theory'] + (int) $subjects[$key]['practice'] !== $need) {
                // แผนที่สร้างจากตาราง: ชั่วโมงของวิชาตามคาบที่ RVC-ONE ส่งมา
                $pdo->prepare('UPDATE subjects SET theory = :theory, practice = 0 WHERE id = :id')->execute(['theory' => $need, 'id' => (int) $subjects[$key]['id']]);
            }
            $done[$key] = true;
            $run['subject_id'] = (int) $subjects[$key]['id'];
        }
        unset($run);
    }

    /** null = ลงได้, 'existing' = มีคาบเดียวกันที่จัดในระบบแล้ว, อื่น ๆ = เหตุผลที่ลงไม่ได้ */
    private static function clash(array $run, array $taken): ?string
    {
        $same = 0;
        for ($period = $run['from']; $period <= $run['to']; $period++) {
            $entry = $taken[$period] ?? null;
            if ($entry === null) {
                continue;
            }
            if ($entry['source'] === 'rvc') {
                return 'ชนกับ ' . $entry['code'] . ' ' . $entry['name'] . ' ของกลุ่มเดียวกันใน RVC-ONE ที่คาบ ' . $period;
            }
            if (self::fold((string) $entry['code']) !== self::fold($run['code'])) {
                return 'ชนกับ ' . $entry['code'] . ' ' . $entry['name'] . ' ที่จัดไว้ในระบบ ที่คาบ ' . $period;
            }
            $teacherId = (int) ($entry['teacher_id'] ?? $entry['subject_teacher_id'] ?? 0);
            if (array_column($run['teachers'], 'id') !== [$teacherId]) {
                return 'มีคาบวิชานี้ที่จัดไว้ในระบบแล้ว แต่ครูไม่ตรงกับ RVC-ONE (ในระบบ: ' . ((string) ($entry['teacher_name'] ?? '') ?: 'ยังไม่ระบุครู') . ')';
            }
            $same++;
        }
        if ($same === 0) {
            return null;
        }
        return $same === $run['to'] - $run['from'] + 1 ? 'existing' : 'มีคาบวิชานี้ที่จัดไว้ในระบบแล้ว แต่ช่วงคาบไม่ตรงกับ RVC-ONE';
    }

    private static function save(int $schoolId, int $termId, array $run, ?int $entryId): void
    {
        $pdo = Database::pdo();
        $main = $run['teachers'][0];
        $values = ['subject_id' => $run['subject_id'], 'teacher_id' => $main['id'] ?: null, 'room_id' => $main['room_id'], 'school_id' => $schoolId];
        if ($entryId === null) {
            $pdo->prepare(
                'INSERT INTO timetable_entries (school_id, group_id, term_id, subject_id, teacher_id, room_id, day_index, start_period, length_periods, is_manual, source)
                 VALUES (:school_id, :group_id, :term_id, :subject_id, :teacher_id, :room_id, :day_index, :start_period, :length_periods, 1, \'rvc\')'
            )->execute($values + [
                'group_id' => $run['group_id'], 'term_id' => $termId, 'day_index' => $run['day'],
                'start_period' => $run['from'], 'length_periods' => $run['to'] - $run['from'] + 1,
            ]);
            $entryId = (int) $pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE timetable_entries SET subject_id = :subject_id, teacher_id = :teacher_id, room_id = :room_id WHERE id = :id AND school_id = :school_id')
                ->execute($values + ['id' => $entryId]);
            $pdo->prepare('DELETE FROM timetable_entry_teachers WHERE entry_id = :id')->execute(['id' => $entryId]);
        }
        $extra = $pdo->prepare('INSERT INTO timetable_entry_teachers (entry_id, teacher_id, room_id) VALUES (:entry_id, :teacher_id, :room_id)');
        foreach (array_slice($run['teachers'], 1) as $teacher) {
            if ($teacher['id'] > 0) {
                $extra->execute(['entry_id' => $entryId, 'teacher_id' => $teacher['id'], 'room_id' => $teacher['room_id']]);
            }
        }
    }

    private static function differs(array $run, array $entry): bool
    {
        $extras = [];
        foreach (array_slice($run['teachers'], 1) as $teacher) {
            if ($teacher['id'] > 0) {
                $extras[] = $teacher['id'] . ':' . (int) $teacher['room_id'];
            }
        }
        return (int) $entry['subject_id'] !== $run['subject_id']
            || (int) ($entry['teacher_id'] ?? 0) !== $run['teachers'][0]['id']
            || (int) ($entry['room_id'] ?? 0) !== (int) $run['teachers'][0]['room_id']
            || (string) ($entry['extras'] ?? '') !== implode(',', $extras);
    }

    private static function issue(array $run, string $reason): array
    {
        return [
            'day' => self::WEEK[$run['day']], 'from' => $run['from'], 'to' => $run['to'], 'code' => $run['code'], 'name' => $run['name'],
            'group' => $run['group'] !== null ? (string) $run['group']['name'] : '', 'group_id' => $run['group_id'],
            'teacher' => implode(', ', array_filter(array_column($run['teachers'], 'name'))),
            'room' => implode(', ', array_unique(array_filter(array_column($run['teachers'], 'room')))),
            'reason' => $reason,
        ];
    }

    private static function entryScope(array $entry): string
    {
        return $entry['group_id'] !== null ? 'g' . (int) $entry['group_id'] : 't' . (int) $entry['teacher_id'];
    }

    private static function slot(string $scope, string $code, int $day, int $from, int $length): string
    {
        return $scope . '|' . self::fold($code) . '|' . $day . '|' . $from . '|' . $length;
    }

    /** เทียบรหัสแบบเดียวกับฐานข้อมูล ที่ไม่แยกตัวพิมพ์เล็กใหญ่ */
    private static function fold(string $text): string
    {
        return mb_strtolower(trim($text));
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

    private static function addRoom(int $schoolId, string $code, string $building): int
    {
        $pdo = Database::pdo();
        $buildingId = null;
        if ($building !== '') {
            $find = $pdo->prepare('SELECT id FROM buildings WHERE school_id = :school_id AND name = :name LIMIT 1');
            $find->execute(['school_id' => $schoolId, 'name' => $building]);
            $buildingId = (int) $find->fetchColumn() ?: null;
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
}
