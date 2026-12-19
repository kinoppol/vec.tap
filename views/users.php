<?php
$backQuery = http_build_query(array_filter(['school' => $schoolFilter ?: null, 'role' => $roleFilter ?: null, 'q' => $query ?: null]));
$back = '/users' . ($backQuery !== '' ? '?' . $backQuery : '');
?>
<section class="card stack user-add-card">
    <header class="card-head"><strong>เพิ่มผู้ใช้จากรายชื่อครูและบุคลากร</strong></header>
    <?php if ($addSchool <= 0): ?>
        <p class="hint">ยังไม่มีสถานศึกษา เพิ่มสถานศึกษาก่อนที่หน้า สถานศึกษา</p>
    <?php elseif ($people === []): ?>
        <p class="hint">ครูและบุคลากรของ<?= e((string) $addSchoolName) ?>มีบัญชีครบแล้ว หรือยังไม่ได้ซิงค์รายชื่อจาก RVC-ONE</p>
    <?php else: ?>
        <p class="hint">ใช้มอบบทบาทให้คนที่ยังไม่เคยเข้าระบบ เช่น แต่งตั้งผู้ดูแลระบบใหม่ เมื่อเขาเข้าผ่าน RVC-ONE จะได้บัญชีนี้พร้อมบทบาทที่มอบไว้ (สถานศึกษา: <?= e((string) $addSchoolName) ?>)</p>
        <form method="post" action="<?= e(url('/users')) ?>" class="user-access user-add">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <input type="hidden" name="school_id" value="<?= (int) $addSchool ?>">
            <select name="teacher_id" required aria-label="ครูหรือบุคลากร">
                <option value="" selected disabled>เลือกครูหรือบุคลากร (<?= count($people) ?> คน)</option>
                <?php foreach ($people as $person): ?>
                    <option value="<?= (int) $person['id'] ?>"><?= e((string) $person['name']) ?><?= $person['oa_position'] ? ' · ' . e((string) $person['oa_position']) : '' ?><?= $person['oa_user_id'] === null ? ' (ยังไม่เชื่อม RVC-ONE)' : '' ?></option>
                <?php endforeach; ?>
            </select>
            <select name="role" aria-label="บทบาท">
                <?php foreach ($roles as $role): ?>
                    <option value="<?= e($role) ?>" <?= $role === 'school_admin' ? 'selected' : '' ?>><?= e(role_label($role)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($passwordLogin): ?>
                <input type="password" name="password" minlength="8" placeholder="รหัสผ่าน (ไม่บังคับ)" autocomplete="new-password" aria-label="รหัสผ่าน">
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><i class="bi bi-person-plus"></i> เพิ่มบัญชี</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <form method="get" action="<?= e(url('/users')) ?>" class="user-access user-filter">
        <input name="q" value="<?= e($query) ?>" placeholder="ค้นหาชื่อหรือชื่อผู้ใช้" aria-label="ค้นหา">
        <?php if ($isSuper): ?>
            <select name="school" aria-label="สถานศึกษา">
                <option value="0">ทุกสถานศึกษา</option>
                <?php foreach ($schools as $item): ?>
                    <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $schoolFilter ? 'selected' : '' ?>><?= e((string) $item['name']) ?> (id <?= (int) $item['id'] ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select name="role" aria-label="บทบาท">
            <option value="">ทุกบทบาท</option>
            <?php foreach (['superadmin', 'school_admin', 'scheduler', 'teacher'] as $role): ?>
                <?php if ($role === 'superadmin' && !$isSuper) continue; ?>
                <option value="<?= e($role) ?>" <?= $roleFilter === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn" type="submit"><i class="bi bi-search"></i> ค้นหา</button>
    </form>
    <p class="hint">ผู้ใช้ <?= count($users) ?> บัญชี · ผู้ดูแลระบบสถานศึกษามอบบทบาทได้ถึงผู้ดูแลระบบสถานศึกษา<?= $isSuper ? ' ผู้ดูแลระบบสูงสุดมอบได้ทุกบทบาท' : '' ?> · เปลี่ยนบทบาทหรือปิดบัญชีของตัวเองไม่ได้</p>
    <div class="table-wrap">
        <table class="users-table">
            <thead><tr><th>ผู้ใช้</th><?php if ($isSuper): ?><th>สถานศึกษา</th><?php endif; ?><th>บทบาท</th><th>RVC-ONE</th><th>สถานะ</th><?php if ($passwordLogin): ?><th>รหัสผ่านใหม่</th><?php endif; ?><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $row): ?>
                <?php $self = (int) $row['id'] === (int) $actor['id']; $formId = 'user-' . (int) $row['id']; ?>
                <tr>
                    <td>
                        <strong><?= e((string) $row['display_name']) ?></strong><?= $self ? ' <small class="muted">(คุณ)</small>' : '' ?>
                        <small class="muted"><?= e((string) $row['username']) ?><?= $row['oa_position'] ? ' · ' . e((string) $row['oa_position']) : '' ?></small>
                        <form method="post" action="<?= e(url('/users')) ?>" id="<?= e($formId) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="back" value="<?= e($back) ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                        </form>
                    </td>
                    <?php if ($isSuper): ?><td><?= e((string) ($row['school_name'] ?? '—')) ?></td><?php endif; ?>
                    <td>
                        <select name="role" form="<?= e($formId) ?>" aria-label="บทบาท" <?= $self ? 'disabled' : '' ?>>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e($role) ?>" <?= $row['role'] === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($self): ?><input type="hidden" name="role" value="<?= e((string) $row['role']) ?>" form="<?= e($formId) ?>"><?php endif; ?>
                    </td>
                    <td><input name="oa_user_id" form="<?= e($formId) ?>" value="<?= e((string) ($row['oa_user_id'] ?? '')) ?>" inputmode="numeric" pattern="\d{1,10}" placeholder="ยังไม่เชื่อม" aria-label="รหัสผู้ใช้ RVC-ONE" class="oa-input"></td>
                    <td>
                        <?php if ($self): ?>
                            <input type="hidden" name="is_active" value="1" form="<?= e($formId) ?>"><span class="tone-ok">เปิดใช้งาน</span>
                        <?php else: ?>
                            <label class="check"><input type="checkbox" name="is_active" value="1" form="<?= e($formId) ?>" <?= (int) $row['is_active'] === 1 ? 'checked' : '' ?>> เปิดใช้งาน</label>
                        <?php endif; ?>
                    </td>
                    <?php if ($passwordLogin): ?>
                        <td><input type="password" name="password" form="<?= e($formId) ?>" minlength="8" placeholder="ไม่เปลี่ยน" autocomplete="new-password" aria-label="รหัสผ่านใหม่" class="oa-input"></td>
                    <?php endif; ?>
                    <td><button class="btn" type="submit" form="<?= e($formId) ?>">บันทึก</button></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($users === []): ?><tr><td colspan="7" class="muted">ไม่พบผู้ใช้</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
