<?php $signerLabels = ['director' => 'ผู้อำนวยการ', 'academic' => 'รองผู้อำนวยการฝ่ายวิชาการ', 'resources' => 'รองผู้อำนวยการฝ่ายบริหารทรัพยากร', 'curriculum' => 'หัวหน้างานพัฒนาหลักสูตรฯ', 'hr' => 'หัวหน้างานบริหารและพัฒนาทรัพยากรบุคคล', 'finance' => 'หัวหน้างานการเงิน']; ?>
<section class="card">
    <header class="card-head"><strong>อัตราและภาระงาน · <?= e($term['label']) ?></strong></header>
    <form method="post" action="<?= $action ?>">
        <?= $hidden('settings') ?>
        <div class="table-wrap"><table class="claim-rates">
            <thead><tr><th>ระดับ</th><th>บาทต่อคาบ</th><th>ผู้เรียนครบเกณฑ์ (คน)</th><th>เริ่มเรียนสัปดาห์ที่</th></tr></thead>
            <tbody><?php foreach (Overload::LEVELS as $level => $label): ?><tr><td><?= e($label) ?></td>
                <td><input type="number" step="0.01" min="0" name="rate_<?= $level ?>" value="<?= e((string) $settings['rates'][$level]) ?>" aria-label="อัตรา <?= e($label) ?>" required></td>
                <td><input type="number" min="1" name="full_<?= $level ?>" value="<?= (int) $settings['full'][$level] ?>" aria-label="เกณฑ์ผู้เรียน <?= e($label) ?>" required></td>
                <td><input type="number" min="1" max="30" name="opens_<?= $level ?>" value="<?= (int) $settings['opens'][$level] ?>" aria-label="สัปดาห์เริ่มเรียน <?= e($label) ?>" required></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <p class="hint">ผู้เรียนไม่ถึงเกณฑ์คิดตามรายหัว เช่น ปวส. 6 คน = 270 ÷ 30 × 6 = 54 บาท</p>
        <div class="claim-form">
            <label>วันเปิดภาคเรียน (สัปดาห์ที่ 1)<?= ($term['dates_source'] ?? '') === 'rvc' ? ' · จาก RVC-ONE' : '' ?><input type="date" name="start_date" required value="<?= e((string) ($term['start_date'] ?? '')) ?>" <?= ($term['dates_source'] ?? '') === 'rvc' ? 'disabled' : '' ?>></label>
            <label>ภาระงานปกติต่อสัปดาห์<input type="number" min="0" max="60" name="quota" value="<?= (int) $settings['quota'] ?>" required></label>
            <label>ภาระงานปกติช่วงที่ยังเปิดไม่ครบทุกระดับ<input type="number" min="0" max="60" name="quota_partial" value="<?= (int) $settings['quota_partial'] ?>" required></label>
            <label>เบิกได้สูงสุดต่อสัปดาห์<input type="number" min="0" max="60" name="cap" value="<?= (int) $settings['cap'] ?>" required></label>
            <label>สัปดาห์ที่มีวันหยุด<select name="holiday_rule"><?php foreach (Overload::HOLIDAY_RULES as $key => $label): ?><option value="<?= $key ?>" <?= $settings['holiday_rule'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        </div>
        <h3>ผู้ลงชื่อ</h3>
        <p class="hint">เว้นว่างไว้เพื่อใช้ชื่อจากตำแหน่งใน RVC-ONE</p>
        <div class="claim-form">
            <?php foreach ($signerLabels as $post => $label): ?><label><?= e($label) ?><input type="text" maxlength="150" name="signer_<?= $post ?>" value="<?= e($settings['signers'][$post]) ?>" placeholder="<?= e($posts[$post] !== '' ? $posts[$post] : 'ไม่พบใน RVC-ONE') ?>"></label><?php endforeach; ?>
            <?php if ($dept !== ''): ?><label>หัวหน้า<?= e(preg_match('/^แผนก/u', $dept) === 1 ? $dept : 'แผนก' . $dept) ?><input type="text" maxlength="150" name="signer_head" value="<?= e($settings['heads'][$dept] ?? '') ?>" placeholder="<?= e($posts['head'] !== '' ? $posts['head'] : 'ไม่พบใน RVC-ONE') ?>"></label><?php endif; ?>
        </div>
        <button class="btn btn-primary" type="submit">บันทึกการตั้งค่า</button>
    </form>
</section>
<section class="card">
    <header class="card-head"><strong>ตัวแทนแผนก</strong></header>
    <p class="hint">ตัวแทนทำเอกสารเบิกและบันทึกการสอนแทน ชดเชย สลับคาบได้เฉพาะแผนกที่มอบหมาย</p>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('delegate', ['on' => 1]) ?>
        <label>แผนกวิชา<select name="for_dept" required><?php foreach ($depts as $item): ?><option value="<?= e($item) ?>" <?= $item === $dept ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?></select></label>
        <label>ครู<select name="teacher_id" required><option value="">เลือกครู</option><?php foreach ($allTeachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['name'] . ($teacher['dept'] !== '' ? ' · ' . $teacher['dept'] : '')) ?></option><?php endforeach; ?></select></label>
        <button class="btn" type="submit">เพิ่มตัวแทน</button>
    </form>
    <ul class="claim-list"><?php foreach ($delegates as $row): ?><li><span><?= e($row['dept'] . ' · ' . $row['name']) ?></span><form method="post" action="<?= $action ?>"><?= $hidden('delegate', ['on' => 0, 'for_dept' => $row['dept'], 'teacher_id' => (int) $row['teacher_id']]) ?><button class="btn btn-danger" type="submit">เอาออก</button></form></li><?php endforeach; ?></ul>
</section>
<section class="card">
    <header class="card-head"><strong>แผนกวิชาของครู</strong><?php if ($noDept !== []): ?><span class="tone-danger">มีคาบสอนแต่ไม่มีแผนก <?= count($noDept) ?> คน</span><?php endif; ?></header>
    <p class="hint">ใช้แผนกจาก RVC-ONE ครูที่อยู่หลายแผนกใช้แผนกแรก กำหนดเองเมื่อแผนกไม่ตรงหรือไม่มีแผนก ครูหนึ่งคนเบิกได้ในแผนกเดียว</p>
    <?php if ($noDept !== []): ?><p>ยังไม่มีแผนก: <?= e(implode(', ', array_column($noDept, 'name'))) ?></p><?php endif; ?>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('teacher_dept') ?>
        <label>ครู<select name="teacher_id" required><option value="">เลือกครู</option><?php foreach ($allTeachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['name'] . ' · ' . ($teacher['dept'] !== '' ? $teacher['dept'] : 'ไม่มีแผนก')) ?></option><?php endforeach; ?></select></label>
        <label>แผนกวิชา<select name="for_dept" required><option value="">เลือกแผนก</option><?php foreach ($depts as $item): ?><option value="<?= e($item) ?>"><?= e($item) ?></option><?php endforeach; ?></select></label>
        <button class="btn" type="submit">กำหนดแผนก</button>
    </form>
    <ul class="claim-list"><?php foreach ($allTeachers as $teacher): ?><?php if (trim((string) ($teacher['claim_dept'] ?? '')) !== ''): ?><li><span><?= e($teacher['name'] . ' · ' . $teacher['dept']) ?></span><form method="post" action="<?= $action ?>"><?= $hidden('teacher_dept', ['teacher_id' => (int) $teacher['id'], 'for_dept' => '']) ?><button class="btn" type="submit">ใช้แผนกจาก RVC-ONE</button></form></li><?php endif; ?><?php endforeach; ?></ul>
</section>
<section class="card">
    <header class="card-head"><strong>วันหยุด</strong></header>
    <p class="hint">วันหยุดจาก RVC-ONE ขึ้นให้เองหลังซิงค์ เพิ่มเองเฉพาะวันที่ยังไม่มีในรายการ</p>
    <form method="post" action="<?= $action ?>" class="claim-form">
        <?= $hidden('holiday') ?>
        <label>วันที่<input type="date" name="date" required></label>
        <label>ชื่อวันหยุด<input type="text" name="name" maxlength="255" required placeholder="เช่น วันเข้าพรรษา"></label>
        <button class="btn" type="submit">เพิ่มวันหยุด</button>
    </form>
    <ul class="claim-list"><?php foreach ($holidays as $date => $name): ?><li><span><?= e(Overload::shortDate($date) . ' · ' . $name) ?></span><?php if (isset($rvcHolidays[$date])): ?><small class="tone-muted">จาก RVC-ONE</small><?php else: ?><form method="post" action="<?= $action ?>"><?= $hidden('holiday', ['date' => $date, 'name' => '']) ?><button class="btn btn-danger" type="submit">ลบ</button></form><?php endif; ?></li><?php endforeach; ?></ul>
</section>
