<?php
declare(strict_types=1);

final class ScheduleEngine
{
    public const DAYS = ['จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์'];
    public const LAST_PERIOD = 12;
    public const TIMES = ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', '20:00'];

    public static function lessonCells(array $lessons, int $maxPeriod = 10): array
    {
        $last = max(1, min(self::LAST_PERIOD, $maxPeriod));
        foreach ($lessons as $lesson) {
            $start = (int) ($lesson['start_period'] ?? 0);
            $length = max(1, (int) ($lesson['length_periods'] ?? 1));
            $end = $start + $length - 1;
            if ($end > $last && $end <= self::LAST_PERIOD) {
                $last = $end;
            }
        }
        $grid = [];
        for ($day = 0; $day < 5; $day++) {
            $grid[$day] = [];
            for ($period = 1; $period <= $last; $period++) {
                $grid[$day][$period] = [];
            }
        }
        foreach ($lessons as $lesson) {
            $day = (int) ($lesson['day_index'] ?? -1);
            $start = (int) ($lesson['start_period'] ?? 0);
            $length = max(1, (int) ($lesson['length_periods'] ?? 1));
            if ($day < 0 || $day > 4 || $start < 1) {
                continue;
            }
            $end = min(self::LAST_PERIOD, $start + $length - 1);
            for ($period = $start; $period <= $end; $period++) {
                $grid[$day][$period][] = $lesson;
            }
        }
        return $grid;
    }

    public static function printDaySpans(array $periods): array
    {
        $spans = [];
        $period = 1;
        $last = $periods === [] ? self::LAST_PERIOD : max(1, min(self::LAST_PERIOD, max(array_map('intval', array_keys($periods)))));
        while ($period <= $last) {
            $items = $periods[$period] ?? [];
            $run = [$items];
            $span = 1;
            $key = self::printLessonKey($items);
            if ($key !== '') {
                while ($period + $span <= $last) {
                    $next = $periods[$period + $span] ?? [];
                    if (self::printLessonKey($next) !== $key) {
                        break;
                    }
                    $run[] = $next;
                    $span++;
                }
            }
            $spans[] = [
                'period' => $period,
                'span' => $span,
                'items' => self::printMergedItems($run),
            ];
            $period += $span;
        }
        return $spans;
    }

    private static function printLessonKey(array $items): string
    {
        if ($items === []) {
            return '';
        }
        $parts = [];
        foreach ($items as $item) {
            $parts[] = self::printItemKey($item);
        }
        $parts = array_values(array_unique($parts));
        sort($parts);
        return implode("\n", $parts);
    }

    /** วิชาเดียวกันของกลุ่มเดียวกันนับเป็นคาบเดียว ไม่ว่าจะมาจากระบบนี้หรือจาก RVC-ONE (ชื่อวิชาไม่นับ เพราะสองระบบอาจสะกดต่างกัน) */
    private static function printItemKey(array $item): string
    {
        $code = trim((string) ($item['subject_code'] ?? ''));
        $group = (int) ($item['group_id'] ?? 0) > 0 ? 'g' . (int) $item['group_id'] : 'n' . trim((string) ($item['group_name'] ?? ''));
        return ($code !== '' ? $code : trim((string) ($item['subject_name'] ?? ''))) . "\t" . $group;
    }

    private static function printMergedItems(array $run): array
    {
        $merged = [];
        foreach ($run as $items) {
            foreach ($items as $item) {
                $key = self::printItemKey($item);
                if (!isset($merged[$key])) {
                    $merged[$key] = $item;
                    $merged[$key]['teacher_name'] = [];
                    $merged[$key]['room_code'] = [];
                    $merged[$key]['from_rvc'] = true;
                }
                // ช่องที่มีคาบจากระบบนี้อยู่ด้วยไม่นับว่ามาจาก RVC-ONE อย่างเดียว
                if (empty($item['from_rvc'])) {
                    $merged[$key]['from_rvc'] = false;
                }
                $teacher = trim((string) ($item['teacher_name'] ?? ''));
                $room = trim((string) ($item['room_code'] ?? ''));
                if ($teacher !== '' && !in_array($teacher, $merged[$key]['teacher_name'], true)) {
                    $merged[$key]['teacher_name'][] = $teacher;
                }
                if ($room !== '' && !in_array($room, $merged[$key]['room_code'], true)) {
                    $merged[$key]['room_code'][] = $room;
                }
            }
        }
        // ครู วิชา และห้องเดียวกัน ต่างกันแค่กลุ่มเรียน (สอนรวมหลายกลุ่ม) แสดงเป็นช่องเดียว รายชื่อกลุ่มคั่นด้วยจุลภาค
        $joined = [];
        foreach ($merged as $item) {
            $item['teacher_name'] = implode(', ', $item['teacher_name']);
            $item['room_code'] = implode(', ', $item['room_code']);
            $code = trim((string) ($item['subject_code'] ?? ''));
            $key = ($code !== '' ? $code : trim((string) ($item['subject_name'] ?? ''))) . "\t" . $item['teacher_name'] . "\t" . $item['room_code'];
            if (!isset($joined[$key])) {
                $item['group_name'] = trim((string) ($item['group_name'] ?? ''));
                $joined[$key] = $item;
                continue;
            }
            $name = trim((string) ($item['group_name'] ?? ''));
            $names = $joined[$key]['group_name'] === '' ? [] : explode(', ', $joined[$key]['group_name']);
            if ($name !== '' && !in_array($name, $names, true)) {
                $names[] = $name;
            }
            $joined[$key]['group_name'] = implode(', ', $names);
            $joined[$key]['from_rvc'] = $joined[$key]['from_rvc'] && $item['from_rvc'];
        }
        return array_values($joined);
    }

    public static function twinCellSpans(array $cells): array
    {
        $spans = [];
        $count = count($cells);
        for ($index = 0; $index < $count; $index++) {
            $label = (string) ($cells[$index]['twin'] ?? '');
            if ($label === '') {
                continue;
            }
            $span = 1;
            while (
                $index + $span < $count
                && (int) $cells[$index + $span]['day'] === (int) $cells[$index]['day']
                && (int) $cells[$index + $span]['period'] === (int) $cells[$index]['period'] + $span
                && (string) ($cells[$index + $span]['twin'] ?? '') === $label
            ) {
                $span++;
            }
            if ($span > 1) {
                $spans[] = [
                    'column' => (int) $cells[$index]['column'] . ' / span ' . $span,
                    'row' => (int) $cells[$index]['row'],
                    'label' => $label,
                    'title' => (string) ($cells[$index]['twin_title'] ?? ''),
                ];
                for ($step = 0; $step < $span; $step++) {
                    $cells[$index + $step]['twin_merged'] = true;
                }
            }
            $index += $span - 1;
        }
        return ['cells' => $cells, 'spans' => $spans];
    }

    public static function lunchState(array $policies, string $level): string
    {
        $code = ($level === 'ปวส.' || $level === 'ป.ตรี') ? 'lunch_hvc' : 'lunch_pvc';
        foreach ($policies as $policy) {
            if ((string) ($policy['code'] ?? '') !== $code) {
                continue;
            }
            if ((int) ($policy['enabled'] ?? 0) !== 1) {
                return 'off';
            }
            return ($policy['policy_type'] ?? '') === 'required' ? 'required' : 'soft';
        }
        return 'off';
    }

    public static function teacherHourModes(array $policies): array
    {
        $modes = ['min' => 'soft', 'max' => 'soft'];
        foreach ($policies as $policy) {
            if ((int) ($policy['enabled'] ?? 0) !== 1) {
                continue;
            }
            $side = self::teacherHourSide($policy);
            if ($side === null || ($policy['policy_type'] ?? '') !== 'required') {
                continue;
            }
            if ($side === 'min' || $side === 'both') {
                $modes['min'] = 'required';
            }
            if ($side === 'max' || $side === 'both') {
                $modes['max'] = 'required';
            }
        }
        return $modes;
    }

    public static function maxHoursBlock(array $teacher, int $nextHours, string $mode): ?string
    {
        $max = (int) $teacher['max_hours'];
        if ($mode !== 'required' || $nextHours <= $max) {
            return null;
        }
        return (string) $teacher['name'] . ' สอนได้ไม่เกิน ' . $max . ' ชม./สัปดาห์ ตามนโยบายข้อบังคับ ถ้าลงเพิ่มจะเป็น ' . $nextHours . ' ชม.';
    }

    public static function maxHoursWarning(array $teacher, int $nextHours, string $mode): ?string
    {
        $max = (int) $teacher['max_hours'];
        if ($mode === 'required' || $nextHours <= $max) {
            return null;
        }
        return 'เกินชั่วโมงสูงสุดของ' . $teacher['name'] . ' (' . $nextHours . '/' . $max . ' ชม. เป็นข้อแนะนำ)';
    }

    public static function capTeacherLoad(array $entries, array $subjects, array $teachers, array $baseLoads, array $modes): array
    {
        if (($modes['max'] ?? 'soft') !== 'required') {
            return $entries;
        }
        $byId = [];
        foreach ($teachers as $teacher) {
            $byId[(int) $teacher['id']] = $teacher;
        }
        $load = $baseLoads;
        $kept = [];
        foreach ($entries as $entry) {
            $plain = self::plain($entry);
            $subject = self::findSubject($subjects, (int) $plain['subject_id']);
            $teacherId = (int) ($plain['teacher_id'] ?? $subject['teacher_id'] ?? 0);
            $teacher = $byId[$teacherId] ?? null;
            $length = (int) $plain['length'];
            if ($teacher !== null && $length > 0) {
                $next = (int) ($load[$teacherId] ?? 0) + $length;
                if ((int) $plain['manual'] !== 1 && $next > (int) $teacher['max_hours']) {
                    continue;
                }
                $load[$teacherId] = $next;
            }
            $kept[] = $entry;
        }
        return $kept;
    }

    public static function blocked(string $level, int $period, bool $lockLunch = true, int $maxPeriod = 9): bool
    {
        $maxPeriod = max(6, min(self::LAST_PERIOD, $maxPeriod));
        if ($period < 1 || $period > $maxPeriod) {
            return true;
        }
        if (!$lockLunch) {
            return false;
        }
        if ($level === 'ปวช.' && $period === 4) {
            return true;
        }
        if (($level === 'ปวส.' || $level === 'ป.ตรี') && $period === 5) {
            return true;
        }
        return false;
    }

    public static function need(array $subject): int
    {
        return (int) $subject['theory'] + (int) $subject['practice'];
    }

    public static function run(array $subjects, array $entries, string $level, bool $lockLunch = true, array $twinHours = [], int $maxPeriod = 9): array
    {
        $kept = [];
        foreach ($entries as $entry) {
            $plain = self::plain($entry);
            if ($plain['manual']) {
                $kept[] = $plain;
            }
        }
        $byKey = self::byKey($subjects);
        if ($byKey === []) {
            $kept = self::greedy($subjects, $kept, $level, $lockLunch, $twinHours, $maxPeriod);
        } else {
            foreach (self::partialPattern() as $pattern) {
                if (!isset($byKey[$pattern['key']])) {
                    continue;
                }
                $subject = $byKey[$pattern['key']];
                if (self::overlaps($kept, $pattern['day'], $pattern['start'], $pattern['length'])) {
                    continue;
                }
                if (self::covered($subject, $kept, $twinHours) + $pattern['length'] > self::need($subject)) {
                    continue;
                }
                $kept[] = self::make((int) $subject['id'], $pattern['day'], $pattern['start'], $pattern['length'], 0, null, 0);
            }
        }
        $left = self::remaining($subjects, $kept, $twinHours);
        return ['entries' => $kept, 'phase' => $left > 0 ? 'partial' : 'done', 'applied' => null];
    }

    public static function applyA(array $subjects): ?array
    {
        $byKey = self::byKey($subjects);
        $entries = [];
        foreach (self::finalA() as $pattern) {
            if (!isset($byKey[$pattern['key']])) {
                return null;
            }
            $subject = $byKey[$pattern['key']];
            $entries[] = self::make(
                (int) $subject['id'],
                $pattern['day'],
                $pattern['start'],
                $pattern['length'],
                (int) ($pattern['manual'] ?? 0),
                $pattern['warning'] ?? null,
                (int) ($pattern['moved'] ?? 0)
            );
        }
        return ['entries' => $entries, 'phase' => 'done', 'applied' => 'A'];
    }

    public static function applyB(array $subjects, array $entries): ?array
    {
        $sci = null;
        foreach ($subjects as $subject) {
            if (($subject['demo_key'] ?? '') === 'sci') {
                $sci = $subject;
                break;
            }
        }
        if ($sci === null) {
            return null;
        }
        $next = [];
        foreach ($entries as $entry) {
            $next[] = self::plain($entry);
        }
        if (self::overlaps($next, 4, 8, 3)) {
            return null;
        }
        $next[] = self::make(
            (int) $sci['id'],
            4,
            8,
            3,
            0,
            'เลิกเรียน 18:00 น. ขัดนโยบายข้อ 4 (ปรับเป็นข้อแนะนำแล้ว)',
            0
        );
        return ['entries' => $next, 'phase' => 'done', 'applied' => 'B', 'relax' => 'end_by_17'];
    }

    public static function reset(array $subjects): array
    {
        $byKey = self::byKey($subjects);
        $entries = [];
        foreach ([[0, 1, 2, 'prog'], [1, 1, 1, 'thai'], [2, 7, 2, 'scout']] as $row) {
            if (!isset($byKey[$row[3]])) {
                continue;
            }
            $entries[] = self::make((int) $byKey[$row[3]]['id'], $row[0], $row[1], $row[2], 1, null, 0);
        }
        return ['entries' => $entries, 'phase' => 'manual', 'applied' => null, 'restore' => 'end_by_17'];
    }

    public static function addManual(array $subjects, array $entries, int $subjectId, int $day, int $period, string $level, bool $lockLunch = true, array $twinHours = [], int $maxPeriod = 9): ?array
    {
        $subject = null;
        foreach ($subjects as $item) {
            if ((int) $item['id'] === $subjectId) {
                $subject = $item;
                break;
            }
        }
        if ($subject === null) {
            return null;
        }
        $plain = array_map([self::class, 'plain'], $entries);
        $left = self::need($subject) - self::covered($subject, $plain, $twinHours);
        $length = 0;
        while ($length < min($left, 3) && $length < 2) {
            $slot = $period + $length;
            if ($slot > self::LAST_PERIOD || self::blocked($level, $slot, $lockLunch, $maxPeriod) || self::overlaps($plain, $day, $slot, 1)) {
                break;
            }
            $length++;
        }
        if ($length < 1) {
            return null;
        }
        $plain[] = self::make($subjectId, $day, $period, $length, 1, null, 0);
        return $plain;
    }

    public static function placementError(array $subjects, array $entries, int $entryId, int $day, int $start, int $length, string $level, bool $lockLunch = true, array $twinHours = [], int $maxPeriod = 9): ?string
    {
        if ($day < 0 || $day > 4 || $start < 1 || $length < 1 || $start + $length - 1 > self::LAST_PERIOD) {
            return 'วางคาบนอกตารางไม่ได้';
        }
        $subjectId = 0;
        $others = [];
        $found = false;
        foreach ($entries as $entry) {
            $plain = self::plain($entry);
            if ((int) ($entry['id'] ?? 0) === $entryId) {
                $subjectId = (int) $plain['subject_id'];
                $found = true;
                continue;
            }
            $others[] = $plain;
        }
        if (!$found || $subjectId <= 0) {
            return 'ไม่พบคาบในตารางนี้';
        }
        for ($period = $start; $period < $start + $length; $period++) {
            if (self::blocked($level, $period, $lockLunch, $maxPeriod)) {
                return $lockLunch ? 'ช่องนี้เป็นเวลาพักหรือนอกเวลา' : 'ช่องนี้อยู่นอกเวลาเรียน';
            }
            if (self::overlaps($others, $day, $period, 1)) {
                return 'ช่องนี้มีรายวิชาอยู่แล้ว';
            }
        }
        $subject = self::findSubject($subjects, $subjectId);
        if ($subject === null) {
            return 'ไม่พบรายวิชาของคาบนี้';
        }
        if (self::covered($subject, $others, $twinHours) + $length > self::need($subject)) {
            return 'ชั่วโมงของรายวิชานี้เกินแผน ท-ป-น';
        }
        return null;
    }

    public static function present(
        array $group,
        array $subjects,
        array $entries,
        array $policies,
        string $phase,
        ?string $applied,
        ?array $pick,
        ?int $selectedId,
        bool $canEdit,
        array $teachers = [],
        array $teacherLoads = [],
        array $twin = [],
        int $maxPeriod = 9
    ): array {
        $level = (string) $group['level'];
        $maxPeriod = max(6, min(self::LAST_PERIOD, $maxPeriod));
        $lunchState = self::lunchState($policies, $level);
        $lockLunch = $lunchState === 'required';
        $normalized = array_map([self::class, 'plain'], $entries);
        $twinHours = self::hourMap(is_array($twin['hours'] ?? null) ? $twin['hours'] : []);
        $need = 0;
        $placed = 0;
        $hours = [];
        $unplaced = [];
        foreach ($subjects as $subject) {
            $subjectNeed = self::need($subject);
            $got = self::covered($subject, $normalized, $twinHours);
            $need += $subjectNeed;
            $placed += min($subjectNeed, $got);
            $hours[] = [
                'id' => (int) $subject['id'],
                'name' => $subject['name'],
                'theory' => (int) $subject['theory'],
                'practice' => (int) $subject['practice'],
                'extra' => (int) $subject['extra'],
                'tpn' => $subject['theory'] . '-' . $subject['practice'] . '-' . $subject['extra'],
                'need' => $subjectNeed,
                'got' => $got,
                'bg' => $got >= $subjectNeed ? '#E8F5EE' : ($got > 0 ? '#FFF6E0' : '#F3EEF4'),
                'fg' => $got >= $subjectNeed ? '#157347' : ($got > 0 ? '#8A5A0B' : '#6E6473'),
            ];
            if ($got < $subjectNeed) {
                $unplaced[] = [
                    'name' => $subject['name'],
                    'left' => $subjectNeed - $got,
                    'reason' => ($subject['demo_key'] ?? '') === 'sci'
                        ? 'ครูอรทัยและห้องปฏิบัติการ SCI-201 (วิทยาเขต 2) ว่างตรงกันเฉพาะวันจันทร์ คาบ 1–3 แต่คาบ 1–2 มีรายการที่ลงด้วยมือไว้ และช่วงเย็นวันศุกร์เกิน 17 น. ตามนโยบายข้อ 4'
                        : 'ไม่พบช่วงเวลาที่ครู ห้อง และกลุ่มผู้เรียนว่างตรงกันโดยไม่ขัดข้อบังคับ',
                ];
            }
        }

        // คาบจาก RVC-ONE อาจอยู่หลังคาบสูงสุดที่วิทยาลัยตั้งไว้ ขยายกระดานให้เห็นครบ (ช่องที่เกินยังล็อกไว้)
        $lastPeriod = $maxPeriod;
        foreach ($normalized as $entry) {
            $lastPeriod = min(self::LAST_PERIOD, max($lastPeriod, $entry['start'] + $entry['length'] - 1));
        }
        $twinMarks = is_array($twin['marks'] ?? null) ? $twin['marks'] : [];
        $cells = [];
        for ($day = 0; $day < 5; $day++) {
            for ($period = 1; $period <= $lastPeriod; $period++) {
                $blocked = self::blocked($level, $period, $lockLunch, $maxPeriod);
                $picked = $pick && (int) $pick['day'] === $day && (int) $pick['period'] === $period;
                $mark = $twinMarks[$day . ':' . $period] ?? null;
                $cells[] = [
                    'day' => $day,
                    'period' => $period,
                    'column' => $period + 1,
                    'row' => $day + 2,
                    'blocked' => $blocked,
                    'picked' => $picked,
                    'occupied' => self::overlaps($normalized, $day, $period, 1),
                    'twin' => is_array($mark) ? (string) ($mark['label'] ?? '') : '',
                    'twin_title' => is_array($mark) ? (string) ($mark['title'] ?? '') : '',
                ];
            }
        }
        $merged = self::twinCellSpans($cells);
        $cells = $merged['cells'];
        $twinSpans = $merged['spans'];

        $blocks = [];
        $lunchPeriod = ($level === 'ปวส.' || $level === 'ป.ตรี') ? 5 : 4;
        $lunchTime = $lunchPeriod === 4 ? '11:00–12:00' : '12:00–13:00';
        if ($lunchState !== 'off') {
            for ($day = 0; $day < 5; $day++) {
                $blocks[] = [
                    'entry_id' => null,
                    'column' => ($lunchPeriod + 1) . ' / span 1',
                    'row' => (string) ($day + 2),
                    'lunch' => true,
                    'soft' => $lunchState === 'soft',
                    'code' => $lunchTime,
                    'name' => 'พักกลางวัน',
                    'meta' => $lunchState === 'soft' ? 'ข้อแนะนำ ลงคาบได้' : 'ข้อบังคับ',
                ];
            }
        }
        $selected = null;
        foreach ($normalized as $entry) {
            $subject = self::findSubject($subjects, (int) $entry['subject_id']);
            $isSelected = $selectedId !== null && (int) ($entry['id'] ?? 0) === $selectedId;
            $warning = (string) ($entry['warning'] ?? '');
            $manual = (int) $entry['manual'] === 1;
            $fromRvc = $entry['source'] === 'rvc';
            $teacherText = implode(', ', array_filter([(string) $entry['teacher_name'], (string) $entry['co_teachers']]));
            $blocks[] = [
                'entry_id' => $entry['id'],
                'column' => ($entry['start'] + 1) . ' / span ' . $entry['length'],
                'row' => (string) ($entry['day'] + 2),
                'lunch' => false,
                'manual' => $manual,
                'rvc' => $fromRvc,
                'warning' => $warning,
                'selected' => $isSelected,
                'code' => $subject['code'] ?? '',
                'name' => $subject['name'] ?? '',
                'meta' => trim((string) $entry['room_code'] . ' · ' . preg_replace('/^ครู/u', '', $teacherText)),
            ];
            if ($isSelected && $subject) {
                $selected = [
                    'id' => $entry['id'],
                    'code' => $subject['code'],
                    'name' => $subject['name'],
                    'tpn' => $subject['theory'] . '-' . $subject['practice'] . '-' . $subject['extra'],
                    'time' => 'วัน' . self::DAYS[$entry['day']] . ' ' . self::TIMES[$entry['start'] - 1] . '–' . self::TIMES[$entry['start'] - 1 + $entry['length']],
                    'teacher' => $teacherText !== '' ? $teacherText : '—',
                    'room' => $entry['room_code'] ?: '—',
                    'teacher_name' => (string) $entry['teacher_name'],
                    'co_teachers' => (string) $entry['co_teachers'],
                    'room_code' => (string) $entry['room_code'],
                    'rvc' => $fromRvc,
                    'kind' => $fromRvc ? 'จาก RVC-ONE' : ($manual
                        ? ((int) $entry['moved'] === 1 ? 'ลงด้วยมือ (ย้ายตามข้อแนะนำ AI)' : 'ลงด้วยมือ · ล็อกไว้')
                        : 'AI จัดให้'),
                    'warn' => $warning,
                    'locked' => $manual,
                ];
            }
        }

        $pickModel = null;
        if ($pick) {
            $options = [];
            foreach ($subjects as $subject) {
                $left = self::need($subject) - self::covered($subject, $normalized, $twinHours);
                if ($left > 0) {
                    $options[] = [
                        'subject_id' => (int) $subject['id'],
                        'name' => $subject['name'],
                        'left' => $left,
                    ];
                }
            }
            $pickModel = [
                'day' => (int) $pick['day'],
                'period' => (int) $pick['period'],
                'label' => 'วัน' . self::DAYS[(int) $pick['day']] . ' คาบ ' . (int) $pick['period'],
                'options' => $options,
            ];
        }

        $sciLeft = false;
        foreach ($subjects as $subject) {
            if (($subject['demo_key'] ?? '') === 'sci' && self::covered($subject, $normalized, $twinHours) < self::need($subject)) {
                $sciLeft = true;
            }
        }
        $hasDemo = self::byKey($subjects) !== [];
        $suggestions = [];
        if ($phase === 'partial' && $sciLeft && !$applied && $hasDemo) {
            $suggestions = [
                [
                    'key' => 'A',
                    'tag' => 'แนะนำ',
                    'tag_bg' => '#E8F5EE',
                    'tag_fg' => '#157347',
                    'effect' => 'ลงครบ 26/26 · ไม่ขัดนโยบาย',
                    'text' => 'ย้าย “การเขียนโปรแกรมเบื้องต้น” ที่ลงด้วยมือ จากวันจันทร์ คาบ 1–2 ไปวันอังคาร คาบ 5–6 แล้วลงวิทยาศาสตร์วันจันทร์ คาบ 1–3',
                ],
                [
                    'key' => 'B',
                    'tag' => 'ผ่อนปรนนโยบาย',
                    'tag_bg' => '#FFF6E0',
                    'tag_fg' => '#8A5A0B',
                    'effect' => 'ลงครบ 26/26 · เลิกเรียน 18:00 น. 1 วัน',
                    'text' => 'เปลี่ยนนโยบายข้อ 4 “ปวช. เลิกเรียนไม่เกิน 17 น.” จากข้อบังคับเป็นข้อแนะนำ แล้วลงวิทยาศาสตร์วันศุกร์ คาบ 8–10',
                ],
            ];
        }

        $morningGap = false;
        for ($day = 0; $day < 5 && !$morningGap; $day++) {
            foreach ([1, 2, 3] as $period) {
                if (!self::overlaps($normalized, $day, $period, 1)) {
                    $morningGap = true;
                    break;
                }
            }
        }
        $lateEnd = false;
        $segmentFail = false;
        foreach ($subjects as $subject) {
            $count = 0;
            foreach ($normalized as $entry) {
                if ((int) $entry['subject_id'] === (int) $subject['id']) {
                    $count++;
                    if ($entry['start'] + $entry['length'] - 1 >= 10) {
                        $lateEnd = true;
                    }
                }
            }
            if ($count > 3) {
                $segmentFail = true;
            }
        }

        $compliance = [];
        $index = 0;
        foreach ($policies as $policy) {
            if ((int) $policy['enabled'] !== 1) {
                continue;
            }
            $index++;
            $ok = true;
            $status = 'ปฏิบัติตามครบ';
            $code = (string) ($policy['code'] ?? '');
            if ($code === 'no_morning_gap' && $morningGap) {
                $ok = false;
                $status = 'มีคาบว่างช่วงเช้า';
            }
            if ($code === 'lunch_pvc' || $code === 'lunch_hvc') {
                $applies = ($code === 'lunch_pvc' && $level !== 'ปวส.' && $level !== 'ป.ตรี')
                    || ($code === 'lunch_hvc' && ($level === 'ปวส.' || $level === 'ป.ตรี'));
                if (!$applies) {
                    $status = 'ไม่เกี่ยวกับกลุ่มนี้';
                } elseif (($policy['policy_type'] ?? '') !== 'required') {
                    $status = 'ข้อแนะนำ ลงคาบในช่วงพักได้';
                } else {
                    $status = 'ล็อกช่วงพักกลางวัน';
                }
            }
            if ($code === 'end_by_17' && $lateEnd) {
                $ok = false;
                $status = 'วันศุกร์เลิก 18:00 น. (ผ่อนปรนเป็นข้อแนะนำ)';
            }
            if ($code === 'split_even') {
                $status = 'วิชา 4 ชม. แบ่ง 2+2 · วิชา 5 ชม. แบ่ง 3+2';
            }
            if ($code === 'max_segments' && $segmentFail) {
                $ok = false;
                $status = 'มีวิชาแบ่งเกิน 3 ส่วน';
            }
            if ($code === 'travel') {
                $status = $applied === 'A'
                    ? 'จันทร์ย้ายวิทยาเขตช่วงพักกลางวัน ใช้เวลา ~8 นาที'
                    : 'ไม่มีคาบติดกันที่ต้องย้ายวิทยาเขต';
            }
            if ($code === '') {
                $status = 'ตรวจแล้ว';
            }
            $hourSide = self::teacherHourSide($policy);
            if ($hourSide !== null) {
                if (($policy['policy_type'] ?? '') !== 'required') {
                    $status = 'ข้อแนะนำ ลงคาบนอกช่วงชั่วโมงของครูได้';
                } else {
                    $problems = self::teacherHourProblems($subjects, $teachers, $teacherLoads, $hourSide);
                    if ($problems === []) {
                        $status = 'ชั่วโมงสอนของครูอยู่ในช่วงที่กำหนด';
                    } else {
                        $ok = false;
                        $status = implode(' · ', array_slice($problems, 0, 3));
                        if (count($problems) > 3) {
                            $status .= ' · และอีก ' . (count($problems) - 3) . ' รายการ';
                        }
                    }
                }
            }
            $compliance[] = [
                'no' => $index,
                'short' => $policy['short_text'],
                'status' => $status,
                'ok' => $ok,
            ];
        }

        $doneNote = $applied === 'B'
            ? 'ผ่อนปรนนโยบายข้อ 4 เป็นข้อแนะนำ วิทยาศาสตร์ลงวันศุกร์ 15:00–18:00 น.'
            : 'ปฏิบัติตามข้อบังคับครบทุกข้อ ย้ายรายการที่ลงด้วยมือ 1 รายการตามข้อแนะนำ';

        return [
            'group' => $group,
            'level' => $level,
            'phase' => $phase,
            'placed' => $placed,
            'need' => $need,
            'cells' => $cells,
            'twin_spans' => $twinSpans,
            'blocks' => $blocks,
            'hours' => $hours,
            'pick' => $pickModel,
            'selected' => $selected,
            'show_report' => $phase === 'partial',
            'unplaced' => $unplaced,
            'suggestions' => $suggestions,
            'show_done' => $phase === 'done' && $need > 0 && $placed >= $need,
            'done_note' => $doneNote,
            'show_compliance' => $phase === 'partial' || $phase === 'done',
            'compliance' => $compliance,
            'can_edit' => $canEdit,
            'twin_names' => array_values(array_map('strval', is_array($twin['names'] ?? null) ? $twin['names'] : [])),
            'periods' => array_map(
                static fn (int $i): array => ['no' => $i + 1, 'time' => self::TIMES[$i], 'column' => $i + 2],
                range(0, $lastPeriod - 1)
            ),
        ];
    }

    private static function greedy(array $subjects, array $entries, string $level, bool $lockLunch = true, array $twinHours = [], int $maxPeriod = 9): array
    {
        foreach ($subjects as $subject) {
            $guard = 0;
            while (self::covered($subject, $entries, $twinHours) < self::need($subject) && $guard < 30) {
                $guard++;
                if (self::segmentCount($entries, (int) $subject['id']) >= 3) {
                    break;
                }
                $left = self::need($subject) - self::covered($subject, $entries, $twinHours);
                $placed = false;
                foreach ([$left >= 2 ? 2 : 1, 1] as $length) {
                    if ($length < 1 || $length > $left) {
                        continue;
                    }
                    $slot = self::findSlot($entries, $level, $length, $lockLunch, $maxPeriod);
                    if ($slot === null) {
                        continue;
                    }
                    $entries[] = self::make((int) $subject['id'], $slot[0], $slot[1], $length, 0, null, 0);
                    $placed = true;
                    break;
                }
                if (!$placed) {
                    break;
                }
            }
        }
        return $entries;
    }

    private static function findSlot(array $entries, string $level, int $length, bool $lockLunch = true, int $maxPeriod = 9): ?array
    {
        for ($day = 0; $day < 5; $day++) {
            for ($period = 1; $period <= self::LAST_PERIOD; $period++) {
                $ok = true;
                for ($offset = 0; $offset < $length; $offset++) {
                    $slot = $period + $offset;
                    if ($slot > self::LAST_PERIOD || self::blocked($level, $slot, $lockLunch, $maxPeriod) || self::overlaps($entries, $day, $slot, 1)) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    return [$day, $period];
                }
            }
        }
        return null;
    }

    private static function partialPattern(): array
    {
        return [
            ['day' => 0, 'start' => 3, 'length' => 1, 'key' => 'math'],
            ['day' => 0, 'start' => 5, 'length' => 2, 'key' => 'gfx'],
            ['day' => 1, 'start' => 2, 'length' => 2, 'key' => 'eng'],
            ['day' => 1, 'start' => 5, 'length' => 2, 'key' => 'prog'],
            ['day' => 2, 'start' => 1, 'length' => 3, 'key' => 'comp'],
            ['day' => 3, 'start' => 1, 'length' => 2, 'key' => 'os'],
            ['day' => 3, 'start' => 3, 'length' => 1, 'key' => 'math'],
            ['day' => 3, 'start' => 5, 'length' => 2, 'key' => 'os'],
            ['day' => 4, 'start' => 1, 'length' => 3, 'key' => 'gfx'],
        ];
    }

    private static function finalA(): array
    {
        return [
            ['day' => 0, 'start' => 1, 'length' => 3, 'key' => 'sci', 'warning' => 'ย้ายวิทยาเขตหลังคาบนี้ 1.8 กม. (~8 นาที) มีพักกลางวันรองรับ'],
            ['day' => 0, 'start' => 5, 'length' => 2, 'key' => 'gfx'],
            ['day' => 0, 'start' => 7, 'length' => 1, 'key' => 'math'],
            ['day' => 1, 'start' => 1, 'length' => 1, 'key' => 'thai', 'manual' => 1],
            ['day' => 1, 'start' => 2, 'length' => 2, 'key' => 'eng'],
            ['day' => 1, 'start' => 5, 'length' => 2, 'key' => 'prog', 'manual' => 1, 'moved' => 1],
            ['day' => 2, 'start' => 1, 'length' => 3, 'key' => 'comp'],
            ['day' => 2, 'start' => 7, 'length' => 2, 'key' => 'scout', 'manual' => 1],
            ['day' => 3, 'start' => 1, 'length' => 2, 'key' => 'os'],
            ['day' => 3, 'start' => 3, 'length' => 1, 'key' => 'math'],
            ['day' => 3, 'start' => 5, 'length' => 2, 'key' => 'os'],
            ['day' => 3, 'start' => 7, 'length' => 2, 'key' => 'prog'],
            ['day' => 4, 'start' => 1, 'length' => 3, 'key' => 'gfx'],
        ];
    }

    private static function byKey(array $subjects): array
    {
        $map = [];
        foreach ($subjects as $subject) {
            if (!empty($subject['demo_key'])) {
                $map[$subject['demo_key']] = $subject;
            }
        }
        return $map;
    }

    private static function teacherHourSide(array $policy): ?string
    {
        $code = (string) ($policy['code'] ?? '');
        if ($code === 'teacher_hours') {
            return 'both';
        }
        if ($code === 'teacher_min_hours') {
            return 'min';
        }
        if ($code === 'teacher_max_hours') {
            return 'max';
        }
        $text = (string) ($policy['short_text'] ?? '') . ' ' . (string) ($policy['body'] ?? '');
        if (!preg_match('/ครู/u', $text) || !preg_match('/ชั่วโมง|ชม\./u', $text)) {
            return null;
        }
        $min = preg_match('/ต่ำสุด|ไม่ต่ำ|อย่างน้อย|ขั้นต่ำ|ไม่น้อย/u', $text) === 1;
        $max = preg_match('/สูงสุด|ไม่เกิน|อย่างมาก|ขั้นสูง/u', $text) === 1;
        if ($min && $max) {
            return 'both';
        }
        if ($min) {
            return 'min';
        }
        if ($max) {
            return 'max';
        }
        return null;
    }

    private static function teacherHourProblems(array $subjects, array $teachers, array $loads, string $side): array
    {
        $byId = [];
        foreach ($teachers as $teacher) {
            $byId[(int) $teacher['id']] = $teacher;
        }
        $problems = [];
        $seen = [];
        foreach ($subjects as $subject) {
            $teacherId = (int) ($subject['teacher_id'] ?? 0);
            if ($teacherId <= 0 || isset($seen[$teacherId])) {
                continue;
            }
            $seen[$teacherId] = true;
            $teacher = $byId[$teacherId] ?? null;
            if ($teacher === null) {
                continue;
            }
            $got = (int) ($loads[$teacherId] ?? 0);
            $min = (int) ($teacher['min_hours'] ?? 0);
            $max = (int) $teacher['max_hours'];
            $name = (string) $teacher['name'];
            if (($side === 'max' || $side === 'both') && $got > $max) {
                $problems[] = $name . ' ' . $got . '/' . $max . ' ชม.';
            }
            if (($side === 'min' || $side === 'both') && $min > 0 && $got < $min) {
                $problems[] = $name . ' ยังไม่ถึง ' . $min . ' ชม.';
            }
        }
        return $problems;
    }

    private static function findSubject(array $subjects, int $id): ?array
    {
        foreach ($subjects as $subject) {
            if ((int) $subject['id'] === $id) {
                return $subject;
            }
        }
        return null;
    }

    public static function plain(array $entry): array
    {
        return [
            'id' => isset($entry['id']) ? (int) $entry['id'] : null,
            'subject_id' => (int) ($entry['subject_id'] ?? 0),
            'day' => (int) ($entry['day'] ?? $entry['day_index'] ?? 0),
            'start' => (int) ($entry['start'] ?? $entry['start_period'] ?? 0),
            'length' => (int) ($entry['length'] ?? $entry['length_periods'] ?? 0),
            'manual' => (int) ($entry['manual'] ?? $entry['is_manual'] ?? 0),
            'warning' => $entry['warning'] ?? null,
            'moved' => (int) ($entry['moved'] ?? 0),
            'source' => (string) ($entry['source'] ?? 'app'),
            'teacher_id' => $entry['teacher_id'] ?? null,
            'teacher_name' => $entry['teacher_name'] ?? null,
            'co_teachers' => $entry['co_teachers'] ?? null,
            'room_code' => $entry['room_code'] ?? null,
        ];
    }

    private static function make(int $subjectId, int $day, int $start, int $length, int $manual, ?string $warning, int $moved): array
    {
        return [
            'id' => null,
            'subject_id' => $subjectId,
            'day' => $day,
            'start' => $start,
            'length' => $length,
            'manual' => $manual,
            'warning' => $warning,
            'moved' => $moved,
            'teacher_id' => null,
        ];
    }

    private static function used(array $entries, int $subjectId): int
    {
        $total = 0;
        foreach ($entries as $entry) {
            if ((int) $entry['subject_id'] === $subjectId) {
                $total += (int) $entry['length'];
            }
        }
        return $total;
    }

    private static function hourMap(array $hours): array
    {
        $map = [];
        foreach ($hours as $code => $count) {
            $code = trim((string) $code);
            if ($code === '') {
                continue;
            }
            $map[$code] = max(0, (int) $count);
        }
        return $map;
    }

    private static function covered(array $subject, array $entries, array $twinHours): int
    {
        $code = trim((string) ($subject['code'] ?? ''));
        $twin = $code === '' ? 0 : (int) ($twinHours[$code] ?? 0);
        return self::used($entries, (int) $subject['id']) + $twin;
    }

    private static function remaining(array $subjects, array $entries, array $twinHours = []): int
    {
        $left = 0;
        foreach ($subjects as $subject) {
            $left += max(0, self::need($subject) - self::covered($subject, $entries, $twinHours));
        }
        return $left;
    }

    private static function overlaps(array $entries, int $day, int $start, int $length): bool
    {
        $end = $start + $length;
        foreach ($entries as $entry) {
            if ((int) $entry['day'] !== $day) {
                continue;
            }
            $entryStart = (int) $entry['start'];
            $entryEnd = $entryStart + (int) $entry['length'];
            if ($start < $entryEnd && $entryStart < $end) {
                return true;
            }
        }
        return false;
    }

    private static function segmentCount(array $entries, int $subjectId): int
    {
        $count = 0;
        foreach ($entries as $entry) {
            if ((int) $entry['subject_id'] === $subjectId) {
                $count++;
            }
        }
        return $count;
    }
}
