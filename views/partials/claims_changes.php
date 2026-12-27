<?php
$editing = null;
foreach ($away as $item) {
    if ($edit === $item['teacher_id'] . '|' . $item['date'] . '|' . $item['lesson']['start']) {
        $editing = $item;
    }
}
$waiting = count(array_filter($away, static fn (array $item): bool => $item['change'] === null));
$describe = static function (array $change) use ($span): string {
    $when = $change['other_date'] !== null ? Overload::shortDate((string) $change['other_date']) . ' ' . $span((int) $change['other_start'], (int) $change['length_periods']) : '';
    return match ($change['kind']) {
        'substitute' => $change['partner_name'] . ' สอนแทน',
        'makeup' => 'สอนชดเชย ' . $when,
        'swap' => 'สลับกับ ' . $change['partner_name'] . ' ' . $when,
        default => 'มาสอนตามปกติ',
    };
};
?>
<?php if ($editing !== null && !$closed): ?>
<?php $lesson = $editing['lesson']; $change = $editing['change']; $kinds = Overload::allowedKinds($editing['absence']); ?>
<section class="card" id="lesson">
    <header class="card-head"><strong><?= e($editing['teacher']) ?> · <?= e($editing['absence']['label']) ?></strong><a class="btn" href="<?= $link(['tab' => 'changes']) ?>">ปิด</a></header>
    <p><?= e('วัน' . ScheduleEngine::DAYS[$lesson['day']] . 'ที่ ' . Overload::longDate($editing['date']) . ' ' . $span($lesson['start'], $lesson['hours'])) ?><br><?= e($lesson['code'] . ' ' . $lesson['name'] . ' · ' . implode(',', array_keys($lesson['groups']))) ?></p>
    <form method="post" action="<?= $action ?>" class="claim-form" data-claim-change>
        <?= $hidden('change', ['teacher_id' => $editing['teacher_id'], 'lesson_date' => $editing['date'], 'start_period' => $lesson['start']]) ?>
        <label>วิธีจัดการ
            <select name="kind"><?php foreach ($kinds as $kind): ?><option value="<?= $kind ?>" <?= ($change['kind'] ?? '') === $kind ? 'selected' : '' ?>><?= e(Overload::KINDS[$kind]) ?></option><?php endforeach; ?></select>
        </label>
        <label data-for="substitute swap">ครูที่สอนแทนหรือสลับด้วย
            <select name="partner_id"><option value="">เลือกครู</option><?php foreach ($allTeachers as $teacher): ?><?php if ((int) $teacher['id'] !== $editing['teacher_id']): ?><option value="<?= (int) $teacher['id'] ?>" <?= (int) ($change['partner_id'] ?? 0) === (int) $teacher['id'] ? 'selected' : '' ?>><?= e($teacher['name'] . ($teacher['dept'] !== '' ? ' · ' . $teacher['dept'] : '')) ?></option><?php endif; ?><?php endforeach; ?></select>
        </label>
        <label data-for="makeup swap"><span data-label="makeup">วันที่สอนชดเชย</span><span data-label="swap">วันที่ของคาบที่สลับมา</span><input type="date" name="other_date" value="<?= e((string) ($change['other_date'] ?? '')) ?>"></label>
        <label data-for="makeup swap">เริ่มคาบที่
            <select name="other_start"><option value="">เลือกคาบ</option><?php for ($i = 1; $i <= ScheduleEngine::LAST_PERIOD; $i++): ?><option value="<?= $i ?>" <?= (int) ($change['other_start'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?> (<?= $time($i) ?>)</option><?php endfor; ?></select>
        </label>
        <button class="btn btn-primary" type="submit">บันทึก</button>
    </form>
    <p class="hint"><?= in_array('swap', $kinds, true) ? 'สอนชดเชยและสลับคาบ: ครูเจ้าของวิชาได้นับคาบ · สอนแทน: ครูที่มาสอนแทนได้นับคาบ' : e($editing['absence']['label']) . ' จัดสอนแทนได้อย่างเดียว ครูที่มาสอนแทนเป็นผู้ได้นับคาบ' ?></p>
    <?php if ($change !== null): ?><form method="post" action="<?= $action ?>" data-confirm="ยกเลิกรายการนี้?"><?= $hidden('change_delete', ['id' => (int) $change['id']]) ?><button class="btn btn-danger" type="submit">ยกเลิกรายการนี้</button></form><?php endif; ?>
</section>
<script>
(() => {
    const form = document.querySelector("[data-claim-change]");
    const show = () => {
        const kind = form.elements.kind.value;
        form.querySelectorAll("[data-for]").forEach((node) => { node.hidden = !node.dataset.for.split(" ").includes(kind); });
        form.querySelectorAll("[data-label]").forEach((node) => { node.hidden = node.dataset.label !== kind; });
    };
    form.elements.kind.addEventListener("change", show);
    show();
})();
</script>
<?php endif; ?>
<section class="card">
    <header class="card-head"><strong>คาบที่ครูลาหรือไปราชการ</strong><?php if ($waiting > 0): ?><span class="tone-danger">ยังไม่จัดการ <?= $waiting ?> คาบ</span><?php endif; ?></header>
    <?php if ($away === []): ?><p class="empty">ไม่มีครูในแผนกที่ลาหรือไปราชการตรงกับคาบสอนในงวดนี้</p><?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>วันที่</th><th>ครู</th><th>คาบสอน</th><th>การจัดการ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($away as $item): ?>
            <tr>
                <td><?= e(ScheduleEngine::DAYS[$item['lesson']['day']] . ' ' . Overload::shortDate($item['date'])) ?></td>
                <td><strong><?= e($item['teacher']) ?></strong><small><?= e($item['absence']['label']) ?></small></td>
                <td><?= e($item['lesson']['code'] . ' · ' . implode(',', array_keys($item['lesson']['groups']))) ?><small><?= e($span($item['lesson']['start'], $item['lesson']['hours'])) ?></small></td>
                <td><?php if ($item['change'] !== null): ?><?= e($describe($item['change'])) ?><?php else: ?><span class="tone-danger">ยังไม่จัด · ไม่นับคาบ</span><?php endif; ?></td>
                <td><?php if (!$closed): ?><a class="btn" href="<?= $link(['tab' => 'changes', 'lesson' => $item['teacher_id'] . '|' . $item['date'] . '|' . $item['lesson']['start']]) ?>#lesson"><?= $item['change'] === null ? 'จัดการ' : 'แก้ไข' ?></a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($received !== []): ?>
<section class="card">
    <header class="card-head"><strong>คาบที่ครูแผนกนี้รับสอนแทนหรือสลับให้ครูอื่น</strong></header>
    <ul class="claim-list"><?php foreach ($received as $row): ?><li><?= e(Overload::shortDate((string) $row['lesson_date']) . ' ' . $span((int) $row['start_period'], (int) $row['length_periods']) . ' · ' . $row['partner_name'] . ' ' . ($row['kind'] === 'swap' ? 'สลับกับ ' : 'สอนแทน ') . $row['teacher_name'] . ' · ' . $row['subject_code'] . ' ' . $row['group_names']) ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<section class="card">
    <header class="card-head"><strong>บันทึกการลาหรือไปราชการเพิ่ม</strong></header>
    <p class="hint">รายการจาก RVC-ONE ขึ้นให้เองหลังซิงค์ ใช้ฟอร์มนี้เมื่อรายการยังไม่เข้าระบบ</p>
    <?php if (!$closed): ?>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('absence') ?>
        <label>ครู<select name="teacher_id" required><option value="">เลือกครู</option><?php foreach ($deptTeachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['name']) ?></option><?php endforeach; ?></select></label>
        <label>ประเภท<select name="type_id"><?php foreach (Overload::ABSENCES as $id => $name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label>ตั้งแต่วันที่<input type="date" name="start_date" required min="<?= e($from) ?>" value="<?= e($from) ?>"></label>
        <label>ถึงวันที่<input type="date" name="end_date"></label>
        <button class="btn" type="submit">บันทึกการลา</button>
    </form>
    <?php endif; ?>
    <?php if ($typedAbsences !== []): ?>
    <ul class="claim-list"><?php foreach ($typedAbsences as $row): ?><li><span><?= e($row['name'] . ' · ' . Overload::ABSENCES[(int) $row['type_id']] . ' · ' . Overload::shortDate((string) $row['start_date']) . ($row['end_date'] !== $row['start_date'] ? ' ถึง ' . Overload::shortDate((string) $row['end_date']) : '')) ?></span><?php if (!$closed): ?><form method="post" action="<?= $action ?>" data-confirm="ลบรายการลานี้?"><?= $hidden('absence_delete', ['id' => (int) $row['id']]) ?><button class="btn btn-danger" type="submit">ลบ</button></form><?php endif; ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>
