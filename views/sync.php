<?php
$lastOk = $state['last_ok'] ?? null;
?>
<?php if ($school === null): ?>
<div class="banner warn"><div>
    <strong>ยังไม่ได้เลือกสถานศึกษาปลายทาง</strong>
    <small><?= $schools === [] ? 'ระบบยังไม่มีสถานศึกษา เพิ่มที่หน้า สถานศึกษา ก่อน แล้วกลับมาเลือกที่ช่อง «สถานศึกษาปลายทาง» ด้านล่าง' : 'เลือกที่ช่อง «สถานศึกษาปลายทาง» ด้านล่าง ก่อนซิงค์ผู้ใช้หรือให้ครูเข้าผ่าน RVC-ONE' ?></small>
</div></div>
<?php endif; ?>
<?php if (!$configured): ?>
<div class="banner warn"><div>
    <strong>ยังไม่ได้ตั้ง client_secret ของ RVC-ONE</strong>
    <small>ใส่ค่าในฟอร์ม «client_secret» ด้านล่าง ก่อนตั้ง ครูและบุคลากรจะยังเข้าสู่ระบบและซิงค์ไม่ได้</small>
</div></div>
<?php endif; ?>

<section class="card stack">
    <header class="card-head">
        <strong>ซิงค์รายชื่อผู้ใช้จาก RVC-ONE</strong>
        <div class="row-actions">
            <form method="post" action="<?= e(url('/sync')) ?>" data-busy-overlay="กำลังซิงค์ผู้ใช้จาก RVC-ONE" data-busy-steps="เชื่อมต่อ RVC-ONE|รอ RVC-ONE ดึงข้อมูลล่าสุดจาก RMS (อาจใช้เวลาหลายนาที)|บันทึกครู บุคลากร และนักเรียน|ลงตารางสอนบนกระดาน">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="since">
                <button class="btn btn-primary" type="submit" <?= $configured && $school !== null ? '' : 'disabled' ?>><i class="bi bi-arrow-repeat"></i> ซิงค์ตอนนี้</button>
            </form>
            <form method="post" action="<?= e(url('/sync')) ?>" data-busy-overlay="กำลังซิงค์ผู้ใช้ทั้งหมดใหม่" data-busy-steps="เชื่อมต่อ RVC-ONE|รอ RVC-ONE ดึงข้อมูลล่าสุดจาก RMS (อาจใช้เวลาหลายนาที)|บันทึกครู บุคลากร และนักเรียนทุกคน|ลงตารางสอนบนกระดาน" data-confirm="ดึงรายชื่อผู้ใช้ทั้งหมดจาก RVC-ONE ใหม่ตั้งแต่ต้น? อาจใช้เวลาหลายนาที">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="full">
                <button class="btn" type="submit" <?= $configured && $school !== null ? '' : 'disabled' ?>>ซิงค์ทั้งหมดใหม่</button>
            </form>
        </div>
    </header>
    <dl class="update-meta">
        <dt>สถานศึกษาปลายทาง</dt>
        <dd>
            <?php if ($schools === []): ?>
                <span class="tone-danger">ยังไม่มีสถานศึกษาในระบบ</span> · <a href="<?= e(url('/schools')) ?>">เพิ่มสถานศึกษา</a> แล้วกลับมาเลือกที่นี่
            <?php else: ?>
                <form method="post" action="<?= e(url('/sync')) ?>" class="row-actions">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="school">
                    <select name="school_id" aria-label="สถานศึกษาปลายทาง">
                        <?php if ($school === null): ?><option value="" selected disabled>เลือกสถานศึกษา</option><?php endif; ?>
                        <?php foreach ($schools as $item): ?>
                            <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === (int) $settings['school_id'] && $school !== null ? 'selected' : '' ?>><?= e((string) $item['name']) ?> (id <?= (int) $item['id'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn" type="submit">บันทึก</button>
                </form>
                <?php if ($school === null): ?><small class="tone-danger">ไม่พบ school_id <?= (int) $settings['school_id'] ?> ที่ตั้งไว้ เลือกสถานศึกษาที่จะรับครู บุคลากร และนักเรียนจาก RVC-ONE</small><?php endif; ?>
            <?php endif; ?>
        </dd>
        <dt>ซิงค์ล่าสุด</dt><dd><?= e(thai_datetime($state['last_finished_at'] ?? null)) ?><?php if ($lastOk !== null): ?> · <span class="<?= (int) $lastOk === 1 ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) ($state['last_message'] ?? '')) ?></span><?php endif; ?></dd>
        <dt>การลาและไปราชการ</dt><dd><?php if (!empty($state['leave_finished_at'])): ?><?= e(thai_datetime((string) $state['leave_finished_at'])) ?> · <span class="<?= (int) $state['leave_ok'] === 1 ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) $state['leave_message']) ?></span> · <a href="<?= e(url('/leaves')) ?>">ดูประวัติ</a><?php else: ?>ยังไม่เคยโอน<?php endif; ?><br><small>โอนพร้อมการซิงค์ผู้ใช้ทุกรอบ ผู้ดูแล RVC-ONE ต้องเปิดสิทธิ์ «ประวัติการลา/มาสาย» (rms.people_late) ให้แอปนี้ก่อน ไม่เก็บเหตุผลการลา</small></dd>
        <dt>วันเปิด–ปิดภาคเรียนและวันหยุด</dt><dd><?php if (!empty($state['calendar_finished_at'])): ?><?= e(thai_datetime((string) $state['calendar_finished_at'])) ?> · <span class="<?= (int) $state['calendar_ok'] === 1 ? 'tone-ok' : 'tone-danger' ?>"><?= e((string) $state['calendar_message']) ?></span><?php else: ?>ยังไม่เคยโอน<?php endif; ?><br><small>โอนพร้อมการซิงค์ผู้ใช้ทุกรอบ ผู้ดูแล RVC-ONE ต้องเปิดสิทธิ์ «ข้อมูลอ้างอิงการเรียน» (rms.reference) ให้แอปนี้ก่อน</small></dd>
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

<section class="card stack" id="login-mode">
    <header class="card-head"><strong>วิธีเข้าสู่ระบบ</strong></header>
    <?php if (!$ssoReady): ?>
        <div class="banner warn"><div>
            <strong>ยังเลือก «SSO เท่านั้น» ไม่ได้</strong>
            <small><?= $configured ? 'ซิงค์ผู้ใช้จาก RVC-ONE ให้สำเร็จอย่างน้อยหนึ่งรอบก่อน' : 'ตั้ง client_secret แล้วซิงค์ผู้ใช้จาก RVC-ONE ให้สำเร็จอย่างน้อยหนึ่งรอบก่อน' ?></small>
        </div></div>
    <?php elseif ($modeSetting === Auth::MODE_SSO_ONLY && $mode !== Auth::MODE_SSO_ONLY): ?>
        <div class="banner warn">ตั้งไว้เป็น SSO เท่านั้น แต่ตอนนี้ SSO ยังไม่พร้อม ระบบจึงเปิดให้เข้าด้วยรหัสผ่านไปก่อน</div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/sync')) ?>" class="stack">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="login_mode">
        <div class="mode-options">
            <label class="mode-option">
                <input type="radio" name="login_mode" value="<?= e(Auth::MODE_BOTH) ?>" <?= $modeSetting === Auth::MODE_BOTH ? 'checked' : '' ?>>
                <span><strong>SSO และชื่อผู้ใช้กับรหัสผ่าน</strong><small>หน้าเข้าสู่ระบบมีทั้งปุ่ม RVC-ONE และฟอร์มรหัสผ่าน ผู้ใช้ที่มีรหัสผ่านในระบบนี้เข้าได้ทั้งสองทาง</small></span>
            </label>
            <label class="mode-option <?= $ssoReady ? '' : 'is-disabled' ?>">
                <input type="radio" name="login_mode" value="<?= e(Auth::MODE_SSO_ONLY) ?>" <?= $modeSetting === Auth::MODE_SSO_ONLY ? 'checked' : '' ?> <?= $ssoReady ? '' : 'disabled' ?>>
                <span><strong>SSO เท่านั้น</strong><small>ทุกคนเข้าผ่าน RVC-ONE ยกเว้นผู้ดูแลระบบสูงสุดที่เข้าด้วยรหัสผ่านได้จากลิงก์สำรอง</small></span>
            </label>
        </div>
        <button class="btn btn-primary" type="submit" style="align-self:flex-start">บันทึกวิธีเข้าสู่ระบบ</button>
    </form>
    <p class="hint">ลิงก์สำรองสำหรับผู้ดูแลระบบสูงสุดเมื่อ RVC-ONE มีปัญหา: <code><?= e($adminLoginUrl) ?></code> (มีลิงก์นี้ที่ท้ายหน้าเข้าสู่ระบบด้วย)</p>
</section>

<section class="card stack" id="secret">
    <header class="card-head">
        <strong>ตั้งค่าการเชื่อมต่อ</strong>
        <?php if ($configured): ?>
            <form method="post" action="<?= e(url('/sync')) ?>" data-busy-overlay="กำลังทดสอบการเชื่อมต่อ RVC-ONE" data-busy-steps="ส่งคำขอทดสอบไปที่ RVC-ONE|ตรวจ client_id และ client_secret">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="test">
                <button class="btn" type="submit"><i class="bi bi-plug"></i> ทดสอบการเชื่อมต่อ</button>
            </form>
        <?php endif; ?>
    </header>
    <form method="post" action="<?= e(url('/sync')) ?>" class="secret-form" data-busy-overlay="กำลังบันทึกและทดสอบ client_secret" data-busy-steps="บันทึกลง config/config.php|ตรวจ client_id และ client_secret กับ RVC-ONE">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="secret">
        <label>client_secret
            <input type="password" name="client_secret" required maxlength="255" autocomplete="off" spellcheck="false"
                   placeholder="<?= $configured ? 'ตั้งไว้แล้ว ลงท้ายด้วย …' . e($secretHint) . ' (ใส่ค่าใหม่เพื่อเปลี่ยน)' : 'วาง client_secret จากหน้าแก้ไขแอปของ RVC-ONE' ?>">
        </label>
        <button class="btn btn-primary" type="submit"><?= $configured ? 'เปลี่ยน client_secret' : 'บันทึก client_secret' ?></button>
    </form>
    <p class="hint">
        คัดลอกได้จากหน้าแก้ไขแอปของ RVC-ONE แท็บ «การเชื่อมต่อ SSO» ระบบเก็บไว้ใน config/config.php (ไม่อยู่ใน git) และไม่แสดงค่ากลับบนหน้าเว็บ หลังบันทึกจะทดสอบกับ RVC-ONE ให้ทันที
        <?php if ($secretSource === 'env'): ?><br>ตอนนี้ใช้ค่าจาก env OA_CLIENT_SECRET ถ้าบันทึกที่นี่ ค่าใน config จะถูกใช้แทน<?php endif; ?>
    </p>
    <dl class="update-meta">
        <dt>client_id</dt><dd><code><?= e($settings['client_id']) ?></code></dd>
        <dt>RVC-ONE</dt><dd><code><?= e($settings['base_url']) ?></code></dd>
        <dt>redirect_uri</dt><dd><code><?= e($settings['redirect_uri']) ?></code></dd>
        <dt>URL เริ่ม SSO ของแอป</dt><dd><code><?= e($startUrl) ?></code><small class="muted"> กรอกที่ช่อง “URL เริ่ม SSO ของแอป” ในหน้าแก้ไขแอปของ RVC-ONE</small></dd>
        <dt>ตั้งเวลาซิงค์</dt><dd><code><?= e($cron) ?></code><small class="muted"> ใส่ใน crontab ของบัญชีที่รันเว็บ (ทุก 30 นาที) เพิ่ม --full เพื่อดึงทั้งหมดใหม่</small></dd>
    </dl>
</section>

<?php if ($coverage !== null): ?>
<section class="card stack sync-coverage">
    <header class="card-head"><strong>ข้อมูลที่ได้รับจาก RVC-ONE</strong></header>
    <?php if ($dataVersionPending): ?>
        <div class="banner warn"><span>ระบบเริ่มเก็บข้อมูลใหม่จาก RVC-ONE (ข้อมูลบุคคลครบทุกช่องและตารางสอน) การซิงค์รอบถัดไปจะดึงทั้งหมดใหม่หนึ่งครั้งเพื่อเติมข้อมูลของทุกคน หน้าแรกอาจใช้เวลาหลายนาทีเพราะ RVC-ONE ดึงข้อมูลจาก RMS ใหม่ก่อน</span></div>
    <?php endif; ?>
    <p class="hint">จำนวนคนที่มีข้อมูลแต่ละช่อง จากครูและบุคลากร <?= number_format($coverage['staff']) ?> คน และนักเรียน <?= number_format($coverage['students']) ?> คนที่เชื่อม RVC-ONE แล้ว ช่องที่เป็น 0 ทั้งหมดอาจยังไม่ได้เปิดสิทธิ์ให้แอปนี้ในหน้าแก้ไขแอปของ RVC-ONE</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>ข้อมูล</th><th>ครูและบุคลากร</th><th>นักเรียน</th></tr></thead>
            <tbody>
            <?php foreach ($coverage['fields'] as $field): ?>
                <tr>
                    <td><?= e($field['label']) ?></td>
                    <?php foreach (['staff', 'students'] as $kind): ?>
                        <td class="<?= $field[$kind] === 0 && $coverage[$kind] > 0 ? 'muted' : '' ?>"><?= $field[$kind] === null ? '—' : number_format($field[$kind]) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($teaching !== null): ?>
        <p class="hint"><strong>ตารางสอน</strong> RVC-ONE ส่งมาพร้อมการเข้าสู่ระบบ และการซิงค์ผู้ใช้ (ต้องเปิดสิทธิ์ timetable ให้แอปนี้) ระบบลงกระดานจัดตารางให้ทันที คาบที่ลงไม่ได้ดูเหตุผลที่ <a href="<?= e(url('/schedule')) ?>#rvc-report">หน้าจัดตาราง</a>
            <?php if ($teaching['teachers'] > 0): ?>
                · ได้แล้วจากครู <?= number_format($teaching['teachers']) ?> คน <?= number_format($teaching['classes']) ?> รายการ ภาคเรียน <?= e(implode(', ', $teaching['terms'])) ?> ล่าสุดเมื่อ <?= e(thai_datetime((string) $teaching['last'])) ?> ดูได้ที่หน้า พิมพ์ตาราง › ตารางสอน
            <?php else: ?>
                · ยังไม่ได้รับจากครูคนใด
            <?php endif; ?>
        </p>
    <?php endif; ?>
</section>
<?php endif; ?>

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
