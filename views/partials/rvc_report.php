<?php
$rvcLists = $rvcReport === null ? [] : array_filter([
    'รายการที่ต้องตรวจ' => $rvcReport['issues'],
    'คาบที่นำออกเพราะไม่มีใน RVC-ONE แล้ว' => $rvcReport['removed'],
]);
?>
<?php if ($rvcReport !== null && ($rvcLists !== [] || $rvcReport['summary'] !== '')): ?>
<details class="card rvc-report" id="rvc-report" <?= $rvcReport['issues'] !== [] ? 'open' : '' ?>>
    <summary><i class="bi bi-cloud-check"></i> ผลการลงกระดานจาก RVC-ONE <small class="muted">ล่าสุด <?= e(thai_datetime((string) $rvcReport['placed_at'])) ?><?= $rvcReport['issues'] !== [] ? ' · ต้องตรวจ ' . count($rvcReport['issues']) . ' รายการ' : '' ?></small></summary>
    <?php if ($rvcReport['summary'] !== ''): ?><p class="hint"><?= e((string) $rvcReport['summary']) ?></p><?php endif; ?>
    <?php foreach ($rvcLists as $rvcTitle => $rvcItems): ?>
        <h3><?= e($rvcTitle) ?> (<?= count($rvcItems) ?>)</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>วันและคาบ</th><th>วิชา</th><th>กลุ่มเรียน</th><th>ครู</th><th>ห้อง</th><th>เหตุผล</th></tr></thead>
                <tbody>
                <?php foreach ($rvcItems as $rvcItem): ?>
                    <tr>
                        <td><?= e($rvcItem['day'] !== '' ? $rvcItem['day'] : '—') ?><?php if ((int) $rvcItem['from'] > 0): ?> คาบ <?= (int) $rvcItem['from'] ?><?= (int) $rvcItem['to'] > (int) $rvcItem['from'] ? '–' . (int) $rvcItem['to'] : '' ?><?php endif; ?></td>
                        <td><?= e(trim($rvcItem['code'] . ' ' . $rvcItem['name'])) ?></td>
                        <td><?= e($rvcItem['group'] !== '' ? $rvcItem['group'] : 'ไม่มีกลุ่มเรียน') ?></td>
                        <td><?= e($rvcItem['teacher'] !== '' ? $rvcItem['teacher'] : '—') ?></td>
                        <td><?= e($rvcItem['room'] !== '' ? $rvcItem['room'] : '—') ?></td>
                        <td><?= e($rvcItem['reason']) ?><?php if (!empty($rvcItem['at'])): ?> <small class="muted"><?= e(thai_datetime((string) $rvcItem['at'])) ?></small><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</details>
<?php endif; ?>
