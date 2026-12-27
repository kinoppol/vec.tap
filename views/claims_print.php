<?php
$levels = Overload::LEVELS;
$money = static fn (float $value): string => $value > 0 ? number_format($value, 2) : '';
$num = static fn (int|float $value): string => $value > 0 ? (string) $value : '';
$time = static fn (int $period): string => str_replace(':', '.', ScheduleEngine::TIMES[$period - 1] ?? '');
$check = static fn (bool $on): string => $on ? '[&nbsp;&nbsp;/&nbsp;&nbsp;]' : '[&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;]';
$name = static fn (string $value): string => '( ' . ($value !== '' ? e($value) : str_repeat('.', 44)) . ' )';
$school = $doc['school'];
$signers = $doc['signers'];
$director = 'ผู้อำนวยการ' . $school;
$dept = preg_replace('/^(แผนกวิชา|แผนก|สาขาวิชา|สาขา)/u', '', $doc['dept']) ?? $doc['dept'];
$headRole = 'หัวหน้าแผนกวิชา' . $dept;
$date = static fn (string $value): string => vsprintf('วันที่&nbsp; %d &nbsp;เดือน&nbsp; %s &nbsp;พ.ศ.&nbsp; %d', Overload::dateParts($value));
$sign = static fn (string $who, string $role = '', string $after = ''): string => '<div class="claim-sign"><p class="claim-line">ลงชื่อ<span></span>' . e($after) . '</p><p>' . $who . '</p>' . ($role !== '' ? '<p>' . e($role) . '</p>' : '') . '</div>';
$termShown = str_replace('/', ' / ', $doc['term']);
$province = preg_match('/^วิทยาลัย(?:อาชีวศึกษา|เทคนิค|สารพัดช่าง|การอาชีพ|เกษตรและเทคโนโลยี)(.+)$/u', $school, $match) === 1 ? 'จังหวัด' . $match[1] : '';
?>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;700&display=swap" rel="stylesheet">
<div class="card toolbar print-tools">
    <a class="btn" href="<?= e(url($back)) ?>"><i class="bi bi-arrow-left"></i> กลับ</a>
    <strong><?= e($doc['dept']) ?> · สัปดาห์ที่ <?= $doc['week_from'] ?>–<?= $doc['week_to'] ?><?= $period['closed_at'] === null ? ' · ฉบับร่าง (ยังไม่ปิดงวด)' : '' ?></strong>
    <div class="print-actions"><button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer"></i> พิมพ์</button></div>
</div>
<?php if ($people === [] && !$memo): ?><p class="empty">ไม่มีใบเบิกให้พิมพ์</p><?php endif; ?>

<?php if ($memo): ?>
<?php $claimants = array_values(array_filter($doc['people'], static fn (array $person): bool => (float) $person['summary']['total'] > 0)); ?>
<article class="print-sheet claim-sheet"><div class="claim-paper claim-memo">
    <div class="claim-memo-top"><img src="<?= e(url('/assets/img/garuda.png')) ?>" alt=""><h2>บันทึกข้อความ</h2></div>
    <p class="claim-fill"><b>ส่วนราชการ</b><span><?= e($school) ?></span></p>
    <p class="claim-fill"><b>ที่</b><span></span><b>วันที่</b><span><?= e(Overload::longDate($doc['doc_date'])) ?></span></p>
    <p class="claim-fill"><b>เรื่อง</b><span>ขออนุญาตเบิกค่าสอนเกินภาระงานสอน</span></p>
    <p class="claim-to">เรียน&nbsp;&nbsp; <?= e($director) ?></p>
    <p class="claim-body">ด้วยแผนกวิชา<?= e($dept) ?> ได้ตรวจใบเบิกค่าสอนเกินภาระงานสอน ตั้งแต่สัปดาห์ที่ <?= $doc['week_from'] ?> ถึง สัปดาห์ที่ <?= $doc['week_to'] ?> ระหว่างวันที่ <?= e(Overload::longDate($doc['start'])) ?> ถึงวันที่ <?= e(Overload::longDate($doc['end'])) ?> เรียบร้อยแล้ว และสรุปค่าสอนเกินภาระงานสอน ได้ดังนี้</p>
    <table class="claim-table">
        <colgroup><col style="width:14%"><col style="width:33%"><col style="width:23%"><col></colgroup>
        <tr><th>ลำดับที่</th><th>ชื่อ - สกุล</th><th>จำนวนเงิน</th><th>หมายเหตุ</th></tr>
        <?php for ($i = 0; $i < max(10, count($claimants)); $i++): ?><tr><td class="c"><?= isset($claimants[$i]) ? $i + 1 : '' ?></td><td><?= e($claimants[$i]['name'] ?? '') ?></td><td class="r"><?= isset($claimants[$i]) ? $money((float) $claimants[$i]['summary']['total']) : '' ?></td><td></td></tr><?php endfor; ?>
        <tr><td colspan="2" class="r">รวมจำนวนเงิน</td><td class="r"><?= number_format((float) $doc['total'], 2) ?></td><td></td></tr>
    </table>
    <p class="claim-words">ตัวอักษร&nbsp; ( <?= e(Overload::bahtText((float) $doc['total'])) ?> )</p>
    <p class="claim-indent">จึงเรียนมาเพื่อโปรดพิจารณา</p>
    <div class="claim-signs">
        <?= $sign($name($signers['head']), $headRole) ?><?= $sign($name($signers['hr']), 'หัวหน้างานบริหารและพัฒนาทรัพยากรบุคคล') ?>
        <?= $sign($name($signers['curriculum']), 'หัวหน้างานพัฒนาหลักสูตรและการจัดการเรียนรู้') ?><?= $sign($name($signers['academic']), 'รองผู้อำนวยการฝ่ายวิชาการ') ?>
    </div>
</div></article>
<?php endif; ?>

<?php foreach ($people as $person): ?>
<?php
$sum = $person['summary'];
$type = Overload::employment($person['position']);
$grade = static fn (int $level, int $year): string => $check(isset($sum['grades'][$level . '.' . $year])) . ' ' . rtrim(Overload::LEVELS[$level], '.') . '.' . $year;
?>
<article class="print-sheet claim-sheet"><div class="claim-paper">
    <h2>ใบเบิกค่าสอนเกินภาระงานสอน<br><?= e($school) ?></h2>
    <p class="claim-cols"><span style="width:62%"><b>ชื่อ</b><?= e($person['name']) ?></span><span><b>แผนกวิชา</b><?= e($dept) ?></span></p>
    <p class="claim-cols"><span style="width:32%"><b>ตำแหน่ง</b><?= e($person['position']) ?></span><span><b class="w">หน้าที่พิเศษ</b><?= e($person['duty']) ?></span></p>
    <p class="claim-indent"><?= $check($type === 1) ?> อาจารย์ประจำ &emsp; <?= $check($type === 2) ?> พนักงานราชการ (ครู) &emsp; <?= $check($type === 3) ?> ครูพิเศษ</p>
    <p>สอนในระดับ</p>
    <p class="claim-indent"><?= $grade(2, 1) ?> &emsp; <?= $grade(2, 2) ?> &emsp; <?= $grade(2, 3) ?> &emsp;&emsp; <?= $grade(3, 1) ?> &emsp; <?= $grade(3, 2) ?></p>
    <p class="claim-indent"><?= $grade(4, 1) ?> &emsp; <?= $grade(4, 2) ?></p>
    <p class="claim-lead">เบิกค่าสอนเกินภาระงานสอน ดังนี้</p>
    <div class="claim-weeks">
        <?php for ($i = 0; $i < Claims::MAX_WEEKS; $i++): $week = $person['weeks'][$i] ?? null; ?><p><?php if ($week !== null): ?><span>สัปดาห์ที่&nbsp; <?= $week['no'] ?></span><span>ระหว่างวันที่</span><span><?= e(Overload::longDate($week['start'])) ?></span><span>ถึง วันที่</span><span><?= e(Overload::longDate($week['end'])) ?></span><?php else: ?>&nbsp;<?php endif; ?></p><?php endfor; ?>
    </div>
    <table class="claim-table">
        <colgroup><col style="width:8.5%"><col style="width:12%"><col><col style="width:6.5%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:6.5%"><col style="width:6.5%"></colgroup>
        <tr><th rowspan="3">ลำดับที่</th><th rowspan="3">รหัสวิชา</th><th rowspan="3">ชื่อวิชา</th><th colspan="6">รวมชั่วโมง</th></tr>
        <tr><th colspan="3">สอนปกติ</th><th colspan="3">เบิกค่าสอน</th></tr>
        <tr><?php for ($i = 0; $i < 2; $i++): foreach ($levels as $label): ?><th><?= e($label) ?></th><?php endforeach; endfor; ?></tr>
        <?php for ($i = 0; $i < max(16, count($sum['subjects'])); $i++): $subject = $sum['subjects'][$i] ?? null; ?>
        <tr><td class="c"><?= $subject !== null ? $i + 1 : '' ?></td><td class="c"><?= PrintSheet::fitCode((string) ($subject['code'] ?? '')) ?></td><td class="one"><?= e($subject['name'] ?? '') ?></td><?php foreach (['normal', 'claim'] as $part): foreach (array_keys($levels) as $level): ?><td class="r"><?= $subject === null ? '' : ($subject['level'] === $level && $subject[$part] > 0 ? $subject[$part] : '-') ?></td><?php endforeach; endforeach; ?></tr>
        <?php endfor; ?>
        <tr><td colspan="3" class="r">รวมจำนวนชั่วโมง</td><?php foreach (['normal', 'claim'] as $part): foreach (array_keys($levels) as $level): ?><td class="r"><?= $num($sum[$part][$level]) ?></td><?php endforeach; endforeach; ?></tr>
        <tr><td colspan="3" class="r">รวมทั้งสิ้น</td><td colspan="3" class="c"><?= $num(array_sum($sum['normal'])) ?></td><td colspan="3" class="c"><?= $num(array_sum($sum['claim'])) ?></td></tr>
    </table>
</div></article>

<article class="print-sheet claim-sheet"><div class="claim-paper">
    <p>จำนวนเงิน</p>
    <div class="claim-money">
        <?php foreach ($levels as $level => $label): ?><p><span>ระดับ&nbsp;&nbsp; <?= e($label) ?></span><span>จำนวน</span><u><?= $num($sum['claim'][$level]) ?></u><span>หน่วยชั่วโมง</span><span class="r">จำนวนเงิน</span><u class="r"><?= $money((float) $sum['money'][$level]) ?></u><span>บาท</span></p><?php endforeach; ?>
        <p><span></span><span></span><span></span><span></span><span class="r">รวมเป็นเงินทั้งสิ้น</span><u class="r"><?= $money((float) $sum['total']) ?></u><span>บาท</span></p>
    </div>
    <div class="claim-split claim-note">
        <div><p>หมายเหตุ&nbsp; :</p><p>&emsp;1. ระดับ ปวช. อัตราหน่วยชั่วโมงละ <?= e((string) $doc['rates'][2]) ?> บาท</p><p>&emsp;2. ระดับ ปวส. อัตราหน่วยชั่วโมงละ <?= e((string) $doc['rates'][3]) ?> บาท</p><p>&emsp;3. นร. นส. ไม่ถึง <?= (int) $doc['full'][3] ?> คน คิดตามรายหัว</p></div>
        <div class="claim-big"><?= $sign($name($person['name']), '', 'ผู้ขอเบิก') ?><p class="c"><?= $date($doc['doc_date']) ?></p></div>
    </div>
    <hr>
    <p><b>คำรับรองของผู้บังคับบัญชา</b></p>
    <p class="claim-indent">ได้ตรวจใบเบิกค่าสอนเกินภาระงานสอน กับตารางเรียน ตารางสอน ประจำภาคเรียนที่ <?= e($termShown) ?> แล้ว</p>
    <p>ขอรับรองว่าผู้เบิกมีสิทธิ์เบิกค่าสอนเกินภาระงานสอนได้ ตามระเบียบและจำนวนเงินที่ขอเบิก</p>
    <div class="claim-split claim-offer">
        <div><p><b>เสนอ หัวหน้างานพัฒนาหลักสูตรและการจัดการเรียนรู้</b></p><?= $sign($name($signers['head']), $headRole) ?></div>
        <div><p><b>เสนอ รองผู้อำนวยการฝ่ายวิชาการ</b></p><?= $sign($name($signers['curriculum']), 'หัวหน้างานพัฒนาหลักสูตรและการจัดการเรียนรู้') ?></div>
        <div><p><b>เสนอ <?= e($director) ?></b></p><?= $sign($name($signers['academic']), 'รองผู้อำนวยการฝ่ายวิชาการ') ?></div>
        <div><p><b>เสนอ <?= e($director) ?></b></p><?= $sign($name($signers['resources']), 'รองผู้อำนวยการฝ่ายบริหารทรัพยากร') ?></div>
    </div>
    <div class="claim-split claim-paid">
        <div><p>&ensp;ได้จ่ายเงินจำนวน&emsp;&emsp; <?= $money((float) $sum['total']) ?> &emsp;&emsp;บาท</p><p>( <?= e(Overload::bahtText((float) $sum['total'])) ?> )&nbsp; ไปถูกต้องแล้ว</p><?= $sign($name($signers['finance']), '', 'หัวหน้างานการเงิน') ?><?= $sign($name($person['name']), '', 'ผู้รับเงิน') ?></div>
        <div><p class="c"><br><b>อนุมัติ</b></p><?= $sign($name($signers['director']), $director) ?><p class="c">วันที่.............เดือน.........................พ.ศ...............</p></div>
    </div>
</div></article>

<?php foreach ($person['weeks'] as $week): ?>
<?php $taught = array_unique(array_merge(...array_map(static fn (array $day): array => array_column($day['rows'], 'level'), $week['days']))); ?>
<article class="print-sheet claim-sheet"><div class="claim-paper claim-weekly">
    <p class="claim-no">สัปดาห์ที่&nbsp; <?= $week['no'] ?></p>
    <h3>ใบเบิกค่าสอนเกินภาระงานสอน</h3>
    <p class="claim-cols"><span style="width:36%"><b>ชื่อ</b><?= e($person['name']) ?></span><span style="width:26%"><b>แผนกวิชา</b><?= e($dept) ?></span><span><b class="w">หน้าที่พิเศษ</b><?= e($person['duty']) ?></span></p>
    <p class="claim-cols"><span style="width:39%"><b>สังกัด</b><?= e($school) ?></span><span><?= e($province) ?> &emsp; สำนักงานคณะกรรมการการอาชีวศึกษา &emsp; กระทรวงศึกษาธิการ</span></p>
    <p class="claim-cols"><span><b>เสนอต่อ</b><?= e($director) ?></span></p>
    <p class="claim-cols"><span style="width:39%"><b></b>ดังนี้ &emsp;&emsp; ข้าพเจ้าสอนในระดับ</span><span><?= $check(in_array(2, $taught, true)) ?> มัธยมศึกษาตอนปลาย&nbsp; (ปวช.)</span></p>
    <p class="claim-cols"><span style="width:39%"></span><span><?= $check(in_array(3, $taught, true) || in_array(4, $taught, true)) ?> สูงกว่ามัธยมศึกษาตอนปลาย (ปวส.)</span></p>
    <p class="claim-cols"><span style="width:15%">ระหว่าง</span><span style="width:36%"><?= $date($week['start']) ?></span><span style="width:13%">ถึง</span><span><?= $date($week['end']) ?></span></p>
    <?php
    $lines = [];
    foreach ($week['days'] as $index => $day) {
        $lines[$index] = [];
        foreach ($day['rows'] as $row) {
            foreach (Overload::lines($row) as $part => $line) {
                $lines[$index][] = $line + ['row' => $row, 'note' => $part === 0 ? $row['notes'] : []];
            }
        }
    }
    $rowCount = array_sum(array_map(static fn (array $day): int => max(6, count($day)), $lines));
    ?>
    <table class="claim-table" style="--rows: <?= $rowCount + 5 ?>">
        <colgroup><?php foreach ([7.6, 8.8, 14.3, 3.9, 4.5, 10, 2.9, 2.9, 2.9, 10, 2.8, 2.8, 2.9, 5.5, 5.5, 5.5, 7.2] as $width): ?><col style="width:<?= $width ?>%"><?php endforeach; ?></colgroup>
        <tr class="h"><th rowspan="2">วัน เดือน ปี</th><th rowspan="2">รหัสวิชา</th><th rowspan="2">ระดับชั้น</th><th rowspan="2" class="xs">จำนวน<br>ผู้เรียน<br>(คน)</th><th rowspan="2" class="xs">อัตรา<br>การเบิก<br>(บาท/ชม.)</th><th rowspan="2">เวลาที่สอน</th><th colspan="3" class="s">รวม ชม.สอนปกติ</th><th rowspan="2">เวลาที่เบิก</th><th colspan="3" class="s">รวม ชม. เบิก</th><th colspan="3">จำนวนเงิน</th><th rowspan="2">หมายเหตุ</th></tr>
        <tr class="h"><?php for ($i = 0; $i < 3; $i++): foreach ($levels as $label): ?><th class="<?= $i < 2 ? 'xs' : '' ?>"><?= e($label) ?></th><?php endforeach; endfor; ?></tr>
        <?php foreach ($week['days'] as $index => $day): ?>
        <?php
        $count = max(6, count($lines[$index]));
        // หมายเหตุเหมือนกันทั้งวันเขียนครั้งเดียว บรรทัดละแถวแบบฟอร์มเดิม ถ้าต่างกันเขียนในแถวของแต่ละคาบ
        $noted = array_filter(array_column($lines[$index], 'note'));
        $first = array_key_first($noted);
        $spread = $noted !== [] && count(array_unique(array_map('serialize', $noted))) === 1 && $first + count($noted[$first]) <= $count ? array_combine(range($first, $first + count($noted[$first]) - 1), $noted[$first]) : null;
        ?>
        <tr class="d"><td class="c">วัน<?= e(ScheduleEngine::DAYS[$index]) ?></td><?= str_repeat('<td></td>', 16) ?></tr>
        <?php for ($i = 0; $i < $count; $i++): $line = $lines[$index][$i] ?? null; $row = $line['row'] ?? null; $range = $line !== null ? $time($line['from']) . ' - ' . $time($line['to']) : ''; ?>
        <tr>
            <td class="c"><?= $i === 0 ? e(Overload::shortDate($day['date'])) : '' ?></td>
            <td class="c"><?= PrintSheet::fitCode((string) ($row['code'] ?? '')) ?></td><td class="one"><?= e($row['group'] ?? '') ?></td><td class="c"><?= $row !== null ? $row['students'] : '' ?></td><td class="r"><?= $row !== null ? number_format((float) $row['rate'], 2) : '' ?></td>
            <td class="c"><?= $line !== null && !$line['is_claim'] ? $range : '' ?></td>
            <?php foreach (array_keys($levels) as $level): ?><td class="c"><?= $line !== null && !$line['is_claim'] && $row['level'] === $level ? $num($line['hours']) : '' ?></td><?php endforeach; ?>
            <td class="c"><?= $line !== null && $line['is_claim'] ? $range : '' ?></td>
            <?php foreach (array_keys($levels) as $level): ?><td class="c"><?= $line !== null && $line['is_claim'] && $row['level'] === $level ? $num($line['hours']) : '' ?></td><?php endforeach; ?>
            <?php foreach (array_keys($levels) as $level): ?><td class="r"><?= $line !== null && $line['is_claim'] && $row['level'] === $level ? $money((float) $line['amount']) : '' ?></td><?php endforeach; ?>
            <?php if ($day['holiday'] !== null): ?><?php if ($i === 0): ?><td class="note" rowspan="<?= $count ?>">หยุด<br><?= e($day['holiday']) ?></td><?php endif; ?>
            <?php else: ?><td class="note"><?= $spread !== null ? '<span>' . e($spread[$i] ?? '') . '</span>' : implode('<br>', array_map('e', $line['note'] ?? [])) ?></td><?php endif; ?>
        </tr>
        <?php endfor; ?>
        <?php endforeach; ?>
        <tr class="d"><td colspan="6" class="r">รวม</td><?php foreach (array_keys($levels) as $level): ?><td class="c"><?= $num($week['normal'][$level]) ?></td><?php endforeach; ?><td class="r">รวม</td><?php foreach (array_keys($levels) as $level): ?><td class="c"><?= $num($week['claim'][$level]) ?></td><?php endforeach; ?><?php foreach (array_keys($levels) as $level): ?><td class="r"><?= $money((float) $week['money'][$level]) ?></td><?php endforeach; ?><td></td></tr>
        <tr><td colspan="6" class="r">รวมทั้งสิ้น</td><td colspan="3" class="c"><?= $num(array_sum($week['normal'])) ?></td><td class="r">รวมทั้งสิ้น</td><td colspan="3" class="c"><?= $num(array_sum($week['claim'])) ?></td><td colspan="3" class="c"><?= $money((float) array_sum($week['money'])) ?></td><td></td></tr>
    </table>
    <p class="claim-indent">ได้ตรวจสอบใบเบิกค่าสอนเกินภาระงานสอน กับตารางเรียน ตารางสอน ประจำภาคเรียนที่ <?= e($termShown) ?> แล้ว ขอรับรองว่าผู้เบิกมีสิทธิ์เบิก</p>
    <p class="claim-between"><span>ค่าสอนเกินภาระงานสอนได้ตามระเบียบและจำนวนเงินที่ขอเบิกจริง</span><span>- ได้ตรวจสอบวันมาปฏิบัติราชการถูกต้องแล้ว</span></p>
    <div class="claim-signs is-weekly">
        <?= $sign($name($person['name']), '', 'ผู้ขอเบิก') ?><?= $sign($name($signers['head']), '', 'หัวหน้าแผนกวิชา') ?><?= $sign($name($signers['hr']), '', 'หัวหน้างานบริหารและพัฒนาทรัพยากรบุคคล') ?>
        <i></i><?= $sign($name($signers['curriculum']), '', 'หัวหน้างานพัฒนาหลักสูตรและการจัดการเรียนรู้') ?>
    </div>
</div></article>
<?php endforeach; ?>
<?php endforeach; ?>
