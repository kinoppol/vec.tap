<?php
$shell = app_shell($currentPage ?? '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
<?php require app_root() . '/views/partials/head.php'; ?>
<title><?= e($shell['pageTitle'] !== '' ? $shell['pageTitle'] . ' · ' : '') ?><?= $shell['settingsTabs'] !== [] ? 'ตั้งค่า · ' : '' ?>จัดตารางอาชีวศึกษา</title>
<script>try { if (localStorage.getItem("vec_nav_rail") === "1") document.documentElement.classList.add("nav-rail"); } catch (error) {}</script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="app-nav">
        <div class="brand-row">
            <a class="brand" href="<?= e(url('/')) ?>">
                <span class="logo-mark">สอศ.</span>
                <span class="brand-text"><strong>จัดตารางอาชีวศึกษา</strong><small>VEC SMART TIMETABLE</small></span>
            </a>
            <button class="nav-close" type="button" data-nav-close aria-label="ปิดเมนู"><i class="bi bi-x-lg"></i></button>
        </div>
        <nav aria-label="เมนูหลัก">
            <div class="nav-group" data-nav-group="main">
                <button class="nav-label" type="button" aria-expanded="true" aria-controls="nav-main"><span>งานจัดตาราง</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                <div class="nav-items" id="nav-main">
                    <?php foreach ($shell['navMain'] as $item): ?>
                        <a class="<?= $item['active'] ? 'active' : '' ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?> href="<?= e($item['href']) ?>"><i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i><span><?= e($item['label']) ?></span></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php $item = $shell['navSettings']; ?>
            <div class="nav-single">
                <a class="<?= $item['active'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>"><i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i><span><?= e($item['label']) ?></span></a>
            </div>
        </nav>
        <script>
            // คืนสถานะหมวดที่ยุบไว้ก่อนหน้าจะแสดง เพื่อไม่ให้เมนูกระตุก
            try {
                (localStorage.getItem("vec_nav_closed") || "").split(",").forEach(function (key) {
                    var group = key && document.querySelector('[data-nav-group="' + key + '"]');
                    if (!group) return;
                    group.classList.add("closed");
                    group.querySelector(".nav-label").setAttribute("aria-expanded", "false");
                });
            } catch (error) {}
        </script>
        <?php $aiText = ($shell['aiConnected'] ? 'AI เชื่อมต่อแล้ว' : 'AI ยังไม่ได้เชื่อมต่อ') . ' · ' . $shell['providerName']; ?>
        <div class="ai-pill" title="<?= e($aiText) ?>">
            <span class="dot <?= $shell['aiConnected'] ? 'on' : '' ?>"></span>
            <span class="ai-pill-text"><?= e($aiText) ?></span>
        </div>
    </aside>
    <div class="nav-backdrop" data-nav-close hidden></div>
    <div class="workspace">
        <header class="topbar">
            <button class="nav-toggle" type="button" data-nav-toggle aria-controls="app-nav" aria-expanded="false" aria-label="เปิดเมนู"><i class="bi bi-list"></i></button>
            <?php if ($shell['canSwitch']): ?>
                <form method="post" action="<?= e(url('/school')) ?>" class="school-switch">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="back" value="<?= e(request_path() . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '')) ?>">
                    <i class="bi bi-building"></i>
                    <select name="school_id" onchange="this.form.submit()">
                        <?php foreach ($shell['schools'] as $school): ?>
                            <option value="<?= (int) $school['id'] ?>" <?= $shell['school'] && (int) $shell['school']['id'] === (int) $school['id'] ? 'selected' : '' ?>><?= e($school['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php else: ?>
                <div class="school-switch static"><i class="bi bi-building"></i><strong><?= e($shell['school']['name'] ?? 'ยังไม่มีสถานศึกษา') ?></strong></div>
            <?php endif; ?>
            <span class="term-pill"><?= e($shell['termLabel']) ?></span>
            <div class="spacer"></div>
            <div class="who">
                <span class="avatar"><?= e($shell['initial']) ?></span>
                <span><strong><?= e($shell['user']['display_name'] ?? '') ?></strong><small><?= e($shell['roleLabel']) ?></small></span>
            </div>
            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= Csrf::field() ?>
                <button class="btn btn-ghost logout-btn" type="submit" title="ออกจากระบบ" aria-label="ออกจากระบบ"><i class="bi bi-box-arrow-right"></i><span>ออกจากระบบ</span></button>
            </form>
        </header>
        <main class="page">
            <?php if ($shell['flash']): ?>
                <div class="banner <?= $shell['flash']['type'] === 'err' ? 'err' : 'ok' ?>"><?= e($shell['flash']['text']) ?></div>
            <?php endif; ?>
            <div class="page-title">
                <span><?= e($shell['school']['name'] ?? '') ?></span>
                <h1><?= e($shell['settingsTabs'] !== [] ? 'ตั้งค่า' : $shell['pageTitle']) ?></h1>
            </div>
            <?php if ($shell['settingsTabs'] !== []): ?>
                <nav class="settings-tabs" aria-label="หัวข้อการตั้งค่า">
                    <?php foreach ($shell['settingsTabs'] as $item): ?>
                        <a class="<?= $item['active'] ? 'on' : '' ?>" <?= $item['active'] ? 'aria-current="page"' : '' ?> href="<?= e($item['href']) ?>"><i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i><?= e($item['label']) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
<?php require app_root() . '/views/partials/chat.php'; ?>
<script src="<?= e(url('/assets/js/app.js')) ?>?v=<?= (int) (@filemtime(app_root() . '/assets/js/app.js') ?: time()) ?>"></script>
</body>
</html>
