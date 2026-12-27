<?php
/** ช่องกรอกจำนวนผู้เรียนที่ยังขาดของครูหนึ่งคน ($person) กรอกครั้งเดียวใช้ได้ทุกสัปดาห์ */
$missing = [];
foreach ($person['weeks'] as $week) {
    foreach ($week['missing'] ?? [] as $item) {
        $key = (string) $item['key'];
        $missing[$key] ??= ['group' => $item['group'], 'codes' => [], 'weeks' => []];
        $missing[$key]['codes'][$item['code']] = $item['code'] . ' ' . $item['name'];
        $missing[$key]['weeks'][$week['no']] = $week['no'];
    }
}
if ($missing === [] || $closed) {
    return;
}
?>
<form method="post" action="<?= $action ?>" class="claim-missing">
    <?= $hidden('groups', ['teacher_id' => (int) $person['id']]) ?>
    <strong>ระบุจำนวนผู้เรียน</strong>
    <?php $index = 0; foreach ($missing as $key => $item): ?>
    <label>
        <span><?= e(implode(', ', $item['codes'])) ?><small><?= e(($item['group'] !== '' ? $item['group'] : 'ไม่มีกลุ่มเรียน') . ' · สัปดาห์ ' . implode(', ', $item['weeks'])) ?></small></span>
        <input type="hidden" name="group[<?= $index ?>]" value="<?= e((string) $key) ?>">
        <input type="number" min="1" max="999" inputmode="numeric" name="students[<?= $index ?>]" placeholder="คน">
    </label>
    <?php $index++; endforeach; ?>
    <button class="btn btn-primary" type="submit">บันทึกจำนวน</button>
</form>
