<?php
declare(strict_types=1);

/** หน้า /claims เบิกค่าสอนเกินภาระงาน */

function claims_term(int $schoolId): array
{
    $context = schedule_context($schoolId);
    $termId = (int) ($context['term']['id'] ?? 0);
    return ['terms' => $context['terms'], 'term' => $termId > 0 ? schedule_term_row($schoolId, $termId) : null];
}

function claims_url(array $query): string
{
    return '/claims?' . http_build_query(array_filter($query, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== 0));
}

function claims_date(string $value): string
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) !== 1 || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        throw new RuntimeException('วันที่ไม่ถูกต้อง');
    }
    return $value;
}

function page_claims(): void
{
    $user = Auth::requireUser();
    $schoolId = SchoolContext::id();
    $admin = Claims::isAdmin($user);
    $data = ['currentPage' => 'claims', 'admin' => $admin, 'problem' => '', 'dept' => '', 'period' => null];
    if ($schoolId <= 0 || !Claims::ready()) {
        render('claims', ['problem' => $schoolId <= 0 ? 'เลือกสถานศึกษาก่อน' : 'ต้องปรับปรุงฐานข้อมูลก่อน (ตั้งค่า › ฐานข้อมูล)'] + $data);
        return;
    }
    ['terms' => $terms, 'term' => $term] = claims_term($schoolId);
    $depts = Claims::depts($user, $schoolId);
    $tab = (string) ($_GET['tab'] ?? 'summary');
    if (!in_array($tab, $admin ? ['summary', 'lessons', 'changes', 'split', 'groups', 'settings'] : ['summary', 'lessons', 'changes', 'split', 'groups'], true)) {
        $tab = 'summary';
    }
    $data += ['terms' => $terms, 'term' => $term, 'depts' => $depts, 'tab' => $tab];
    if ($term === null || ($depts === [] && !$admin)) {
        render('claims', ['problem' => $term === null ? 'ยังไม่มีภาคเรียน' : 'บัญชีนี้ยังไม่ได้เป็นตัวแทนแผนก ให้ผู้ดูแลหรืองานวิชาการมอบหมายที่ เบิกค่าสอน › ตั้งค่า'] + $data);
        return;
    }
    $termId = (int) $term['id'];
    $own = $user['teacher_id'] !== null ? trim((string) (Claims::teacher($schoolId, (int) $user['teacher_id'])['dept'] ?? '')) : '';
    $dept = (string) ($_GET['dept'] ?? $_SESSION['claim_dept'][$schoolId] ?? $own);
    if (!in_array($dept, $depts, true)) {
        $dept = in_array($own, $depts, true) ? $own : ($depts[0] ?? '');
    }
    $_SESSION['claim_dept'][$schoolId] = $dept;
    $periods = Claims::periods($schoolId, $termId, $dept);
    $period = null;
    foreach ($periods as $item) {
        if ($period === null || (int) $item['id'] === (int) ($_GET['period'] ?? 0)) {
            $period = $item;
        }
        if ((int) $item['id'] === (int) ($_GET['period'] ?? 0)) {
            break;
        }
    }
    if ((int) ($_GET['period'] ?? 0) === 0 && $periods !== []) {
        $period = $periods[count($periods) - 1];
    }
    $settings = Claims::settings($schoolId, $termId);
    $data = ['dept' => $dept, 'periods' => $periods, 'period' => $period, 'settings' => $settings, 'started' => !empty($term['start_date'])] + $data;
    if ($tab === 'settings') {
        $teachers = Repo::teachers($schoolId);
        $everyone = Claims::allTeachers($schoolId);
        $teaching = Claims::lessons($schoolId, $term);
        $data += ['allTeachers' => $everyone, 'noDept' => array_values(array_filter($everyone, static fn (array $teacher): bool => $teacher['dept'] === '' && isset($teaching[(int) $teacher['id']]))), 'delegates' => Claims::delegates($schoolId), 'rvcHolidays' => Claims::rvcHolidays($schoolId), 'holidays' => array_filter(Claims::holidays($schoolId), static fn (string $date): bool => $date >= date('Y-m-d', strtotime(($term['start_date'] ?: date('Y-m-d')) . ' -7 days')), ARRAY_FILTER_USE_KEY), 'posts' => PrintSheet::posts($teachers, $dept)];
    } elseif ($tab === 'lessons') {
        $data += claims_lessons_data($schoolId, $term, $dept);
    } elseif ($period !== null && $data['started']) {
        $data['doc'] = Claims::documents($schoolId, $term, $period);
        if ($tab === 'summary') {
            $data['periodDocs'] = array_map(static fn (array $item): array => ['period' => $item, 'doc' => $item === $period ? $data['doc'] : Claims::documents($schoolId, $term, $item)], $periods);
        }
        if ($tab === 'changes') {
            $data += claims_changes_data($schoolId, $term, $period, $dept);
        } elseif ($tab === 'groups') {
            $groups = [];
            $loose = [];
            $names = array_column(Claims::teachersOf($schoolId, $dept), 'name', 'id');
            foreach (array_intersect_key(Claims::lessons($schoolId, $term), $names) as $teacherId => $lessons) {
                foreach ($lessons as $lesson) {
                    $groups += $lesson['groups'];
                    if ($lesson['groups'] === [] && $lesson['loose_key'] !== '') {
                        $groups[$lesson['loose_key']] = $lesson['loose'];
                        $loose[$lesson['loose_key']] = $lesson['code'] . ' · ' . $names[$teacherId] . ' (ไม่มีกลุ่มเรียน)';
                    }
                }
            }
            ksort($groups, SORT_NATURAL);
            $data += ['groups' => $groups, 'loose' => $loose, 'typed' => Claims::groupCounts($schoolId, $termId)];
        } elseif ($tab === 'split') {
            $data += ['plans' => Claims::plans($schoolId, $termId), 'teacherId' => (int) ($_GET['teacher'] ?? ($data['doc']['people'][0]['id'] ?? 0))];
        }
    }
    render('claims', $data);
}

/** คาบสอนทั้งภาคเรียนของครูที่เลือก กับคาบที่ระบุว่าไม่คิดเบิก */
function claims_lessons_data(int $schoolId, array $term, string $dept): array
{
    $teachers = Claims::teachersOf($schoolId, $dept);
    $ids = array_map('intval', array_column($teachers, 'id'));
    $teacherId = (int) ($_GET['teacher'] ?? 0);
    $lessons = Claims::lessons($schoolId, $term);
    if (!in_array($teacherId, $ids, true)) {
        $teacherId = array_values(array_filter($ids, static fn (int $id): bool => isset($lessons[$id])))[0] ?? $ids[0] ?? 0;
    }
    $groups = [];
    foreach ($lessons as $list) {
        foreach ($list as $lesson) {
            $groups += $lesson['level'] === 4 ? $lesson['groups'] : [];
        }
    }
    foreach (Repo::groups($schoolId) as $group) {
        if ((int) $group['term_id'] === (int) $term['id'] && $group['level'] === 'ป.ตรี') {
            $groups[Overload::groupName((string) $group['name'])] = 0;
        }
    }
    ksort($groups, SORT_NATURAL);
    $mine = $lessons[$teacherId] ?? [];
    return [
        'deptTeachers' => $teachers, 'teacherId' => $teacherId, 'teacherLessons' => $mine, 'degreeGroups' => array_keys($groups),
        'staleExempts' => array_diff_key(Claims::exempts($schoolId, (int) $term['id'])[$teacherId] ?? [], array_flip(array_column($mine, 'hash'))),
    ];
}

/** คาบที่ครูในแผนกไม่อยู่ในงวดนี้ พร้อมวิธีจัดการที่บันทึกไว้ */
function claims_changes_data(int $schoolId, array $term, array $period, string $dept): array
{
    $from = Overload::monday((string) $term['start_date'], (int) $period['week_from']);
    $to = Overload::addDays(Overload::monday((string) $term['start_date'], (int) $period['week_to']), 4);
    $absences = Claims::absences($schoolId, $from, $to);
    $lessons = Claims::lessons($schoolId, $term);
    $holidays = Claims::holidays($schoolId);
    $settings = Claims::settings($schoolId, (int) $term['id']);
    $saved = [];
    $asPartner = [];
    foreach (Claims::changes($schoolId, (int) $term['id']) as $row) {
        $saved[$row['teacher_id'] . '|' . $row['lesson_date'] . '|' . $row['start_period']] = $row;
        if ($row['lesson_date'] >= $from && $row['lesson_date'] <= $to) {
            $asPartner[(int) ($row['partner_id'] ?? 0)][] = $row;
        }
    }
    $away = [];
    $received = [];
    foreach (Claims::teachersOf($schoolId, $dept) as $teacher) {
        $id = (int) $teacher['id'];
        array_push($received, ...($asPartner[$id] ?? []));
        $dates = $absences[$id] ?? [];
        ksort($dates);
        foreach ($dates as $date => $absence) {
            $week = intdiv((int) round((strtotime($date) - strtotime($from)) / 86400), 7) + (int) $period['week_from'];
            foreach ($lessons[$id] ?? [] as $lesson) {
                if (isset($holidays[$date]) || ($lesson['exempt']['mode'] ?? '') === 'skip' || $lesson['day'] !== (int) date('N', strtotime($date)) - 1 || $week < (int) ($settings['opens'][$lesson['level']] ?? 1)) {
                    continue;
                }
                $away[] = ['teacher_id' => $id, 'teacher' => $teacher['name'], 'date' => $date, 'absence' => $absence, 'lesson' => $lesson, 'change' => $saved[$id . '|' . $date . '|' . $lesson['start']] ?? null];
            }
        }
    }
    return [
        'away' => $away, 'received' => $received, 'from' => $from, 'to' => $to,
        'typedAbsences' => Claims::typedAbsences($schoolId, $dept, $from, $to),
        'deptTeachers' => Claims::teachersOf($schoolId, $dept), 'allTeachers' => Claims::allTeachers($schoolId),
        'edit' => (string) ($_GET['lesson'] ?? ''),
    ];
}

function page_claims_post(): void
{
    $user = Auth::requireUser();
    $schoolId = SchoolContext::id();
    $admin = Claims::isAdmin($user);
    $dept = post_string('dept');
    $tab = post_string('tab');
    $periodId = (int) post_string('period');
    $back = ['term' => (int) post_string('term'), 'dept' => $dept, 'period' => $periodId, 'tab' => $tab];
    $anchor = '';
    try {
        $term = schedule_term_row($schoolId, (int) post_string('term'));
        if ($term === null || !Claims::ready()) {
            throw new RuntimeException('ไม่พบภาคเรียน');
        }
        $termId = (int) $term['id'];
        $action = post_string('action');
        if (in_array($action, ['settings', 'holiday', 'delegate', 'teacher_dept', 'reopen'], true)) {
            if (!$admin) {
                throw new RuntimeException('ส่วนนี้แก้ได้เฉพาะผู้ดูแลและงานวิชาการ');
            }
        } elseif (!in_array($dept, Claims::depts($user, $schoolId), true)) {
            throw new RuntimeException('ไม่มีสิทธิ์ทำเอกสารเบิกของแผนกนี้');
        }
        if (!in_array($action, ['settings', 'holiday', 'delegate', 'teacher_dept'], true) && empty($term['start_date'])) {
            throw new RuntimeException('ตั้งวันเปิดภาคเรียนก่อน');
        }
        $period = $periodId > 0 ? Claims::period($schoolId, $periodId) : null;
        if ($period !== null && ((int) $period['term_id'] !== $termId || $period['dept'] !== $dept)) {
            throw new RuntimeException('ไม่พบงวดเบิก');
        }
        // ครูต้องอยู่ในแผนกที่ผู้ใช้ดูแล
        $ownTeacher = static function () use ($schoolId, $dept): array {
            $teacher = Claims::teacher($schoolId, (int) post_string('teacher_id'));
            if ($teacher === null || trim((string) $teacher['dept']) !== $dept) {
                throw new RuntimeException('เลือกครูในแผนก');
            }
            return $teacher;
        };
        $needOpen = static function () use ($period): array {
            if ($period === null || $period['closed_at'] !== null) {
                throw new RuntimeException($period === null ? 'ไม่พบงวดเบิก' : 'งวดนี้ปิดแล้ว ต้องยกเลิกการปิดงวดก่อนจึงแก้ได้');
            }
            return $period;
        };
        switch ($action) {
            case 'period':
                if ($periodId > 0) {
                    $needOpen();
                }
                $back['period'] = Claims::savePeriod($schoolId, $termId, $dept, $periodId, (int) post_string('week_from'), (int) post_string('week_to'), claims_date(post_string('doc_date')));
                flash('บันทึกงวดเบิกแล้ว');
                break;
            case 'period_delete':
                Claims::deletePeriod($schoolId, (int) $needOpen()['id']);
                $back['period'] = 0;
                flash('ลบงวดเบิกแล้ว ข้อมูลการลา สอนแทน และการแบ่งคาบยังอยู่');
                break;
            case 'close':
                Claims::setClosed($schoolId, $periodId, Claims::documents($schoolId, $term, $needOpen()), (int) $user['id']);
                flash('ปิดงวดแล้ว เอกสารที่พิมพ์จะเหมือนเดิมแม้ตารางสอนเปลี่ยน');
                break;
            case 'reopen':
                Claims::setClosed($schoolId, $periodId, null, (int) $user['id']);
                flash('เปิดงวดให้แก้ไขแล้ว');
                break;
            case 'absence':
                $from = claims_date(post_string('start_date'));
                Claims::addAbsence($schoolId, $term, $ownTeacher(), (int) post_string('type_id'), $from, post_string('end_date') !== '' ? claims_date(post_string('end_date')) : $from, (int) $user['id']);
                flash('บันทึกการลาแล้ว คาบในวันนั้นจะไม่นับจนกว่าจะจัดสอนแทน ชดเชย หรือสลับคาบ');
                break;
            case 'absence_delete':
                Claims::deleteAbsence($schoolId, $term, $dept, (int) post_string('id'));
                flash('ลบรายการลาแล้ว');
                break;
            case 'change':
                $teacher = $ownTeacher();
                $date = claims_date(post_string('lesson_date'));
                $start = (int) post_string('start_period');
                $back['lesson'] = $teacher['id'] . '|' . $date . '|' . $start;
                Claims::saveChange($schoolId, $term, $teacher, $date, $start, [
                    'kind' => post_string('kind'), 'partner_id' => (int) post_string('partner_id'),
                    'other_date' => post_string('other_date') !== '' ? claims_date(post_string('other_date')) : '', 'other_start' => (int) post_string('other_start'),
                ], (int) $user['id']);
                unset($back['lesson']);
                flash('บันทึกแล้ว');
                break;
            case 'change_delete':
                Claims::deleteChange($schoolId, $term, $dept, (int) post_string('id'));
                flash('ยกเลิกรายการแล้ว คาบนั้นกลับไปเป็นคาบที่ไม่นับ');
                break;
            case 'extra':
            case 'extra_delete':
            case 'exempt':
            case 'exempt_delete':
                $teacher = $ownTeacher();
                $back['teacher'] = (int) $teacher['id'];
                if ($action === 'extra') {
                    $students = post_string('students');
                    if ($students !== '' && (preg_match('/^\d{1,3}$/', $students) !== 1 || (int) $students < 1)) {
                        throw new RuntimeException('จำนวนผู้เรียนต้องเป็นตัวเลข');
                    }
                    Claims::addExtra($schoolId, $term, $teacher, [
                        'day' => (int) post_string('day'), 'start' => (int) post_string('start_period'), 'hours' => (int) post_string('length_periods'), 'code' => post_string('subject_code'),
                        'name' => post_string('subject_name'), 'group' => post_string('group_name'), 'students' => $students === '' ? null : (int) $students,
                    ], (int) $user['id']);
                    flash('เพิ่มคาบสอนแล้ว');
                } elseif ($action === 'extra_delete') {
                    Claims::deleteExtra($schoolId, $termId, (int) $teacher['id'], (int) post_string('id'));
                    flash('ลบคาบที่เพิ่มไว้แล้ว');
                } elseif ($action === 'exempt') {
                    Claims::saveExempt($schoolId, $term, $teacher, post_string('lesson'), post_string('mode'), post_string('reason'), (int) $user['id']);
                    flash('บันทึกคาบที่ไม่คิดเบิกแล้ว');
                } else {
                    Claims::deleteExempt($schoolId, $termId, (int) $teacher['id'], post_string('hash'));
                    flash('ลบรายการยกเว้นแล้ว');
                }
                break;
            case 'groups':
                $needOpen();
                foreach ((array) ($_POST['students'] ?? []) as $index => $value) {
                    $group = trim((string) ($_POST['group'][$index] ?? ''));
                    $value = trim((string) $value);
                    if ($group === '' || ($value !== '' && preg_match('/^\d{1,3}$/', $value) !== 1)) {
                        throw new RuntimeException('จำนวนผู้เรียนต้องเป็นตัวเลข');
                    }
                    Claims::saveGroupCount($schoolId, $termId, mb_substr($group, 0, 190), $value === '' ? null : (int) $value);
                }
                flash('บันทึกจำนวนผู้เรียนแล้ว');
                $back += $tab === 'split' ? ['teacher' => (int) post_string('teacher_id')] : [];
                $anchor = $tab === 'summary' ? '#teacher-' . (int) post_string('teacher_id') : '';
                break;
            case 'quota':
            case 'plan':
            case 'plan_reset':
                $open = $needOpen();
                $teacher = $ownTeacher();
                $id = (int) $teacher['id'];
                $back['teacher'] = $id;
                $base = Claims::plans($schoolId, $termId)[$id][0] ?? ['quota' => null, 'hours' => null];
                $week = $action === 'quota' ? 0 : (int) post_string('week');
                if ($week !== 0 && ($week < (int) $open['week_from'] || $week > (int) $open['week_to'])) {
                    throw new RuntimeException('สัปดาห์นี้ไม่อยู่ในงวด');
                }
                if ($action === 'plan_reset') {
                    Claims::savePlan($schoolId, $termId, $id, $week, $week === 0 ? $base['quota'] : null, null);
                    flash('กลับไปใช้ค่าที่ระบบเสนอแล้ว');
                    break;
                }
                $quota = post_string('quota');
                if ($quota !== '' && (preg_match('/^\d{1,2}$/', $quota) !== 1 || (int) $quota > 60)) {
                    throw new RuntimeException('ภาระงานปกติต้องเป็นตัวเลขไม่เกิน 60');
                }
                $quota = $quota === '' ? null : (int) $quota;
                if ($action === 'quota') {
                    Claims::savePlan($schoolId, $termId, $id, 0, $quota, $base['hours']);
                    flash('บันทึกภาระงานปกติของครูแล้ว');
                    break;
                }
                $hours = [];
                foreach ((array) ($_POST['hours'] ?? []) as $key => $value) {
                    if (preg_match('/^(c\d+|\d-\d{1,2}-.{1,32})$/u', (string) $key) === 1 && (int) $value > 0) {
                        $hours[(string) $key] = min(12, (int) $value);
                    }
                }
                if (post_string('as_base') === '1') {
                    // คาบที่รับแทนเกิดครั้งเดียว ไม่อยู่ในค่าประจำ
                    $hours = array_filter($hours, static fn (string $key): bool => $key[0] !== 'c', ARRAY_FILTER_USE_KEY);
                    Claims::savePlan($schoolId, $termId, $id, 0, $base['quota'], $hours);
                    Claims::savePlan($schoolId, $termId, $id, $week, $quota, null);
                    flash('บันทึกเป็นค่าประจำแล้ว ใช้กับทุกสัปดาห์ที่ไม่ได้กำหนดเอง');
                    break;
                }
                Claims::savePlan($schoolId, $termId, $id, $week, $quota, $hours);
                flash('บันทึกการแบ่งคาบของสัปดาห์ที่ ' . $week . ' แล้ว');
                break;
            case 'settings':
                claims_save_settings($schoolId, $termId, $term);
                flash('บันทึกการตั้งค่าแล้ว');
                break;
            case 'holiday':
                Claims::saveHoliday($schoolId, $termId, claims_date(post_string('date')), post_string('name'));
                flash(post_string('name') !== '' ? 'บันทึกวันหยุดแล้ว' : 'ลบวันหยุดแล้ว');
                break;
            case 'delegate':
                Claims::setDelegate($schoolId, post_string('for_dept'), (int) post_string('teacher_id'), post_string('on') === '1');
                flash('บันทึกตัวแทนแผนกแล้ว');
                break;
            case 'teacher_dept':
                Claims::setTeacherDept($schoolId, (int) post_string('teacher_id'), post_string('for_dept'));
                flash('บันทึกแผนกของครูแล้ว');
                break;
            default:
                throw new RuntimeException('คำสั่งไม่ถูกต้อง');
        }
    } catch (RuntimeException $exception) {
        if ($exception instanceof PDOException) {
            throw $exception;
        }
        flash($exception->getMessage(), 'err');
    }
    redirect(claims_url($back) . $anchor);
}

function claims_save_settings(int $schoolId, int $termId, array $term): void
{
    $settings = Claims::settings($schoolId, $termId);
    $number = static function (string $key, float $min, float $max): float {
        $value = str_replace(',', '', post_string($key));
        if (!is_numeric($value) || (float) $value < $min || (float) $value > $max) {
            throw new RuntimeException('ตัวเลขในการตั้งค่าไม่ถูกต้อง');
        }
        return (float) $value;
    };
    foreach (array_keys(Overload::LEVELS) as $level) {
        $settings['rates'][$level] = $number('rate_' . $level, 0, 10000);
        $settings['full'][$level] = (int) $number('full_' . $level, 1, 200);
        $settings['opens'][$level] = (int) $number('opens_' . $level, 1, 30);
    }
    foreach (['quota' => 60, 'quota_partial' => 60, 'cap' => 60] as $key => $max) {
        $settings[$key] = (int) $number($key, 0, $max);
    }
    $settings['holiday_rule'] = isset(Overload::HOLIDAY_RULES[post_string('holiday_rule')]) ? post_string('holiday_rule') : 'prorate';
    foreach (array_keys($settings['signers']) as $post) {
        $settings['signers'][$post] = mb_substr(post_string('signer_' . $post), 0, 150);
    }
    if (post_string('dept') !== '') {
        $settings['heads'][post_string('dept')] = mb_substr(post_string('signer_head'), 0, 150);
    }
    $settings['heads'] = array_filter($settings['heads']);
    // วันเปิดที่มาจาก RVC-ONE แก้ที่ต้นทาง
    $start = ($term['dates_source'] ?? 'app') === 'rvc' ? (string) $term['start_date'] : claims_date(post_string('start_date'));
    if ($start !== (string) ($term['start_date'] ?? '')) {
        Database::pdo()->prepare('UPDATE terms SET start_date = :start WHERE id = :id AND school_id = :school_id')->execute(['start' => $start, 'id' => $termId, 'school_id' => $schoolId]);
    }
    Claims::saveSettings($schoolId, $termId, $settings);
}

function page_claims_print(): void
{
    $user = Auth::requireUser();
    $schoolId = SchoolContext::id();
    $period = $schoolId > 0 && Claims::ready() ? Claims::period($schoolId, (int) ($_GET['period'] ?? 0)) : null;
    $term = $period !== null ? schedule_term_row($schoolId, (int) $period['term_id']) : null;
    if ($period === null || $term === null || empty($term['start_date'])) {
        flash('ไม่พบงวดเบิก', 'err');
        redirect('/claims');
    }
    if (!in_array($period['dept'], Claims::depts($user, $schoolId), true)) {
        http_response_code(403);
        render('forbidden', ['currentPage' => '']);
        return;
    }
    $doc = Claims::documents($schoolId, $term, $period);
    $teacherId = (int) ($_GET['teacher'] ?? 0);
    $what = (string) ($_GET['what'] ?? 'all');
    $people = array_values(array_filter($doc['people'], static fn (array $person): bool => $teacherId > 0 ? (int) $person['id'] === $teacherId : (float) $person['summary']['total'] > 0));
    render('claims_print', [
        'currentPage' => 'claims', 'doc' => $doc, 'period' => $period, 'people' => $what === 'memo' ? [] : $people,
        'memo' => $teacherId === 0 && $what !== 'teachers', 'back' => claims_url(['term' => (int) $term['id'], 'dept' => $period['dept'], 'period' => (int) $period['id']]),
    ]);
}
