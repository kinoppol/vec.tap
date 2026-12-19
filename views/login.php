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
    <h1>เข้าสู่ระบบ</h1>
    <p class="lead">ครูและบุคลากรเข้าสู่ระบบด้วยบัญชี RVC-ONE ของวิทยาลัย</p>
    <?php if (!empty($error)): ?><div class="banner <?= ($error['type'] ?? 'err') === 'err' ? 'err' : 'ok' ?>"><?= e($error['text']) ?></div><?php endif; ?>
    <?php if (!empty($ssoReady)): ?>
        <a class="btn btn-primary btn-lg" href="<?= e(url('/auth/login')) ?>"><i class="bi bi-box-arrow-in-right"></i> ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE</a>
    <?php else: ?>
        <div class="banner warn">ยังไม่ได้ตั้งค่าการเชื่อมต่อ RVC-ONE ผู้ดูแลระบบสูงสุดเข้าด้วยรหัสผ่านด้านล่างเพื่อตั้งค่าได้</div>
    <?php endif; ?>
    <div class="sso-or">หรือ</div>
    <details class="admin-login" <?= empty($ssoReady) ? 'open' : '' ?>>
        <summary>ผู้ดูแลระบบสูงสุดเข้าด้วยรหัสผ่าน</summary>
        <form method="post" action="<?= e(url('/login')) ?>" class="stack">
            <?= Csrf::field() ?>
            <label>ชื่อผู้ใช้<input name="username" required maxlength="254" autocomplete="username"></label>
            <label>รหัสผ่าน<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="btn" type="submit">เข้าสู่ระบบ</button>
        </form>
    </details>
</main>
</body>
</html>
