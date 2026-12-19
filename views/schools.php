<section class="card stack narrow">
    <h2>เพิ่มสถานศึกษา</h2>
    <p class="hint">แต่ละสถานศึกษาได้ภาคเรียน นโยบายเริ่มต้น และแถวตั้งค่า AI ของตนเอง แยกจากแห่งอื่น</p>
    <form method="post" action="<?= e(url('/schools')) ?>" class="stack">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <label>ชื่อสถานศึกษา<input name="name" required></label>
        <button class="btn btn-primary" type="submit">เพิ่มสถานศึกษา</button>
    </form>
</section>
<?php foreach ($rows as $school): ?>
<section class="card">
    <header class="card-head"><strong><?= e($school['name']) ?></strong></header>
    <p class="hint">ผู้ใช้เข้าสู่ระบบผ่าน RVC-ONE ครูได้บัญชีบทบาทครูผู้สอนเมื่อเข้าครั้งแรก กำหนดบทบาทอื่นหรือผูกบัญชีเดิมกับรหัสผู้ใช้ RVC-ONE ได้ที่นี่</p>
    <ul class="user-list">
        <?php foreach ($school['users'] as $person): ?>
            <li>
                <strong><?= e($person['display_name']) ?></strong>
                <code><?= e($person['username']) ?></code>
                <?php if ($person['role'] === 'superadmin'): ?>
                    <span><?= e(role_label('superadmin')) ?></span>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/schools')) ?>" class="user-access">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="user_update">
                        <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
                        <select name="role" aria-label="บทบาท">
                            <?php foreach (['school_admin', 'scheduler', 'teacher'] as $role): ?>
                                <option value="<?= e($role) ?>" <?= $person['role'] === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input name="oa_user_id" value="<?= e((string) ($person['oa_user_id'] ?? '')) ?>" inputmode="numeric" pattern="\d{1,10}" placeholder="รหัสผู้ใช้ RVC-ONE" aria-label="รหัสผู้ใช้ RVC-ONE">
                        <label class="check"><input type="checkbox" name="is_active" value="1" <?= (int) ($person['is_active'] ?? 1) === 1 ? 'checked' : '' ?>> เปิดใช้งาน</label>
                        <button class="btn" type="submit">บันทึก</button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <?php if ($school['users'] === []): ?><li class="empty">ยังไม่มีผู้ใช้ของสถานศึกษานี้</li><?php endif; ?>
    </ul>
</section>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="empty">ยังไม่มีสถานศึกษา</p><?php endif; ?>
