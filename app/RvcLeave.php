<?php
declare(strict_types=1);

/**
 * ประวัติการลาและการไปราชการ จาก RVC-ONE /api/rms.php (res=people_late)
 * ต้องได้สิทธิ์ rms.people_late ชื่อประเภทการลามาจาก res=lookups (สิทธิ์ rms.lookups) ถ้าไม่ได้ใช้ชื่อตาม RMS ด้านล่าง
 * ไม่เก็บเหตุผลการลา (detail1/detail2) เพราะอาจเป็นข้อมูลสุขภาพ
 */
final class RvcLeave
{
    private const PAGE_LIMIT = 1000;
    private const MAX_PAGES = 1000;
    private const TYPES = [1 => 'ลาป่วย', 2 => 'ลากิจส่วนตัว', 3 => 'ลาคลอดบุตร', 4 => 'ไปราชการ', 5 => 'มาสาย', 6 => 'มาครึ่งวัน'];

    /**
     * รันต่อจากการซิงค์ผู้ใช้ ไม่โยนข้อผิดพลาดออกไป การซิงค์ผู้ใช้จึงไม่ล้มตามเรื่องการลา
     * $fetch ใช้แทนการเรียก API จริงในการทดสอบ แบบเดียวกับ RvcOne::rms()
     */
    public static function auto(int $schoolId, bool $full, ?callable $fetch = null): string
    {
        $state = UserSync::state($schoolId);
        if ($state === null || !array_key_exists('leave_since', $state)) {
            return 'การลา/ไปราชการ: ต้องปรับปรุงฐานข้อมูลก่อน';
        }
        $fetch ??= static fn (array $params, int $timeout): array => RvcOne::rms($params, $timeout);
        $since = $full ? null : ($state['leave_since'] ?? null);
        $ok = false;
        $next = $state['leave_since'] ?? null;
        try {
            [$next, $saved, $removed] = self::pull($schoolId, $since, $fetch);
            $ok = true;
            $message = sprintf('การลา/ไปราชการ บันทึก %d นำออก %d รายการ', $saved, $removed);
        } catch (Throwable $exception) {
            if (!$exception instanceof RuntimeException || $exception instanceof PDOException) {
                app_log('RvcLeave ' . $exception::class . ' ' . $exception->getMessage());
                $message = 'การลา/ไปราชการ: บันทึกไม่สำเร็จ';
            } else {
                $message = 'การลา/ไปราชการ: ' . $exception->getMessage();
            }
        }
        Database::pdo()->prepare(
            'UPDATE oa_sync_state SET leave_since = :since, leave_finished_at = NOW(), leave_ok = :ok, leave_message = :message WHERE school_id = :school_id'
        )->execute(['since' => $next, 'ok' => $ok ? 1 : 0, 'message' => $message, 'school_id' => $schoolId]);
        return $message;
    }

    /** @return array{0: string, 1: int, 2: int} server_time, จำนวนที่บันทึก, จำนวนที่นำออก */
    private static function pull(int $schoolId, ?string $since, callable $fetch): array
    {
        $types = null;
        $run = date('Y-m-d H:i:s');
        $serverTime = '';
        $cursor = null;
        $restarted = false;
        $saved = 0;
        $removed = 0;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $body = UserSync::page($fetch, ['res' => 'people_late', 'limit' => self::PAGE_LIMIT] + ($cursor !== null ? ['cursor' => $cursor] : ['since' => $since ?? '']), 120);
            if (($body['error'] ?? '') === 'bad_cursor' && !$restarted) {
                $restarted = true;
                $cursor = null;
                $serverTime = '';
                continue;
            }
            if (($body['ok'] ?? false) !== true) {
                throw new RuntimeException(RvcOne::errorMessage((string) ($body['error'] ?? 'unknown')));
            }
            if ($serverTime === '') {
                $serverTime = (string) ($body['server_time'] ?? '');
                if ($serverTime === '') {
                    throw new RuntimeException('RVC-ONE ไม่ส่ง server_time มา');
                }
            }
            $types ??= self::types($fetch);
            $gone = array_column(is_array($body['removed'] ?? null) ? $body['removed'] : [], 'people_late_id');
            [$pageSaved, $pageRemoved] = self::store($schoolId, is_array($body['data'] ?? null) ? $body['data'] : [], $gone, $types, $run);
            $saved += $pageSaved;
            $removed += $pageRemoved;
            if (empty($body['has_more'])) {
                if ($since === null && $saved > 0) {
                    // ดึงทั้งหมด: รายการที่ RMS ไม่มีแล้วเอาออก ยกเว้นของผู้ที่พ้นสภาพ ซึ่ง RVC-ONE ไม่ส่งมาตั้งแต่ต้น
                    $sweep = Database::pdo()->prepare(
                        'DELETE l FROM oa_leaves l JOIN teachers t ON t.school_id = l.school_id AND t.rms_people_id = l.people_id AND t.is_active = 1
                         WHERE l.school_id = :school_id AND l.synced_at < :run'
                    );
                    $sweep->execute(['school_id' => $schoolId, 'run' => $run]);
                    $removed += $sweep->rowCount();
                }
                return [$serverTime, $saved, $removed];
            }
            $cursor = (string) ($body['next_cursor'] ?? '');
            if ($cursor === '') {
                break;
            }
        }
        throw new RuntimeException('RVC-ONE แจ้งว่ายังมีหน้าถัดไปแต่ไม่ส่ง next_cursor มา');
    }

    /** @return array<int, string> */
    private static function types(callable $fetch): array
    {
        $types = self::TYPES;
        $body = UserSync::page($fetch, ['res' => 'lookups'], 120);
        foreach (($body['ok'] ?? false) === true && is_array($body['data']['rar'] ?? null) ? $body['data']['rar'] : [] as $row) {
            if ((int) ($row['rar_id'] ?? 0) > 0 && trim((string) ($row['rar_name'] ?? '')) !== '') {
                $types[(int) $row['rar_id']] = mb_substr(trim((string) $row['rar_name']), 0, 100);
            }
        }
        return $types;
    }

    /** @return array{0: int, 1: int} */
    private static function store(int $schoolId, array $rows, array $gone, array $types, string $run): array
    {
        $pdo = Database::pdo();
        $upsert = $pdo->prepare(
            'INSERT INTO oa_leaves (school_id, people_late_id, people_id, type_id, type_name, start_date, end_date, days, synced_at)
             VALUES (:school_id, :id, :people_id, :type_id, :type_name, :start_date, :end_date, :days, :run)
             ON DUPLICATE KEY UPDATE people_id = VALUES(people_id), type_id = VALUES(type_id), type_name = VALUES(type_name),
                start_date = VALUES(start_date), end_date = VALUES(end_date), days = VALUES(days), synced_at = VALUES(synced_at)'
        );
        $delete = $pdo->prepare('DELETE FROM oa_leaves WHERE school_id = :school_id AND people_late_id = :id');
        $saved = 0;
        $removed = 0;
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $id = is_array($row) ? (int) ($row['people_late_id'] ?? 0) : 0;
                if ($id <= 0) {
                    continue;
                }
                $type = $types[(int) ($row['rar_id'] ?? 0)] ?? 'ประเภท ' . (int) ($row['rar_id'] ?? 0);
                $start = self::date($row['startdate'] ?? null);
                $people = preg_replace('/\D/', '', (string) ($row['people_id'] ?? '')) ?? '';
                // มาสายและมาครึ่งวันไม่ใช่การลาหรือไปราชการ รายการที่ RMS แก้เป็นประเภทนี้จึงเอาออกด้วย
                if ($start === null || strlen($people) !== 13 || str_starts_with($type, 'มา')) {
                    $gone[] = $id;
                    continue;
                }
                $upsert->execute([
                    'school_id' => $schoolId, 'id' => $id, 'people_id' => $people, 'type_id' => (int) $row['rar_id'], 'type_name' => $type,
                    'start_date' => $start, 'end_date' => max($start, self::date($row['enddate'] ?? null) ?? $start),
                    'days' => max(0, min(9999, (float) ($row['sumdays'] ?? 0))), 'run' => $run,
                ]);
                $saved++;
            }
            foreach ($gone as $id) {
                $delete->execute(['school_id' => $schoolId, 'id' => (int) $id]);
                $removed += $delete->rowCount();
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        return [$saved, $removed];
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $match) !== 1 || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }
        return $match[0];
    }

    /** ปีงบประมาณ (พ.ศ.) ของวันที่ เริ่ม 1 ตุลาคม */
    public static function fiscalYear(string $date): int
    {
        $time = strtotime($date) ?: time();
        return (int) date('Y', $time) + 543 + ((int) date('n', $time) >= 10 ? 1 : 0);
    }

    /** @return list<int> */
    public static function years(int $schoolId): array
    {
        $statement = Database::pdo()->prepare('SELECT DISTINCT YEAR(start_date) + 543 + (MONTH(start_date) >= 10) AS y FROM oa_leaves WHERE school_id = :school_id ORDER BY y DESC');
        $statement->execute(['school_id' => $schoolId]);
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * ประวัติในปีงบประมาณ รวมรายคน $teacherId > 0 = เฉพาะคนนั้น
     * @return list<array{name: string, dept: string, totals: array<string, array{times: int, days: float}>, items: list<array>}>
     */
    public static function people(int $schoolId, int $year, int $teacherId = 0, string $query = ''): array
    {
        $sql = 'SELECT t.id AS teacher_id, t.name, t.dept, l.type_name, l.start_date, l.end_date, l.days
                FROM oa_leaves l
                JOIN teachers t ON t.school_id = l.school_id AND t.rms_people_id = l.people_id
                WHERE l.school_id = :school_id AND l.start_date >= :start AND l.start_date < :end';
        $params = ['school_id' => $schoolId, 'start' => ($year - 544) . '-10-01', 'end' => ($year - 543) . '-10-01'];
        if ($teacherId > 0) {
            $sql .= ' AND t.id = :teacher_id';
            $params['teacher_id'] = $teacherId;
        }
        if ($query !== '') {
            $sql .= ' AND (t.name LIKE :q1 OR t.dept LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . addcslashes($query, '%_\\') . '%';
        }
        $statement = Database::pdo()->prepare($sql . ' ORDER BY t.name, t.id, l.start_date DESC');
        $statement->execute($params);
        $people = [];
        foreach ($statement->fetchAll() as $row) {
            $id = (int) $row['teacher_id'];
            $people[$id] ??= ['name' => (string) $row['name'], 'dept' => (string) $row['dept'], 'totals' => [], 'items' => []];
            $type = (string) $row['type_name'];
            $people[$id]['totals'][$type] ??= ['times' => 0, 'days' => 0.0];
            $people[$id]['totals'][$type]['times']++;
            $people[$id]['totals'][$type]['days'] += (float) $row['days'];
            $people[$id]['items'][] = $row;
        }
        return array_values($people);
    }
}
