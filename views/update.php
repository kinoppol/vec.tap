<?php
$checkSteps = 'เชื่อมต่อ remote|ดึงข้อมูล commit ล่าสุด (git fetch)|เปรียบเทียบกับรุ่นปัจจุบัน';
$runSteps = 'ดึงโค้ดล่าสุด (git fetch)|อัปเดตไฟล์ (git reset --hard)|ล้างแคช OPcache|ปรับโครงสร้างฐานข้อมูล (migration)|บันทึกประวัติการอัปเดต';
$warnings = [];
if ($status !== null && $status['dirty'] !== []) {
    $warnings[] = 'ไฟล์ที่แก้บนเซิร์ฟเวอร์ ' . count($status['dirty']) . ' ไฟล์จะถูกทับ';
}
if ($status !== null && $status['ahead'] > 0) {
    $warnings[] = 'commit ในเครื่องที่ยังไม่อยู่บน ' . $status['upstream'] . ' ' . $status['ahead'] . ' รายการจะหายไป';
}
$confirm = 'อัปเดตระบบเป็นรุ่นล่าสุดจาก ' . ($status['upstream'] ?? 'origin/main') . ' ตอนนี้?'
    . ($warnings !== [] ? "\n\nคำเตือน: " . implode(' และ', $warnings) . ' ย้อนคืนไม่ได้' : '');
?>
<?php if ($unavailable !== null): ?>
<section class="card stack narrow">
    <div class="banner warn"><div><strong>ใช้ปุ่มอัปเดตระบบไม่ได้</strong><small><?= e($unavailable) ?></small></div></div>
    <p class="hint">อัปเดตด้วยมือบนเซิร์ฟเวอร์ด้วยคำสั่งนี้ แล้วเปิดหน้า ปรับปรุงฐานข้อมูล เพื่อรันรายการที่ค้าง</p>
    <pre class="update-cmd"><?= e($manual) ?></pre>
</section>
<?php else: ?>
<section class="card stack">
    <header class="card-head">
        <strong>รุ่นที่ติดตั้งอยู่</strong>
        <div class="row-actions">
            <form method="post" action="<?= e(url('/update')) ?>" data-busy-overlay="กำลังตรวจหาอัปเดต" data-busy-steps="<?= e($checkSteps) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="check">
                <button class="btn" type="submit" <?= $permission !== null ? 'disabled' : '' ?>><i class="bi bi-search"></i> ตรวจอัปเดต</button>
            </form>
            <form method="post" action="<?= e(url('/update')) ?>" data-busy-overlay="กำลังอัปเดตระบบ" data-busy-steps="<?= e($runSteps) ?>" data-confirm="<?= e($confirm) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="run">
                <button class="btn btn-primary" type="submit" <?= $permission !== null ? 'disabled' : '' ?>><i class="bi bi-cloud-arrow-down"></i> อัปเดตตอนนี้</button>
            </form>
        </div>
    </header>
    <dl class="update-meta">
        <dt>commit</dt><dd><code><?= e($status['short']) ?></code> <?= e($status['subject']) ?></dd>
        <dt>เมื่อ</dt><dd><?= e(thai_datetime($status['date'])) ?> · <?= e($status['author']) ?></dd>
        <dt>branch</dt><dd><code><?= e($status['branch']) ?></code> → <code><?= e($status['upstream']) ?></code></dd>
    </dl>
    <?php if ($permission !== null): ?>
        <div class="banner err"><div><strong>สิทธิ์ไฟล์ไม่พอ ปุ่มอัปเดตจึงถูกปิดไว้</strong><small><?= e($permission) ?></small></div></div>
    <?php endif; ?>
    <?php if ($status['ahead'] > 0): ?>
        <div class="banner warn"><div><strong>มี commit ในเครื่อง <?= (int) $status['ahead'] ?> รายการที่ยังไม่อยู่บน <?= e($status['upstream']) ?></strong><small>การอัปเดตจะย้ายระบบไปที่ <?= e($status['upstream']) ?> และ commit เหล่านี้จะหายไป ควร push ขึ้น remote ก่อน</small></div></div>
    <?php endif; ?>
    <?php if ($status['dirty'] !== []): ?>
        <div class="banner warn"><div>
            <strong>ไฟล์ที่แก้บนเซิร์ฟเวอร์ <?= count($status['dirty']) ?> ไฟล์จะถูกทับเมื่ออัปเดต</strong>
            <small><?= e(implode(', ', array_slice($status['dirty'], 0, 20))) ?><?= count($status['dirty']) > 20 ? ' …' : '' ?></small>
        </div></div>
    <?php endif; ?>
    <p class="hint">ระบบใช้ git fetch แล้ว reset --hard ไปที่ <?= e($status['upstream']) ?> จึงไม่ติด merge conflict ไฟล์ตั้งค่า (config/) และไฟล์ใน storage/ ไม่ถูกแตะ หลังอัปเดตจะรันรายการปรับปรุงฐานข้อมูลที่ค้างให้อัตโนมัติ</p>
</section>
<?php endif; ?>

<?php if ($result !== null): ?>
<section class="card stack">
    <header class="card-head">
        <strong><?= $result['action'] === 'run' ? 'ผลการอัปเดตล่าสุด' : 'ผลการตรวจอัปเดตล่าสุด' ?></strong>
        <span class="<?= $result['ok'] ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) $result['message']) ?></span>
    </header>
    <?php if (!empty($result['commits'])): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>commit</th><th>รายละเอียด</th><th>ผู้แก้</th><th>เมื่อ</th></tr></thead>
                <tbody>
                <?php foreach ($result['commits'] as $commit): ?>
                    <tr>
                        <td class="mono"><?= e($commit['short']) ?></td>
                        <td><?= e($commit['subject']) ?></td>
                        <td><?= e($commit['author']) ?></td>
                        <td><?= e(thai_datetime($commit['date'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if (!empty($result['migrations'])): ?>
        <p class="hint">รันรายการปรับปรุงฐานข้อมูล: <?= e(implode(', ', $result['migrations'])) ?></p>
    <?php endif; ?>
    <?php if (!empty($result['output'])): ?>
        <details><summary>ผลลัพธ์จาก git</summary><pre><?= e((string) $result['output']) ?></pre></details>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <header class="card-head"><strong>ประวัติการอัปเดต</strong></header>
    <div class="table-wrap">
        <table>
            <thead><tr><th>เมื่อ</th><th>ผู้สั่ง</th><th>การทำงาน</th><th>ผล</th><th>รุ่น</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= e(thai_datetime((string) $row['at'])) ?></td>
                    <td><?= e((string) ($row['name'] ?: $row['user'])) ?><br><small class="muted"><?= e((string) $row['ip']) ?></small></td>
                    <td><?= ($row['action'] ?? '') === 'run' ? 'อัปเดต' : 'ตรวจอัปเดต' ?></td>
                    <td>
                        <span class="<?= !empty($row['ok']) ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) $row['message']) ?></span>
                        <?php if (!empty($row['output'])): ?><details><summary>ดูผลลัพธ์</summary><pre><?= e((string) $row['output']) ?></pre></details><?php endif; ?>
                    </td>
                    <td class="mono"><?= ($row['action'] ?? '') === 'run' && ($row['before'] ?? '') !== '' ? e($row['before'] . ' → ' . $row['after']) : '' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($history === []): ?><tr><td colspan="5" class="muted">ยังไม่มีประวัติ</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
