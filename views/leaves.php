<?php
$days = static fn (float $value): string => rtrim(rtrim(number_format($value, 1), '0'), '.');
$date = static fn (string $value): string => explode(' ', thai_datetime($value))[0];
?>
<div class="card toolbar">
    <div>
        <strong><?= $ownOnly ? 'ประวัติการลาและไปราชการของฉัน' : 'ประวัติการลาและไปราชการของครูและบุคลากร' ?></strong>
        <p class="hint">ข้อมูลจาก RMS ผ่าน RVC-ONE<?php if (!empty($state['leave_finished_at'])): ?> · ซิงค์ล่าสุด <?= e(thai_datetime((string) $state['leave_finished_at'])) ?><?php endif; ?></p>
    </div>
    <form method="get" action="<?= e(url('/leaves')) ?>" class="row-actions">
        <select name="year" aria-label="ปีงบประมาณ" onchange="this.form.submit()">
            <?php foreach ($years as $item): ?><option value="<?= $item ?>" <?= $item === $year ? 'selected' : '' ?>>ปีงบประมาณ <?= $item ?></option><?php endforeach; ?>
        </select>
        <?php if (!$ownOnly): ?>
            <input type="search" name="q" value="<?= e($query) ?>" placeholder="ชื่อหรือแผนก" aria-label="ค้นชื่อหรือแผนก">
            <button class="btn" type="submit">ค้นหา</button>
        <?php endif; ?>
    </form>
</div>
<?php if ($state !== null && isset($state['leave_ok']) && (int) $state['leave_ok'] === 0): ?>
    <div class="banner warn"><?= e((string) $state['leave_message']) ?></div>
<?php endif; ?>
<?php if ($people === []): ?>
    <p class="empty"><?= empty($state['leave_since']) ? 'ยังไม่ได้โอนประวัติการลาจาก RVC-ONE' : 'ไม่มีรายการในเงื่อนไขนี้' ?></p>
<?php else: ?>
<div class="card table-wrap">
    <table>
        <thead><tr><th>ชื่อ</th><th>สรุปทั้งปีงบประมาณ</th><th>รายการ</th></tr></thead>
        <tbody>
        <?php foreach ($people as $person): ?>
            <tr>
                <td><strong><?= e($person['name']) ?></strong><small><?= e($person['dept']) ?></small></td>
                <td><?php foreach ($person['totals'] as $type => $total): ?><div><?= e($type) ?> <?= $total['times'] ?> ครั้ง <?= e($days($total['days'])) ?> วัน</div><?php endforeach; ?></td>
                <td>
                    <details <?= count($people) === 1 ? 'open' : '' ?>>
                        <summary><?= count($person['items']) ?> รายการ</summary>
                        <?php foreach ($person['items'] as $item): ?>
                            <div><?= e($date((string) $item['start_date'])) ?><?= $item['end_date'] !== $item['start_date'] ? '–' . e($date((string) $item['end_date'])) : '' ?> · <?= e((string) $item['type_name']) ?> · <?= e($days((float) $item['days'])) ?> วัน</div>
                        <?php endforeach; ?>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
