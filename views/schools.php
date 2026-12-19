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
    <ul class="user-list">
        <?php foreach ($school['users'] as $person): ?>
            <li><strong><?= e($person['display_name']) ?></strong> <span><?= e(role_label((string) $person['role'])) ?></span> <code><?= e($person['username']) ?></code><?= (int) ($person['is_active'] ?? 1) === 1 ? '' : ' <small class="tone-danger">ปิดใช้งาน</small>' ?></li>
        <?php endforeach; ?>
        <?php if ($school['users'] === []): ?><li class="empty">ยังไม่มีผู้ใช้ของสถานศึกษานี้</li><?php endif; ?>
    </ul>
    <p><a class="btn" href="<?= e(url('/users?school=' . (int) $school['id'])) ?>"><i class="bi bi-person-gear"></i> จัดการผู้ใช้ของสถานศึกษานี้</a></p>
</section>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="empty">ยังไม่มีสถานศึกษา</p><?php endif; ?>
