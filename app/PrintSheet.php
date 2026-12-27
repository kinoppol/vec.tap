<?php
declare(strict_types=1);

/** ข้อมูลบนหัวกระดาษ ตารางรายวิชา และช่องลงชื่อของหน้า /print (ไม่ต่อฐานข้อมูล) */
final class PrintSheet
{
    /** ชื่อตัวอย่างเดียว ไม่มีคำนำหน้าและนามสกุล */
    public static function firstName(string $name): string
    {
        $plain = UserSync::stripNamePrefix($name);
        return explode(' ', $plain)[0];
    }

    /** ตัดคำต่อท้าย "· รุ่น 68" ที่ระบบเติมเองเพื่อแยกกลุ่มชื่อซ้ำ */
    public static function groupName(string $name): string
    {
        return trim(preg_replace('/\s*·\s*รุ่น\s*\d+/u', '', $name) ?? $name);
    }

    public static function termText(string $label): string
    {
        return trim(preg_replace('/^ภาคเรียน(ที่)?\s*/u', '', $label) ?? $label);
    }

    /** ข้อความในช่องตารางตามแบบของแต่ละชนิด บรรทัดที่ไม่มีข้อมูลไม่แสดง */
    public static function cellLines(string $kind, array $item): array
    {
        $code = trim((string) $item['subject_code']);
        $room = trim((string) $item['room_code']);
        $groups = implode(',', array_filter(array_map([self::class, 'groupName'], explode(', ', (string) $item['group_name']))));
        $teachers = implode(',', array_filter(array_map([self::class, 'firstName'], explode(', ', (string) $item['teacher_name']))));
        $lines = match ($kind) {
            'teacher' => [$room, $groups],
            'room' => [$groups, $teachers],
            default => [$room, $teachers],
        };
        return array_values(array_filter([$code !== '' ? $code : trim((string) $item['subject_name']), ...$lines], static fn (string $line): bool => $line !== ''));
    }

    /**
     * ชั่วโมงต่อสัปดาห์ของแต่ละวิชาต่อหนึ่งกลุ่ม นับจากคาบทั้งภาคเรียน
     * @return array<string, int>
     */
    public static function weeklyHours(array $lessons): array
    {
        $slots = [];
        foreach ($lessons as $lesson) {
            $group = (int) ($lesson['group_id'] ?? 0) > 0 ? 'g' . (int) $lesson['group_id'] : 'n' . trim((string) $lesson['group_name']);
            foreach (self::slots($lesson) as $slot) {
                $slots[self::codeKey($lesson)][$group][$slot] = true;
            }
        }
        return array_map(static fn (array $groups): int => max(array_map('count', $groups)), $slots);
    }

    /**
     * รายวิชาของแผ่นนี้ ช. คือจำนวนคาบบนแผ่น กลุ่มที่เรียนรวมกันนับครั้งเดียว
     * @param array<string, string> $credits หน่วยกิตที่ RVC-ONE ส่งมา แยกตามรหัสวิชา
     * @return list<array{code: string, name: string, t: string, p: string, n: string, h: int, guessed: bool}>
     */
    public static function subjects(array $lessons, array $credits, array $weekly): array
    {
        $found = [];
        foreach ($lessons as $lesson) {
            $key = self::codeKey($lesson);
            $found[$key] ??= ['lesson' => $lesson, 'slots' => []];
            if (!self::hasHours($found[$key]['lesson']) && self::hasHours($lesson)) {
                $found[$key]['lesson'] = $lesson;
            }
            foreach (self::slots($lesson) as $slot) {
                $found[$key]['slots'][$slot] = true;
            }
        }
        ksort($found, SORT_STRING);
        $rows = [];
        foreach ($found as $key => $item) {
            $rows[] = [
                'code' => trim((string) $item['lesson']['subject_code']),
                'name' => trim((string) $item['lesson']['subject_name']),
                'h' => count($item['slots']),
            ] + self::hours($item['lesson'], $credits[$key] ?? '', $weekly[$key] ?? 0);
        }
        return $rows;
    }

    /**
     * ท ป น ของวิชา แผนที่นำเข้าจาก RMS เก็บหน่วยกิตไว้ในช่อง ท และแผนที่สร้างจาก RVC-ONE เก็บชั่วโมงรวมไว้ในช่อง ท
     * วิชาแบบนั้นจึงคำนวณจากหน่วยกิตกับชั่วโมงต่อสัปดาห์ (ทฤษฎี 1 ชม. ปฏิบัติ 2 ชม. ต่อหน่วยกิต)
     */
    private static function hours(array $lesson, string $credit, int $weekly): array
    {
        $row = static fn (string|int $t, string|int $p, string|int $n, bool $guessed = false): array => ['t' => (string) $t, 'p' => (string) $p, 'n' => (string) $n, 'guessed' => $guessed];
        if (preg_match('/^\s*(\d+|\*)\s*-\s*(\d+|\*)\s*-\s*(\d+)\s*$/', $credit, $match) === 1) {
            return $row($match[1], $match[2], $match[3]);
        }
        // PLC, Home Room ไม่ใช่รายวิชาในหลักสูตร
        if (preg_match('/\d{4}/', (string) $lesson['subject_code']) !== 1) {
            return $row('', '', '');
        }
        $fromRvc = is_numeric($credit) ? (int) round((float) $credit) : null;
        if (self::hasHours($lesson)) {
            return $row((int) $lesson['theory'], (int) $lesson['practice'], $fromRvc ?? (int) $lesson['extra']);
        }
        $hoursPlan = preg_match('/^(แผนจาก|วิชาที่ไม่มีกลุ่มเรียนจาก) RVC-ONE/u', (string) ($lesson['plan_name'] ?? '')) === 1;
        $planCredit = isset($lesson['theory']) && !$hoursPlan ? (int) $lesson['theory'] : null;
        $n = $fromRvc ?? $planCredit;
        if (preg_match('/^ฝึก(งาน|อาชีพ|ประสบการณ์)/u', trim((string) $lesson['subject_name'])) === 1) {
            return $row('*', '*', $n ?? '');
        }
        if ($n === null) {
            return $row('', '', '');
        }
        if ($n === 0 || $weekly === $n * 3) {
            return $row(0, $weekly, $n, true);
        }
        $theory = 2 * $n - $weekly;
        $practice = 2 * ($weekly - $n);
        return $theory >= 0 && $practice >= 0 ? $row($theory, $practice, $n, true) : $row('', '', $n);
    }

    private static function hasHours(array $lesson): bool
    {
        return (int) ($lesson['practice'] ?? 0) > 0 || (int) ($lesson['extra'] ?? 0) > 0;
    }

    /** @return list<string> */
    private static function slots(array $lesson): array
    {
        $slots = [];
        for ($i = 0; $i < max(1, (int) $lesson['length_periods']); $i++) {
            $slots[] = (int) $lesson['day_index'] . ':' . ((int) $lesson['start_period'] + $i);
        }
        return $slots;
    }

    public static function codeKey(array $lesson): string
    {
        $code = trim((string) ($lesson['subject_code'] ?? ''));
        return mb_strtolower($code !== '' ? $code : trim((string) ($lesson['subject_name'] ?? '')));
    }

    /** ชั่วโมงสอนในเวลาและนอกเวลา ตามคาบสุดท้ายที่สถานศึกษาตั้งไว้ @return array{0: int, 1: int} */
    public static function inOutHours(array $lessons, int $maxPeriod): array
    {
        $slots = [];
        foreach ($lessons as $lesson) {
            foreach (self::slots($lesson) as $slot) {
                $slots[$slot] = (int) explode(':', $slot)[1] <= $maxPeriod;
            }
        }
        $in = count(array_filter($slots));
        return [$in, count($slots) - $in];
    }

    /** "หัวหน้างาน" + "งานศูนย์ข้อมูลสารสนเทศ" = "หัวหน้างานศูนย์ข้อมูลสารสนเทศ" */
    public static function dutyText(array $duty): string
    {
        $role = trim((string) $duty['role']);
        $unit = trim((string) ($duty['unit'] ?? ''));
        for ($size = min(mb_strlen($role), mb_strlen($unit)); $size >= 3; $size--) {
            if (mb_substr($role, -$size) === mb_substr($unit, 0, $size)) {
                return $role . mb_substr($unit, $size);
            }
        }
        return $role . $unit;
    }

    /**
     * ชื่อผู้ดำรงตำแหน่งที่ลงชื่อในเอกสาร หาจากตำแหน่งและหน้าที่ที่ RVC-ONE ส่งมา หาไม่พบเป็นข้อความว่าง
     * @return array<string, string>
     */
    public static function posts(array $teachers, string $dept): array
    {
        $names = ['head' => '', 'curriculum' => '', 'academic' => '', 'director' => '', 'resources' => '', 'finance' => '', 'hr' => ''];
        $dept = self::deptKey($dept);
        foreach ($teachers as $teacher) {
            $titles = [['text' => trim((string) ($teacher['oa_position'] ?? '')), 'division' => '']];
            foreach (UserSync::duties($teacher['oa_duties'] ?? null) as $duty) {
                $titles[] = ['text' => self::dutyText($duty), 'division' => (string) $duty['division']];
            }
            foreach ($titles as $title) {
                $text = $title['text'];
                $post = match (true) {
                    str_starts_with($text, 'หัวหน้าแผนก') && $dept !== '' && self::deptKey(mb_substr($text, 7)) === $dept => 'head',
                    str_starts_with($text, 'หัวหน้า') && str_contains($text, 'พัฒนาหลักสูตร') && preg_match('/ปริญญา|ป\.\s*ตรี/u', $text . $title['division']) !== 1 => 'curriculum',
                    str_starts_with($text, 'หัวหน้างานการเงิน') => 'finance',
                    str_starts_with($text, 'หัวหน้า') && (str_contains($text, 'ทรัพยากรบุคคล') || str_contains($text, 'งานบุคลากร')) => 'hr',
                    str_starts_with($text, 'รองผู้อำนวยการ') && str_contains($text . $title['division'], 'วิชาการ') => 'academic',
                    str_starts_with($text, 'รองผู้อำนวยการ') && str_contains($text . $title['division'], 'บริหารทรัพยากร') => 'resources',
                    preg_match('/^ผู้อำนวยการ(\s*(วิทยาลัย|สถานศึกษา|ชำนาญการ|เชี่ยวชาญ).*)?$/u', $text) === 1 => 'director',
                    default => '',
                };
                if ($post !== '' && $names[$post] === '') {
                    $names[$post] = trim((string) $teacher['name']);
                }
            }
        }
        return $names;
    }

    /** ผู้ลงชื่อท้ายตาราง @return list<array{role: string, name: string}> */
    public static function signers(string $kind, array $teachers, string $dept): array
    {
        $names = self::posts($teachers, $dept);
        $signers = [
            ['role' => 'หัวหน้าแผนกวิชา', 'name' => $names['head']],
            ['role' => 'หัวหน้างานพัฒนาหลักสูตรฯ', 'name' => $names['curriculum']],
            ['role' => 'รองผู้อำนวยการฝ่ายวิชาการ', 'name' => $names['academic']],
            ['role' => 'ผู้อำนวยการ', 'name' => $names['director']],
        ];
        return $kind === 'room' ? array_slice($signers, 1) : $signers;
    }

    /**
     * ชื่อแผนกวิชาของครู RVC-ONE ส่งช่องแผนกรวมทุกหน่วยงานของแต่ละคน เช่น "แผนกวิชาการบัญชี, งานวัดผลและประเมินผล"
     * อยู่หลายแผนกใช้แผนกแรก ไม่มีแผนกวิชาเลยเป็นข้อความว่าง
     */
    public static function dept(array $teacher): string
    {
        $units = array_values(array_filter(array_map(
            static fn (string $unit): string => trim(preg_replace('/\s+/u', ' ', $unit) ?? $unit),
            explode(',', (string) ($teacher['dept'] ?? ''))
        ), static fn (string $unit): bool => $unit !== ''));
        $duties = array_map(static fn (array $duty): string => trim((string) $duty['unit']), UserSync::duties($teacher['oa_duties'] ?? null));
        foreach ([[$units, '/^แผนก/u'], [$duties, '/^แผนก/u'], [$units, '/^(ภาควิชา|สาขา|หมวดวิชา|กลุ่มวิชา)/u'], [$units, '/^(?!งาน|ฝ่าย|ศูนย์|โครงการ|สำนัก|ผู้|รอง|หัวหน้า|ครู|เจ้าหน้าที่)/u']] as [$names, $pattern]) {
            foreach ($names as $name) {
                if (preg_match($pattern, $name) === 1) {
                    return $name;
                }
            }
        }
        return '';
    }

    /** รหัสวิชาปกติยาว 10 ตัว (21901-2001) ยาวกว่านั้นย่อตัวอักษรให้พอดีช่อง คืน HTML ที่ escape แล้ว */
    public static function fitCode(string $code): string
    {
        $length = mb_strlen(trim($code));
        return $length > 10 ? '<span style="font-size:' . round(max(0.4, 10 / $length), 2) . 'em">' . e(trim($code)) . '</span>' : e(trim($code));
    }

    private static function deptKey(string $dept): string
    {
        $dept = preg_replace('/\s+/u', '', $dept) ?? $dept;
        return preg_replace('/^(แผนกวิชา|แผนก|สาขาวิชา|สาขางาน|สาขา|วิชา)/u', '', $dept) ?? $dept;
    }
}
