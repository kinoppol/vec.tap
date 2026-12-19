<!DOCTYPE html>
<html lang="th">
<head>
<?php require app_root() . '/views/partials/head.php'; ?>
<title>เข้าสู่ระบบ · จัดตารางอาชีวศึกษา</title>
</head>
<body class="auth-body">
<main class="auth-card">
    <a class="brand-light" href="<?= e(url('/')) ?>">
        <span class="logo-mark">สอศ.</span>
        <span><strong>จัดตารางอาชีวศึกษา</strong><small>VEC SMART TIMETABLE</small></span>
    </a>
<?php
$ssoOnly = ($mode ?? '') === Auth::MODE_SSO_ONLY;
$showForm = !empty($adminForm) || !$ssoOnly;
?>
    <h1><?= !empty($adminForm) ? 'ผู้ดูแลระบบเข้าด้วยรหัสผ่าน' : 'เข้าสู่ระบบ' ?></h1>
    <?php if (!empty($adminForm)): ?>
        <p class="lead">ทางสำรองสำหรับผู้ดูแลระบบสูงสุด ใช้เมื่อเข้าผ่าน RVC-ONE ไม่ได้</p>
    <?php elseif ($ssoOnly): ?>
        <p class="lead">เข้าสู่ระบบด้วยบัญชี RVC-ONE ของวิทยาลัย</p>
    <?php else: ?>
        <p class="lead">เข้าสู่ระบบด้วยบัญชี RVC-ONE หรือชื่อผู้ใช้และรหัสผ่านของระบบนี้</p>
    <?php endif; ?>
    <?php if (!empty($error)): ?><div class="banner <?= ($error['type'] ?? 'err') === 'err' ? 'err' : 'ok' ?>"><?= e($error['text']) ?></div><?php endif; ?>

    <?php if (empty($adminForm) && !empty($ssoReady)): ?>
        <a class="btn btn-primary btn-lg" href="<?= e(url('/auth/login')) ?>"><i class="bi bi-box-arrow-in-right"></i> ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE</a>
        <?php if ($showForm): ?><div class="sso-or">หรือ</div><?php endif; ?>
    <?php endif; ?>

    <?php if ($showForm): ?>
        <form method="post" action="<?= e(url('/login')) ?>" class="stack">
            <?= Csrf::field() ?>
            <?php if (!empty($adminForm)): ?><input type="hidden" name="admin" value="1"><?php endif; ?>
            <label>ชื่อผู้ใช้หรืออีเมล<input name="username" required maxlength="254" autocomplete="username"></label>
            <label>รหัสผ่าน<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn <?= !empty($adminForm) || empty($ssoReady) ? 'btn-primary' : '' ?>" type="submit">เข้าสู่ระบบ</button>
        </form>
    <?php endif; ?>

    <?php if (!empty($adminForm)): ?>
        <p class="admin-link"><a href="<?= e(url('/login')) ?>"><i class="bi bi-arrow-left"></i> กลับไปหน้าเข้าสู่ระบบ</a></p>
    <?php elseif ($ssoOnly): ?>
        <p class="admin-link"><a href="<?= e(url('/login/admin')) ?>">ผู้ดูแลระบบเข้าด้วยรหัสผ่าน (กรณี RVC-ONE มีปัญหา)</a></p>
    <?php endif; ?>
</main>
</body>
</html>
