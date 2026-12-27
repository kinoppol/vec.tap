<?php
declare(strict_types=1);

/**
 * สร้างกลุ่มเรียนของภาคเรียนจากข้อมูล RVC-ONE ก่อนลงกระดานทุกครั้ง
 * รหัสกลุ่มมาจากตารางสอน (oa_teaching) ครูที่ปรึกษา (oa_advising) และกลุ่มของนักเรียน (students.oa_group_term)
 * เพิ่มเฉพาะรหัสที่ยังไม่มี ไม่เปลี่ยนชื่อและไม่ลบกลุ่มเดิม กลุ่มที่เพิ่มเองซึ่งไม่มีรหัสไม่ถูกแตะ
 */
final class RvcGroups
{
    /** รัน migration 026 แล้วหรือยัง */
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Database::pdo()->query("SHOW COLUMNS FROM students LIKE 'oa_group_term'")->fetch() !== false;
    }

    /** เก็บกลุ่มเรียนของนักเรียนจาก timetable.class_group ไม่ทำอะไรถ้า RVC-ONE ไม่ส่ง timetable มา */
    public static function capture(int $schoolId, array $oaUser): void
    {
        $timetable = $oaUser['timetable'] ?? null;
        if (!is_array($timetable) || !self::ready()) {
            return;
        }
        $group = is_array($timetable['class_group'] ?? null) ? $timetable['class_group'] : [];
        $text = static fn (string $key, int $max): ?string => is_scalar($group[$key] ?? null) && trim((string) $group[$key]) !== '' ? mb_substr(trim((string) $group[$key]), 0, $max) : null;
        $termKey = RvcTimetable::termKey($timetable['semester'] ?? null, $timetable['academic_year'] ?? null);
        $code = $termKey !== null ? $text('code', 32) : null;
        Database::pdo()->prepare(
            'UPDATE students SET group_code = :code, group_name = :name, group_abbr = :abbr, grade_name = :grade, oa_group_term = :term_key
             WHERE school_id = :school_id AND oa_user_id = :oa_user_id'
        )->execute([
            'code' => $code, 'name' => $text('name', 150), 'abbr' => $text('abbr', 100), 'grade' => $text('grade', 100),
            'term_key' => $code !== null ? $termKey : null, 'school_id' => $schoolId, 'oa_user_id' => (int) $oaUser['id'],
        ]);
    }

    /** @return int จำนวนกลุ่มที่เพิ่ม */
    public static function sync(int $schoolId, int $termId, string $termKey): int
    {
        $pdo = Database::pdo();
        $students = self::ready();
        $params = ['school_id' => $schoolId, 'term_key' => $termKey];
        $found = [];
        $sources = [
            'SELECT group_code AS code, MAX(group_name) AS name, NULL AS grade FROM oa_teaching WHERE school_id = :school_id AND term_key = :term_key AND group_code IS NOT NULL GROUP BY group_code',
            'SELECT group_code AS code, MAX(group_name) AS name, MAX(grade) AS grade FROM oa_advising WHERE school_id = :school_id AND term_key = :term_key GROUP BY group_code',
        ];
        if ($students) {
            $sources[] = "SELECT group_code AS code, MAX(COALESCE(group_abbr, group_name)) AS name, MAX(grade_name) AS grade FROM students
                 WHERE school_id = :school_id AND oa_group_term = :term_key AND oa_status = 'active' AND group_code IS NOT NULL GROUP BY group_code";
        }
        foreach ($sources as $sql) {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            foreach ($statement->fetchAll() as $row) {
                $code = trim((string) $row['code']);
                if ($code === '') {
                    continue;
                }
                $found['c' . $code] ??= ['code' => $code, 'name' => '', 'grade' => ''];
                foreach (['name', 'grade'] as $key) {
                    if ($found['c' . $code][$key] === '') {
                        $found['c' . $code][$key] = trim((string) ($row[$key] ?? ''));
                    }
                }
            }
        }

        $statement = $pdo->prepare('SELECT name, rms_group_code FROM student_groups WHERE school_id = :school_id AND term_id = :term_id');
        $statement->execute(['school_id' => $schoolId, 'term_id' => $termId]);
        $names = [];
        $manual = [];
        foreach ($statement->fetchAll() as $row) {
            $code = trim((string) ($row['rms_group_code'] ?? ''));
            unset($found['c' . $code]);
            $base = PrintSheet::groupName((string) $row['name']);
            $names[$base] = ($names[$base] ?? 0) + 1;
            if ($code === '') {
                $manual[trim((string) $row['name'])] = true;
            }
        }
        // กลุ่มที่เพิ่มเองชื่อเดียวกันใช้กลุ่มนั้น (RvcBoard::groupFinder จับคู่ให้) ไม่สร้างซ้ำ
        $found = array_filter($found, static fn (array $group): bool => !isset($manual[$group['name']]));
        foreach ($found as $group) {
            $names[$group['name']] = ($names[$group['name']] ?? 0) + 1;
        }
        $insert = $pdo->prepare(
            'INSERT INTO student_groups (school_id, term_id, name, level, student_count, rms_group_code) VALUES (:school_id, :term_id, :name, :level, 0, :code)'
        );
        foreach ($found as $group) {
            $name = $group['name'] !== '' ? $group['name'] : $group['code'];
            // ชื่อย่อซ้ำกันได้หลายรุ่น แยกด้วยปีที่เข้าเรียนซึ่งเป็นสองหลักแรกของรหัส
            if ($group['name'] !== '' && $names[$group['name']] > 1 && preg_match('/^\d{2}/', $group['code'], $match) === 1) {
                $name .= ' · รุ่น ' . $match[0];
            }
            $insert->execute(['school_id' => $schoolId, 'term_id' => $termId, 'name' => $name, 'level' => self::level($group), 'code' => $group['code']]);
        }

        $pdo->prepare(
            'UPDATE student_groups g JOIN (
                SELECT a.group_code, MIN(t.id) AS teacher_id FROM oa_advising a JOIN teachers t ON t.school_id = a.school_id AND t.oa_user_id = a.oa_user_id
                WHERE a.school_id = :school_id AND a.term_key = :term_key GROUP BY a.group_code
             ) a ON a.group_code = g.rms_group_code
             SET g.advisor_id = a.teacher_id
             WHERE g.school_id = :group_school AND g.term_id = :term_id AND g.advisor_id IS NULL'
        )->execute($params + ['group_school' => $schoolId, 'term_id' => $termId]);
        if ($students) {
            // นักเรียนหนึ่งคนอยู่กลุ่มเดียว (กลุ่มล่าสุด) จึงนับได้เฉพาะภาคเรียนปัจจุบัน กลุ่มที่ไม่มีข้อมูลนักเรียนคงจำนวนเดิม
            $pdo->prepare(
                "UPDATE student_groups g JOIN terms t ON t.id = g.term_id AND t.is_current = 1 JOIN (
                    SELECT group_code, COUNT(*) AS students FROM students
                    WHERE school_id = :school_id AND oa_group_term IS NOT NULL AND oa_status = 'active' AND group_code IS NOT NULL GROUP BY group_code
                 ) s ON s.group_code = g.rms_group_code
                 SET g.student_count = s.students
                 WHERE g.school_id = :group_school AND g.term_id = :term_id"
            )->execute(['school_id' => $schoolId, 'group_school' => $schoolId, 'term_id' => $termId]);
        }
        return count($found);
    }

    /** ระดับจากชื่อชั้นก่อน แล้วรหัสกลุ่มหลักที่ 3 (2 = ปวช. 3 = ปวส.) แล้วอักษรย่อ */
    private static function level(array $group): string
    {
        return match (true) {
            preg_match('/^(ทล|บธ|ศ|วท)\.?\s*บ/u', $group['name']) === 1, str_contains($group['grade'], 'ปริญญาตรี') => 'ป.ตรี',
            str_contains($group['grade'], 'ชั้นสูง'), str_contains($group['grade'], 'ปวส') => 'ปวส.',
            str_contains($group['grade'], 'ประกาศนียบัตรวิชาชีพ'), str_contains($group['grade'], 'ปวช') => 'ปวช.',
            preg_match('/^\d{2}2/', $group['code']) === 1 => 'ปวช.',
            preg_match('/^\d{2}3/', $group['code']) === 1 => 'ปวส.',
            str_starts_with($group['name'], 'ช') => 'ปวช.',
            str_starts_with($group['name'], 'ส') => 'ปวส.',
            default => '',
        };
    }
}
