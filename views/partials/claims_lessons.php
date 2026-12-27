<?php
$mine = $teacherLessons;
$exemptText = static fn (array $exempt): string => Overload::EXEMPTS[$exempt['mode']] . ($exempt['reason'] !== '' ? ' (' . $exempt['reason'] . ')' : '');
?>
<section class="card">
    <header class="card-head">
        <strong>คาบสอนที่ใช้คิดค่าสอน</strong>
        <form method="get" action="<?= $action ?>" class="row-actions">
            <?php foreach (['tab' => 'lessons'] + $base as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= e((string) $value) ?>"><?php endforeach; ?>
            <select name="teacher" aria-label="ครู" onchange="this.form.submit()"><?php foreach ($deptTeachers as $item): ?><option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $teacherId ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select>
        </form>
    </header>
    <p class="hint">มีผลทั้งภาคเรียนกับทุกงวดที่ยังไม่ปิด งวดที่ปิดแล้วไม่เปลี่ยน</p>
    <?php if ($mine === []): ?><p class="empty">ครูคนนี้ยังไม่มีคาบสอนในภาคเรียนนี้</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>วัน เวลา</th><th>วิชา</th><th class="num">ผู้เรียน</th><th>การคิดเบิก</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($mine as $lesson): ?>
            <tr class="<?= ($lesson['exempt']['mode'] ?? '') === 'skip' ? 'is-off' : '' ?>">
                <td><?= e(ScheduleEngine::DAYS[$lesson['day']]) ?><small><?= e($span($lesson['start'], $lesson['hours'])) ?></small></td>
                <td><?= e($lesson['code'] . ' ' . $lesson['name']) ?><small><?= e($lesson['groups'] !== [] ? implode(',', array_keys($lesson['groups'])) : 'ไม่มีกลุ่มเรียน') ?><?= $lesson['extra_id'] > 0 ? ' · เพิ่มเอง' : '' ?></small></td>
                <td class="num"><?= $lesson['groups'] !== [] ? array_sum($lesson['groups']) : $lesson['loose'] ?></td>
                <td>
                    <?php if ($lesson['exempt'] !== null): ?>
                    <?= e($exemptText($lesson['exempt'])) ?>
                    <?php else: ?>
                    <details class="claim-exempt"><summary>คิดตามปกติ · ระบุว่าไม่คิดเบิก</summary>
                        <form method="post" action="<?= $action ?>">
                            <?= $hidden('exempt', ['teacher_id' => $teacherId, 'lesson' => $lesson['key']]) ?>
                            <select name="mode" aria-label="วิธีคิด"><?php foreach (Overload::EXEMPTS as $mode => $label): ?><option value="<?= $mode ?>"><?= e($label) ?></option><?php endforeach; ?></select>
                            <input name="reason" list="exempt-reasons" maxlength="190" placeholder="เหตุผล" aria-label="เหตุผล">
                            <button class="btn btn-primary" type="submit">บันทึก</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </td>
                <td><div class="row-actions">
                    <?php if ($lesson['exempt'] !== null): ?><form method="post" action="<?= $action ?>"><?= $hidden('exempt_delete', ['teacher_id' => $teacherId, 'hash' => $lesson['hash']]) ?><button class="btn" type="submit">กลับไปคิดตามปกติ</button></form><?php endif; ?>
                    <?php if ($lesson['extra_id'] > 0): ?><form method="post" action="<?= $action ?>" data-confirm="ลบคาบ <?= e($lesson['code']) ?> ที่เพิ่มไว้?"><?= $hidden('extra_delete', ['teacher_id' => $teacherId, 'id' => $lesson['extra_id']]) ?><button class="btn btn-danger" type="submit">ลบ</button></form><?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <datalist id="exempt-reasons"><option value="ผู้เรียนน้อย"></option><option value="เปิดสอนให้ผู้เรียนตกค้าง"></option></datalist>
    <p class="hint">เลือกครั้งเดียวมีผลกับทุกคาบของวิชาและกลุ่มเดียวกัน «ไม่นับคาบ» คือไม่รวมในคาบที่สอน คาบที่เบิกได้จึงลดลง ส่วน «นับเป็นภาระงานปกติ» ยังรวมในคาบที่สอนแต่ระบบไม่เลือกคาบนี้ไปเบิก</p>
    <?php endif; ?>
    <?php if ($staleExempts !== []): ?>
    <p class="hint">รายการที่ไม่พบในตารางสอนปัจจุบันแล้ว</p>
    <ul class="claim-list"><?php foreach ($staleExempts as $hash => $item): ?><li><span><?= e(trim($item['code'] . ' ' . $item['groups']) . ' · ' . $exemptText($item)) ?></span><form method="post" action="<?= $action ?>"><?= $hidden('exempt_delete', ['teacher_id' => $teacherId, 'hash' => $hash]) ?><button class="btn" type="submit">ลบ</button></form></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>
<?php if ($teacherId > 0): ?>
<section class="card" id="extra">
    <header class="card-head"><strong>เพิ่มคาบสอน ป.ตรี หรือคาบที่ RVC-ONE ไม่ส่งมา</strong></header>
    <p class="hint">ใช้คิดค่าสอนเท่านั้น ไม่ลงกระดานจัดตาราง ถ้าภายหลังตารางสอนมีวิชาเดียวกันในเวลานี้ ระบบใช้ตารางสอนและไม่นับซ้ำ</p>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('extra', ['teacher_id' => $teacherId]) ?>
        <label>วัน<select name="day"><?php foreach (ScheduleEngine::DAYS as $index => $day): ?><option value="<?= $index ?>"><?= e($day) ?></option><?php endforeach; ?></select></label>
        <label>เริ่มคาบที่<select name="start_period"><?php for ($i = 1; $i <= ScheduleEngine::LAST_PERIOD; $i++): ?><option value="<?= $i ?>"><?= $i ?> (<?= $time($i) ?>)</option><?php endfor; ?></select></label>
        <label>จำนวนคาบ<input type="number" name="length_periods" min="1" max="<?= ScheduleEngine::LAST_PERIOD ?>" value="3" required></label>
        <label>รหัสวิชา<input name="subject_code" required maxlength="32" placeholder="40204-2402"></label>
        <label>ชื่อวิชา<input name="subject_name" required maxlength="255"></label>
        <label>กลุ่มเรียน<input name="group_name" required maxlength="190" list="degree-groups" placeholder="ทล.บ.คพ.1"></label>
        <label>จำนวนผู้เรียน<input type="number" name="students" min="1" max="999" placeholder="เว้นว่างถ้าเคยกรอกแล้ว"></label>
        <button class="btn btn-primary" type="submit">เพิ่มคาบ</button>
    </form>
    <datalist id="degree-groups"><?php foreach ($degreeGroups as $name): ?><option value="<?= e((string) $name) ?>"></option><?php endforeach; ?></datalist>
</section>
<?php endif; ?>
