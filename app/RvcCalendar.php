<?php
declare(strict_types=1);

/**
 * วันเปิด–ปิดภาคเรียนและวันหยุด จาก RVC-ONE /api/rms.php (res=reference, table=semester และ holiday) ต้องได้สิทธิ์ rms.reference
 * ตารางเล็ก จึงดึงทั้งหมดทุกรอบ ไม่ใช้ since
 */
final class RvcCalendar
{
    private const MAX_PAGES = 50;

    /** รันต่อจากการซิงค์ผู้ใช้ ไม่โยนข้อผิดพลาดออกไป $fetch ใช้แทน RvcOne::rms() ในการทดสอบ */
    public static function auto(int $schoolId, ?callable $fetch = null): string
    {
        $state = UserSync::state($schoolId);
        if ($state === null || !array_key_exists('calendar_ok', $state)) {
            return 'ปฏิทินภาคเรียน: ต้องปรับปรุงฐานข้อมูลก่อน';
        }
        $fetch ??= static fn (array $params, int $timeout): array => RvcOne::rms($params, $timeout);
        $pdo = Database::pdo();
        $ok = false;
        try {
            $semesters = self::table($fetch, 'semester');
            $holidays = self::table($fetch, 'holiday');
            $pdo->beginTransaction();
            $message = 'ปฏิทินภาคเรียน ' . self::storeTerms($schoolId, $semesters) . ' · ' . self::storeHolidays($schoolId, $holidays);
            $pdo->commit();
            $ok = true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!$exception instanceof RuntimeException || $exception instanceof PDOException) {
                app_log('RvcCalendar ' . $exception::class . ' ' . $exception->getMessage());
                $message = 'ปฏิทินภาคเรียน: บันทึกไม่สำเร็จ';
            } else {
                $message = 'ปฏิทินภาคเรียน: ' . $exception->getMessage();
            }
        }
        $pdo->prepare('UPDATE oa_sync_state SET calendar_finished_at = NOW(), calendar_ok = :ok, calendar_message = :message WHERE school_id = :school_id')
            ->execute(['ok' => $ok ? 1 : 0, 'message' => $message, 'school_id' => $schoolId]);
        return $message;
    }

    /** @return list<array> */
    private static function table(callable $fetch, string $table): array
    {
        $rows = [];
        $cursor = '';
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            // หน้าแรก RVC-ONE อาจดึงจาก RMS ใหม่ก่อนตอบ
            $body = UserSync::page($fetch, $cursor !== '' ? ['res' => 'reference', 'cursor' => $cursor] : ['res' => 'reference', 'table' => $table], $page === 0 ? 300 : 120);
            if (($body['ok'] ?? false) !== true) {
                throw new RuntimeException(match ($body['error'] ?? '') {
                    'scope_not_allowed' => 'RVC-ONE ยังไม่ได้เปิดสิทธิ์ «ข้อมูลอ้างอิงการเรียน» (rms.reference) ให้แอปนี้',
                    'bad_table', 'bad_res' => 'RVC-ONE บนเซิร์ฟเวอร์ยังเป็นรุ่นที่ไม่มีปฏิทินภาคเรียน ต้องอัปเดตก่อน',
                    default => RvcOne::errorMessage((string) ($body['error'] ?? 'unknown')),
                });
            }
            foreach (is_array($body['data'] ?? null) ? $body['data'] : [] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            if (empty($body['has_more'])) {
                return $rows;
            }
            $cursor = (string) ($body['next_cursor'] ?? '');
            if ($cursor === '') {
                break;
            }
        }
        throw new RuntimeException('RVC-ONE ส่งข้อมูลมาไม่ครบทุกหน้า');
    }

    private static function storeTerms(int $schoolId, array $rows): string
    {
        $pdo = Database::pdo();
        $select = $pdo->prepare('SELECT * FROM terms WHERE school_id = :school_id');
        $select->execute(['school_id' => $schoolId]);
        $terms = [];
        foreach ($select->fetchAll() as $term) {
            $terms[(string) RvcTimetable::termKeyFor($term)] ??= $term;
        }
        $closed = $pdo->prepare('SELECT 1 FROM claim_periods WHERE school_id = :school_id AND term_id = :term_id AND closed_at IS NOT NULL LIMIT 1');
        $update = $pdo->prepare("UPDATE terms SET start_date = :start, end_date = :end, dates_source = 'rvc' WHERE id = :id AND school_id = :school_id");
        $saved = 0;
        $notes = [];
        foreach ($rows as $row) {
            $key = RvcTimetable::termKey($row['Semester'] ?? null, $row['AcademicYear'] ?? null);
            $start = self::date($row['semesterStart'] ?? null);
            $end = self::date($row['semesterEnd'] ?? null);
            if ($key === null || $start === null || $end === null || $end < $start) {
                continue;
            }
            $term = $terms[$key] ?? null;
            if ($term === null) {
                $notes[] = "ยังไม่มีภาคเรียน {$key} ในระบบ";
                continue;
            }
            // เลขสัปดาห์ของงวดเบิกนับจากวันเปิด ถ้าปิดงวดไปแล้วจึงไม่ขยับให้เอง
            if (!empty($term['start_date']) && Overload::monday((string) $term['start_date'], 1) !== Overload::monday($start, 1)) {
                $closed->execute(['school_id' => $schoolId, 'term_id' => (int) $term['id']]);
                if ($closed->fetchColumn()) {
                    $notes[] = "ภาคเรียน {$key} ไม่ได้เปลี่ยนวันเปิดเป็น " . Overload::shortDate($start) . ' เพราะมีงวดเบิกค่าสอนที่ปิดแล้ว';
                    continue;
                }
            }
            $update->execute(['start' => $start, 'end' => $end, 'id' => (int) $term['id'], 'school_id' => $schoolId]);
            $saved++;
        }
        return "{$saved} ภาคเรียน" . ($notes !== [] ? ' (' . implode(', ', $notes) . ')' : '');
    }

    private static function storeHolidays(int $schoolId, array $rows): string
    {
        $pdo = Database::pdo();
        $names = [];
        foreach ($rows as $row) {
            $date = self::date($row['holidayDate'] ?? null);
            if ($date !== null) {
                $names[$date] = mb_substr(trim((string) ($row['holidayName'] ?? '')), 0, 255) ?: 'วันหยุด';
            }
        }
        // คำตอบว่างอาจเป็นเพราะ RVC-ONE ยังไม่เคยดึงจาก RMS จึงไม่ลบของเดิม
        if ($names === []) {
            return 'ไม่มีวันหยุดส่งมา';
        }
        $term = $pdo->prepare('SELECT id FROM terms WHERE school_id = :school_id AND start_date <= :date AND end_date >= :date2 ORDER BY dates_source = \'rvc\' DESC, id LIMIT 1');
        $drop = $pdo->prepare('DELETE FROM holidays WHERE school_id = :school_id AND holiday_date = :date');
        $insert = $pdo->prepare("INSERT INTO holidays (school_id, term_id, holiday_date, name, source) VALUES (:school_id, :term_id, :date, :name, 'rvc')");
        $saved = 0;
        $outside = 0;
        foreach ($names as $date => $name) {
            $term->execute(['school_id' => $schoolId, 'date' => $date, 'date2' => $date]);
            $termId = (int) $term->fetchColumn();
            if ($termId === 0) {
                $outside++;
                continue;
            }
            $drop->execute(['school_id' => $schoolId, 'date' => $date]);
            $insert->execute(['school_id' => $schoolId, 'term_id' => $termId, 'date' => $date, 'name' => $name]);
            $saved++;
        }
        // วันหยุดที่ RVC-ONE ยกเลิก
        $select = $pdo->prepare("SELECT id, holiday_date FROM holidays WHERE school_id = :school_id AND source = 'rvc'");
        $select->execute(['school_id' => $schoolId]);
        $delete = $pdo->prepare('DELETE FROM holidays WHERE id = :id');
        $removed = 0;
        foreach ($select->fetchAll() as $row) {
            if (!isset($names[$row['holiday_date']])) {
                $delete->execute(['id' => (int) $row['id']]);
                $removed++;
            }
        }
        return "วันหยุด {$saved} วัน" . ($removed > 0 ? " นำออก {$removed}" : '') . ($outside > 0 ? " อยู่นอกภาคเรียน {$outside}" : '');
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $value : null;
    }
}
