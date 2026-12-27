<?php
declare(strict_types=1);

/**
 * คำนวณค่าสอนเกินภาระงาน (ไม่ต่อฐานข้อมูล) ตามไฟล์ Excel ใบเบิกของวิทยาลัย
 * อัตราต่อคาบ = อัตราของระดับ ถ้าผู้เรียนไม่ถึงเกณฑ์คิดตามรายหัว (อัตรา / เกณฑ์ x ผู้เรียน)
 * ระดับดูจากเลขตัวแรกของรหัสวิชา 2 = ปวช. 3 = ปวส. 4 = ป.ตรี (ไม่นับเลขนำหน้า "26-")
 */
final class Overload
{
    public const LEVELS = [2 => 'ปวช.', 3 => 'ปวส.', 4 => 'ป.ตรี'];
    public const SICK = 1;
    public const PERSONAL = 2;
    public const MATERNITY = 3;
    public const OFFICIAL = 4;
    public const ABSENCES = [self::SICK => 'ลาป่วย', self::PERSONAL => 'ลากิจ', self::MATERNITY => 'ลาคลอดบุตร', self::OFFICIAL => 'ไปราชการ'];
    public const KINDS = ['makeup' => 'สอนชดเชย', 'substitute' => 'ให้ครูอื่นสอนแทน', 'swap' => 'สลับคาบกับครูอื่น', 'present' => 'มาสอนตามปกติ (ลาไม่เต็มวัน)'];
    public const EXEMPTS = ['skip' => 'ไม่นับคาบ', 'load' => 'นับเป็นภาระงานปกติ ไม่เบิก'];
    public const HOLIDAY_RULES = [
        'prorate' => 'ลดภาระปกติตามสัดส่วนวันทำการ (หยุด 1 วัน ลด 1 ใน 5)',
        'lessons' => 'ลดภาระปกติเท่าจำนวนคาบที่ตรงกับวันหยุด',
        'keep' => 'ไม่ลดภาระปกติ',
    ];
    public const DEFAULTS = [
        'rates' => [2 => 200, 3 => 270, 4 => 270],
        'full' => [2 => 30, 3 => 30, 4 => 10],
        'quota' => 20,
        'quota_partial' => 12,
        'cap' => 9,
        'holiday_rule' => 'prorate',
        'opens' => [2 => 1, 3 => 1, 4 => 1],
        'signers' => ['director' => '', 'academic' => '', 'resources' => '', 'finance' => '', 'curriculum' => '', 'hr' => ''],
        'heads' => [],
    ];
    private const MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    private const SHORT_MONTHS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    public static function level(string $code): int
    {
        // หลักสูตรใหม่มีเลขนำหน้าสองหลัก เช่น 26-40204-2401 ระดับดูจากส่วนถัดไป
        $first = (int) substr(preg_replace('/^\d{2}-(?=\d{5}-)/', '', trim($code)) ?? $code, 0, 1);
        return isset(self::LEVELS[$first]) ? $first : 0;
    }

    public const NO_COUNT = ' ยังไม่มีจำนวนผู้เรียน';

    public static function rate(array $settings, int $level, int $students): float
    {
        $rate = (float) ($settings['rates'][$level] ?? 0);
        $full = max(1, (int) ($settings['full'][$level] ?? 30));
        return $students >= $full ? $rate : $rate / $full * max(0, $students);
    }

    /** ลาป่วยและลาคลอดสอนแทนได้อย่างเดียว ลากิจและไปราชการเลือกได้ทุกแบบ @return list<string> */
    public static function allowedKinds(array $absence): array
    {
        $kinds = in_array($absence['type_id'], [self::PERSONAL, self::OFFICIAL], true) ? ['makeup', 'substitute', 'swap'] : ['substitute'];
        if (!empty($absence['partial'])) {
            $kinds[] = 'present';
        }
        return $kinds;
    }

    /** วันจันทร์ของสัปดาห์ที่กำหนด สัปดาห์ที่ 1 คือสัปดาห์ที่มีวันเปิดภาคเรียน */
    public static function monday(string $termStart, int $week): string
    {
        $time = strtotime($termStart);
        return date('Y-m-d', strtotime(sprintf('%+d days', ($week - 1) * 7 - ((int) date('N', $time) - 1)), $time));
    }

    public static function addDays(string $date, int $days): string
    {
        return date('Y-m-d', strtotime(sprintf('%+d days', $days), strtotime($date)));
    }

    /** คาบเดียวกันที่สอนหลายกลุ่มพร้อมกันรวมเป็นแถวเดียว @return list<array> */
    public static function mergeLessons(array $lessons): array
    {
        $merged = [];
        foreach ($lessons as $lesson) {
            $code = trim((string) $lesson['subject_code']);
            $day = (int) $lesson['day_index'];
            $start = (int) $lesson['start_period'];
            $level = self::level($code);
            if ($level === 0 || $day < 0 || $day > 4) {
                continue;
            }
            $key = $day . '-' . $start . '-' . $code;
            $merged[$key] ??= ['key' => $key, 'day' => $day, 'start' => $start, 'hours' => 0, 'code' => $code, 'name' => trim((string) $lesson['subject_name']), 'level' => $level, 'groups' => [], 'loose_key' => '', 'loose' => 0];
            $merged[$key]['hours'] = max($merged[$key]['hours'], (int) $lesson['length_periods']);
            $group = self::groupName((string) ($lesson['group_name'] ?? ''));
            if ($group !== '') {
                $merged[$key]['groups'][$group] = (int) ($lesson['student_count'] ?? 0);
            } else {
                $merged[$key]['loose_key'] = (string) ($lesson['loose_key'] ?? '');
                $merged[$key]['loose'] = (int) ($lesson['student_count'] ?? 0);
            }
        }
        usort($merged, static fn (array $a, array $b): int => [$a['day'], $a['start'], $a['code']] <=> [$b['day'], $b['start'], $b['code']]);
        return $merged;
    }

    /** ใบเบิกใช้ชื่อย่อ "สทส.2/1" ไม่มี "(ปวช.ปกติ)" และ "· รุ่น 68" ต่อท้าย */
    public static function groupName(string $name): string
    {
        return trim(preg_replace('/\s+\([^)]*\)$/u', '', PrintSheet::groupName($name)) ?? $name);
    }

    /**
     * หนึ่งสัปดาห์ของครูหนึ่งคน
     * $holidays [วันที่ => ชื่อ], $absences [วันที่ => type_id, label, partial], $changes [วันที่ => [คาบเริ่ม => kind, partner]] ของคาบตัวเอง
     * $cover คือคาบที่สอนแทนครูอื่นในสัปดาห์นี้ (รูปเดียวกับ mergeLessons เพิ่ม date, for)
     * $plan [คีย์คาบ => จำนวนคาบที่เบิก] หรือ null = ให้ระบบเลือกตามลำดับวัน
     */
    public static function week(int $no, string $monday, array $lessons, array $cover, array $holidays, array $absences, array $changes, array $settings, ?int $baseQuota, ?int $weekQuota, ?array $plan): array
    {
        $days = [];
        $warnings = [];
        $missing = [];
        $holidayDays = 0;
        $holidayHours = 0;
        $taught = 0;
        for ($day = 0; $day < 5; $day++) {
            $date = self::addDays($monday, $day);
            $holiday = $holidays[$date] ?? null;
            $holidayDays += $holiday !== null ? 1 : 0;
            $rows = [];
            $used = [];
            foreach ($lessons as $lesson) {
                if ($lesson['day'] !== $day || $no < (int) ($settings['opens'][$lesson['level']] ?? 1)) {
                    continue;
                }
                $row = self::row($lesson, $settings);
                $change = $changes[$date][$lesson['start']] ?? null;
                if ($holiday !== null) {
                    $row['counted'] = false;
                    $holidayHours += $row['exempt'] === 'skip' ? 0 : $lesson['hours'];
                } elseif ($row['exempt'] === 'skip') {
                    $row['counted'] = false;
                    $row['notes'] = ['ไม่คิดเบิก'];
                } elseif ($change !== null && $change['kind'] === 'swap') {
                    $row['notes'] = [isset($absences[$date]) ? $absences[$date]['label'] : '', 'สลับคาบกับครู' . $change['partner']];
                } elseif (isset($absences[$date])) {
                    [$row['counted'], $text] = match ($change['kind'] ?? '') {
                        'makeup' => [true, 'จัดสอนชดเชย'],
                        'substitute' => [false, 'จัดสอนแทน'],
                        'present' => [true, ''],
                        default => [false, 'ไม่จัดสอนแทน'],
                    };
                    $row['notes'] = ($change['kind'] ?? '') === 'present' ? [] : [$absences[$date]['label'], $text];
                }
                $row['notes'] = array_values(array_filter($row['notes']));
                $rows[] = $row;
            }
            foreach ($cover as $lesson) {
                if ($lesson['date'] === $date && $holiday === null) {
                    $row = ['notes' => ['แทนครู' . $lesson['for']]] + self::row($lesson, $settings);
                    if ($row['exempt'] === 'skip') {
                        $row['counted'] = false;
                        $row['notes'][] = 'ไม่คิดเบิก';
                    }
                    $rows[] = $row;
                }
            }
            usort($rows, static fn (array $a, array $b): int => [$a['start'], $a['code']] <=> [$b['start'], $b['code']]);
            foreach ($rows as &$row) {
                if (!$row['counted']) {
                    continue;
                }
                $slots = range($row['start'], $row['start'] + $row['hours'] - 1);
                if (array_intersect($slots, $used) !== []) {
                    $row['counted'] = false;
                    $row['notes'][] = 'เวลาซ้อนกัน';
                    $warnings[] = $row['code'] . ' ' . self::shortDate($date) . ' เวลาซ้อนกับคาบอื่น จึงไม่นับ';
                    continue;
                }
                $used = array_merge($used, $slots);
                $taught += $row['hours'];
                if ($row['students'] <= 0 && $row['exempt'] === '') {
                    $warnings[] = trim($row['code'] . ' ' . $row['group']) . self::NO_COUNT;
                    foreach ($row['groups'] !== [] ? $row['groups'] : array_filter([$row['loose_key']]) as $key) {
                        $missing[] = ['key' => (string) $key, 'group' => $row['groups'] !== [] ? (string) $key : '', 'code' => $row['code'], 'name' => $row['name']];
                    }
                }
            }
            unset($row);
            $days[] = ['date' => $date, 'holiday' => $holiday, 'rows' => $rows];
        }

        $partial = false;
        foreach (self::LEVELS as $level => $label) {
            $partial = $partial || $no < (int) ($settings['opens'][$level] ?? 1);
        }
        $full = $baseQuota ?? (int) ($partial ? $settings['quota_partial'] : $settings['quota']);
        $quota = $weekQuota ?? match ($settings['holiday_rule']) {
            'prorate' => (int) ceil($full * (5 - $holidayDays) / 5),
            'lessons' => max(0, $full - $holidayHours),
            default => $full,
        };
        $limit = min((int) $settings['cap'], max(0, $taught - $quota));

        $left = $limit;
        $wanted = 0;
        $sums = array_fill_keys(array_keys(self::LEVELS), 0);
        $week = ['no' => $no, 'start' => $monday, 'end' => self::addDays($monday, 4), 'quota' => $quota, 'limit' => $limit, 'taught' => $taught, 'normal' => $sums, 'claim' => $sums, 'money' => $sums];
        foreach ($days as &$day) {
            foreach ($day['rows'] as &$row) {
                if (!$row['counted']) {
                    continue;
                }
                // ไม่มีจำนวนผู้เรียนก็ไม่มีอัตรา จึงยังเบิกไม่ได้
                $want = $row['rate'] <= 0 || $row['exempt'] !== '' ? 0 : ($plan === null ? $row['hours'] : min($row['hours'], max(0, (int) ($plan[$row['key']] ?? 0))));
                $wanted += $want;
                $row['claim'] = min($want, $left);
                $row['normal'] = $row['hours'] - $row['claim'];
                $row['amount'] = round($row['rate'] * $row['claim'], 2);
                $left -= $row['claim'];
                $week['normal'][$row['level']] += $row['normal'];
                $week['claim'][$row['level']] += $row['claim'];
                $week['money'][$row['level']] += $row['amount'];
            }
            unset($row);
        }
        unset($day);
        if ($plan !== null && $wanted > $limit) {
            $warnings[] = "เลือกคาบเบิกไว้ {$wanted} คาบ แต่เบิกได้ {$limit} คาบ ส่วนที่เกินนับเป็นคาบปกติ";
        } elseif ($plan !== null && $left > 0) {
            $warnings[] = "ยังเลือกคาบเบิกได้อีก {$left} คาบ";
        }
        return ['days' => $days, 'warnings' => array_values(array_unique($warnings)), 'missing' => $missing] + $week;
    }

    private static function row(array $lesson, array $settings): array
    {
        $students = $lesson['groups'] !== [] ? array_sum($lesson['groups']) : (int) ($lesson['loose'] ?? 0);
        return [
            'key' => $lesson['key'], 'code' => $lesson['code'], 'name' => $lesson['name'], 'level' => $lesson['level'],
            'group' => implode(',', array_keys($lesson['groups'])), 'groups' => array_keys($lesson['groups']), 'loose_key' => (string) ($lesson['loose_key'] ?? ''), 'students' => $students,
            'rate' => self::rate($settings, $lesson['level'], $students), 'start' => $lesson['start'], 'hours' => $lesson['hours'],
            'exempt' => (string) ($lesson['exempt']['mode'] ?? ''), 'counted' => true, 'normal' => 0, 'claim' => 0, 'amount' => 0.0, 'notes' => [],
        ];
    }

    /** แถวบนใบเบิกรายสัปดาห์ คาบที่เบิกบางส่วนแยกเป็นสองแถว ส่วนที่เบิกมาก่อน @return list<array> */
    public static function lines(array $row): array
    {
        $line = static fn (int $start, int $hours, bool $claim): array => ['from' => $start, 'to' => $start + $hours, 'is_claim' => $claim, 'hours' => $row['counted'] ? $hours : 0, 'amount' => $claim ? $row['amount'] : 0.0];
        if ($row['claim'] <= 0) {
            return [$line($row['start'], $row['hours'], false)];
        }
        $lines = [$line($row['start'], $row['claim'], true)];
        if ($row['normal'] > 0) {
            $lines[] = $line($row['start'] + $row['claim'], $row['normal'], false);
        }
        return $lines;
    }

    /** ใบสรุปทั้งงวด แยกตามรหัสวิชา */
    public static function summary(array $weeks): array
    {
        $zero = array_fill_keys(array_keys(self::LEVELS), 0);
        $sum = ['subjects' => [], 'normal' => $zero, 'claim' => $zero, 'money' => $zero, 'total' => 0.0, 'grades' => []];
        foreach ($weeks as $week) {
            foreach (['normal', 'claim', 'money'] as $part) {
                foreach ($week[$part] as $level => $value) {
                    $sum[$part][$level] = round($sum[$part][$level] + $value, 2);
                }
            }
            foreach ($week['days'] as $day) {
                foreach ($day['rows'] as $row) {
                    foreach ($row['groups'] as $group) {
                        if (preg_match('/\.(\d)(?:\D|$)/u', $group, $match) === 1) {
                            $sum['grades'][$row['level'] . '.' . $match[1]] = true;
                        }
                    }
                    if (!$row['counted']) {
                        continue;
                    }
                    $sum['subjects'][$row['code']] ??= ['code' => $row['code'], 'name' => $row['name'], 'level' => $row['level'], 'normal' => 0, 'claim' => 0];
                    $sum['subjects'][$row['code']]['normal'] += $row['normal'];
                    $sum['subjects'][$row['code']]['claim'] += $row['claim'];
                }
            }
        }
        ksort($sum['subjects'], SORT_STRING);
        $sum['subjects'] = array_values($sum['subjects']);
        $sum['total'] = round(array_sum($sum['money']), 2);
        return $sum;
    }

    /** 1 = อาจารย์ประจำ 2 = พนักงานราชการ 3 = ครูพิเศษ 0 = ไม่ทราบ */
    public static function employment(string $position): int
    {
        return match (true) {
            trim($position) === '' => 0,
            str_contains($position, 'พนักงานราชการ') => 2,
            str_contains($position, 'พิเศษสอน') || str_contains($position, 'ครูพิเศษ') || str_contains($position, 'อัตราจ้าง') => 3,
            default => 1,
        };
    }

    public static function longDate(string $date): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return $day . ' ' . self::MONTHS[$month - 1] . ' ' . ($year + 543);
    }

    /** @return array{0: int, 1: string, 2: int} วัน เดือน ปี พ.ศ. */
    public static function dateParts(string $date): array
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return [$day, self::MONTHS[$month - 1], $year + 543];
    }

    public static function shortDate(string $date): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return $day . ' ' . self::SHORT_MONTHS[$month - 1] . ' ' . substr((string) ($year + 543), 2);
    }

    /** จำนวนเงินเป็นตัวอักษร แบบเดียวกับ BAHTTEXT ของ Excel */
    public static function bahtText(float $amount): string
    {
        [$baht, $satang] = explode('.', number_format($amount, 2, '.', ''));
        $text = (int) $baht > 0 || (int) $satang === 0 ? self::readNumber($baht) . 'บาท' : '';
        return $text . ((int) $satang > 0 ? self::readNumber($satang) . 'สตางค์' : 'ถ้วน');
    }

    private static function readNumber(string $number): string
    {
        $number = ltrim($number, '0');
        if ($number === '') {
            return 'ศูนย์';
        }
        if (strlen($number) > 6) {
            $rest = substr($number, -6);
            return self::readNumber(substr($number, 0, -6)) . 'ล้าน' . ((int) $rest > 0 ? self::readNumber($rest) : '');
        }
        $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
        $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
        $length = strlen($number);
        $text = '';
        for ($i = 0; $i < $length; $i++) {
            $digit = (int) $number[$i];
            $place = $length - $i - 1;
            if ($digit === 0) {
                continue;
            }
            $text .= match (true) {
                $place === 1 && $digit === 1 => 'สิบ',
                $place === 1 && $digit === 2 => 'ยี่สิบ',
                $place === 0 && $digit === 1 && $length > 1 => 'เอ็ด',
                default => $digits[$digit] . $units[$place],
            };
        }
        return $text;
    }
}
