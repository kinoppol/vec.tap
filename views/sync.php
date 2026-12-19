<?php
$lastOk = $state['last_ok'] ?? null;
?>
<?php if (!$configured): ?>
<section class="card stack">
    <div class="banner warn"><div>
        <strong>ยังไม่ได้ตั้ง client_secret ของ RVC-ONE</strong>
        <small>เพิ่มค่าใน config/config.php (หรือตั้ง env OA_CLIENT_SECRET) แล้วกลับมาหน้านี้ ผู้ดูแล RVC-ONE คัดลอก secret ได้จากหน้าแก้ไขแอป แท็บ «การเชื่อมต่อ SSO»</small>
    </div></div>
    <pre class="update-cmd">'oa' => [
    'client_secret' => '…',
    // ค่าอื่นมีค่าเริ่มต้นแล้ว: base_url, client_id, redirect_uri, school_id
],</pre>
</section>
<?php endif; ?>

<section class="card stack">
    <header class="card-head">
        <strong>ซิงค์รายชื่อผู้ใช้จาก RVC-ONE</strong>
        <div class="row-actions">
            <form method="post" action="<?= e(url('/sync')) ?>" data-busy-overlay="กำลังซิงค์ผู้ใช้จาก RVC-ONE" data-busy-steps="เชื่อมต่อ RVC-ONE|รอ RVC-ONE ดึงข้อมูลล่าสุดจาก RMS (อาจใช้เวลาหลายนาที)|บันทึกครู บุคลากร และนักเรียน">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="since">
                <button class="btn btn-primary" type="submit" <?= $configured ? '' : 'disabled' ?>><i class="bi bi-arrow-repeat"></i> ซิงค์ตอนนี้</button>
            </form>
            <form method="post" action="<?= e(url('/sync')) ?>" data-busy-overlay="กำลังซิงค์ผู้ใช้ทั้งหมดใหม่" data-busy-steps="เชื่อมต่อ RVC-ONE|รอ RVC-ONE ดึงข้อมูลล่าสุดจาก RMS (อาจใช้เวลาหลายนาที)|บันทึกครู บุคลากร และนักเรียนทุกคน" data-confirm="ดึงรายชื่อผู้ใช้ทั้งหมดจาก RVC-ONE ใหม่ตั้งแต่ต้น? อาจใช้เวลาหลายนาที">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="full">
                <button class="btn" type="submit" <?= $configured ? '' : 'disabled' ?>>ซิงค์ทั้งหมดใหม่</button>
            </form>
        </div>
    </header>
    <dl class="update-meta">
        <dt>สถานศึกษาปลายทาง</dt><dd><?= $school !== null ? e($school) . ' (id ' . (int) $settings['school_id'] . ')' : '<span class="tone-danger">ไม่พบ school_id ' . (int) $settings['school_id'] . '</span>' ?></dd>
        <dt>ซิงค์ล่าสุด</dt><dd><?= e(thai_datetime($state['last_finished_at'] ?? null)) ?><?php if ($lastOk !== null): ?> · <span class="<?= (int) $lastOk === 1 ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) ($state['last_message'] ?? '')) ?></span><?php endif; ?></dd>
        <dt>รอบถัดไปดึงตั้งแต่</dt><dd><?= !empty($state['since_time']) ? '<code>' . e((string) $state['since_time']) . '</code> (เวลาจากเซิร์ฟเวอร์ RVC-ONE)' : 'ยังไม่เคยซิงค์ครบ รอบถัดไปดึงทั้งหมด' ?></dd>
    </dl>
    <p class="hint">ครูและบุคลากรเข้าตารางครู นักเรียนเข้าข้อมูลผู้เรียน จับคู่ด้วยรหัสผู้ใช้ RVC-ONE ครั้งแรกจับคู่ครูเดิมด้วยเลขประจำตัวประชาชน หรือชื่อ-นามสกุลที่ไม่ซ้ำ ผู้ที่ถูกระงับใน RVC-ONE จะถูกปิดบัญชีเข้าใช้และไม่แสดงในรายชื่อครูผู้สอน</p>
</section>

<?php if ($result !== null): ?>
<section class="card">
    <header class="card-head">
        <strong><?= !empty($result['full']) ? 'ผลการซิงค์ทั้งหมดใหม่' : 'ผลการซิงค์ล่าสุด' ?></strong>
        <span class="<?= $result['ok'] ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) $result['message']) ?></span>
    </header>
</section>
<?php endif; ?>

<section class="card stack">
    <header class="card-head"><strong>ตั้งค่าการเชื่อมต่อ</strong></header>
    <dl class="update-meta">
        <dt>client_id</dt><dd><code><?= e($settings['client_id']) ?></code></dd>
        <dt>RVC-ONE</dt><dd><code><?= e($settings['base_url']) ?></code></dd>
        <dt>redirect_uri</dt><dd><code><?= e($settings['redirect_uri']) ?></code></dd>
        <dt>URL เริ่ม SSO ของแอป</dt><dd><code><?= e($startUrl) ?></code><small class="muted"> กรอกที่ช่อง “URL เริ่ม SSO ของแอป” ในหน้าแก้ไขแอปของ RVC-ONE</small></dd>
        <dt>ตั้งเวลาซิงค์</dt><dd><code><?= e($cron) ?></code><small class="muted"> ใส่ใน crontab ของบัญชีที่รันเว็บ (ทุก 30 นาที) เพิ่ม --full เพื่อดึงทั้งหมดใหม่</small></dd>
    </dl>
</section>

<section class="card">
    <header class="card-head"><strong>ประวัติการซิงค์</strong></header>
    <div class="table-wrap">
        <table>
            <thead><tr><th>เมื่อ</th><th>สั่งจาก</th><th>แบบ</th><th>ผล</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= e(thai_datetime((string) ($row['at'] ?? ''))) ?></td>
                    <td><?= ($row['trigger'] ?? '') === 'cli' ? 'ตั้งเวลา/คำสั่ง' : 'หน้าเว็บ' ?></td>
                    <td><?= !empty($row['full']) ? 'ทั้งหมด' : 'เฉพาะที่เปลี่ยน' ?></td>
                    <td class="<?= !empty($row['ok']) ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) ($row['message'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($history === []): ?><tr><td colspan="4" class="muted">ยังไม่มีประวัติ</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
