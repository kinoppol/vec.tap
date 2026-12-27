<?php
$person = null;
foreach ($doc['people'] as $item) {
    if ((int) $item['id'] === $teacherId) {
        $person = $item;
    }
}
?>
<?php if ($person === null): ?><p class="empty">ยังไม่มีคาบสอนของครูแผนกนี้ในงวดนี้</p><?php return; endif; ?>
<?php $plan = $plans[$teacherId] ?? []; ?>
<section class="card">
    <header class="card-head">
        <form method="get" action="<?= $action ?>" class="row-actions">
            <?php foreach (['tab' => 'split'] + $base as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= e((string) $value) ?>"><?php endforeach; ?>
            <select name="teacher" aria-label="ครู" onchange="this.form.submit()"><?php foreach ($doc['people'] as $item): ?><option value="<?= (int) $item['id'] ?>" <?= $item === $person ? 'selected' : '' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select>
        </form>
        <strong><?= array_sum($person['summary']['claim']) ?> คาบ · <?= $money((float) $person['summary']['total']) ?> บาท</strong>
    </header>
    <p class="hint">คาบเบิกได้ = คาบที่สอนจริง − ภาระงานปกติ แต่ไม่เกินเพดานต่อสัปดาห์ ถ้ายังไม่เลือกเอง ระบบเลือกคาบเบิกไล่จากวันจันทร์</p>
    <?php require app_root() . '/views/partials/claims_missing.php'; ?>
    <?php if (!$closed): ?>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('quota', ['teacher_id' => $teacherId]) ?>
        <label>ภาระงานปกติต่อสัปดาห์ของครูคนนี้<input type="number" name="quota" min="0" max="60" value="<?= e((string) ($plan[0]['quota'] ?? '')) ?>" placeholder="<?= (int) $settings['quota'] ?> (ค่ากลาง)"></label>
        <button class="btn" type="submit">บันทึก</button>
    </form>
    <?php endif; ?>
</section>
<?php foreach ($person['weeks'] as $week): ?>
<?php $own = isset($plan[$week['no']]); ?>
<section class="card" id="week-<?= $week['no'] ?>">
    <header class="card-head"><strong>สัปดาห์ที่ <?= $week['no'] ?> · <?= e(Overload::shortDate($week['start'])) ?>–<?= e(Overload::shortDate($week['end'])) ?></strong><span>สอน <?= $week['taught'] ?> · ปกติ <?= $week['quota'] ?> · เบิกได้ <?= $week['limit'] ?> · เลือกแล้ว <?= array_sum($week['claim']) ?></span></header>
    <?php foreach ($week['warnings'] as $text): ?><p class="tone-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($text) ?></p><?php endforeach; ?>
    <form method="post" action="<?= $action ?>">
        <?= $hidden('plan', ['teacher_id' => $teacherId, 'week' => $week['no']]) ?>
        <div class="table-wrap"><table>
            <thead><tr><th>วัน เวลา</th><th>วิชา</th><th class="num">ผู้เรียน</th><th class="num">อัตรา</th><th class="num">คาบ</th><th>เบิก (คาบ)</th><th class="num">เงิน</th></tr></thead>
            <tbody>
            <?php foreach ($week['days'] as $index => $day): ?>
                <?php foreach ($day['rows'] as $row): ?>
                <tr class="<?= $row['counted'] ? '' : 'is-off' ?>">
                    <td><?= e(ScheduleEngine::DAYS[$index]) ?><small><?= e($span($row['start'], $row['hours'])) ?></small></td>
                    <td><?= e($row['code'] . ' ' . $row['name']) ?><small><?= e($row['group']) ?><?= $row['notes'] !== [] ? ' · ' . e(implode(' ', $row['notes'])) : '' ?></small></td>
                    <td class="num"><?= $row['students'] ?></td><td class="num"><?= $money((float) $row['rate']) ?></td><td class="num"><?= $row['hours'] ?></td>
                    <td><?php if (($row['exempt'] ?? '') === 'load' && $row['counted']): ?>ภาระงานปกติ ไม่เบิก<?php elseif ($row['counted']): ?><input class="claim-hours" type="number" min="0" max="<?= $row['hours'] ?>" name="hours[<?= e($row['key']) ?>]" value="<?= $row['claim'] ?>" aria-label="คาบเบิก <?= e($row['code']) ?>" <?= $closed ? 'disabled' : '' ?>><?php else: ?><?= $day['holiday'] !== null ? 'หยุด ' . e($day['holiday']) : 'ไม่นับ' ?><?php endif; ?></td>
                    <td class="num"><?= $row['claim'] > 0 ? $money((float) $row['amount']) : '' ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if (!$closed): ?>
        <div class="claim-form">
            <label>ภาระงานปกติสัปดาห์นี้<input type="number" name="quota" min="0" max="60" value="<?= e((string) ($plan[$week['no']]['quota'] ?? '')) ?>" placeholder="<?= $week['quota'] ?> (คำนวณให้)"></label>
            <button class="btn btn-primary" type="submit">บันทึกสัปดาห์นี้</button>
            <button class="btn" type="submit" name="as_base" value="1">ใช้การเลือกนี้เป็นค่าประจำ</button>
        </div>
        <?php endif; ?>
    </form>
    <?php if ($own && !$closed): ?><form method="post" action="<?= $action ?>"><?= $hidden('plan_reset', ['teacher_id' => $teacherId, 'week' => $week['no']]) ?><button class="btn btn-ghost" type="submit">ล้างค่าที่กำหนดเองของสัปดาห์นี้</button></form><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if (isset($plan[0]['hours']) && !$closed): ?><form method="post" action="<?= $action ?>"><?= $hidden('plan_reset', ['teacher_id' => $teacherId, 'week' => 0]) ?><button class="btn" type="submit">ล้างค่าประจำของครูคนนี้ ให้ระบบเลือกเอง</button></form><?php endif; ?>
