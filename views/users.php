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
            <div class="person-picker" data-person-picker>
                <input type="hidden" name="teacher_id" value="">
                <input type="text" class="person-search" placeholder="พิมพ์ชื่อครูหรือบุคลากรเพื่อค้นหา (<?= count($people) ?> คน)" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="person-options" aria-autocomplete="list" aria-label="ครูหรือบุคลากร">
                <ul class="person-options" id="person-options" role="listbox" hidden>
                    <?php foreach ($people as $person): ?>
                        <?php $label = (string) $person['name']; $detail = trim(((string) ($person['oa_position'] ?? '')) . ($person['oa_user_id'] === null ? ' (ยังไม่เชื่อม RVC-ONE)' : '')); ?>
                        <li role="option" data-id="<?= (int) $person['id'] ?>" data-label="<?= e($label) ?>"><?= e($label) ?><?php if ($detail !== ''): ?> <small><?= e($detail) ?></small><?php endif; ?></li>
                    <?php endforeach; ?>
                    <li class="person-empty" hidden>ไม่พบรายชื่อที่ตรงกัน</li>
                </ul>
            </div>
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
                    <?php if ($isSuper): ?><td data-label="สถานศึกษา"><?= e((string) ($row['school_name'] ?? '—')) ?></td><?php endif; ?>
                    <td data-label="บทบาท">
                        <select name="role" form="<?= e($formId) ?>" aria-label="บทบาท" <?= $self ? 'disabled' : '' ?>>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e($role) ?>" <?= $row['role'] === $role ? 'selected' : '' ?>><?= e(role_label($role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($self): ?><input type="hidden" name="role" value="<?= e((string) $row['role']) ?>" form="<?= e($formId) ?>"><?php endif; ?>
                    </td>
                    <td data-label="RVC-ONE"><input name="oa_user_id" form="<?= e($formId) ?>" value="<?= e((string) ($row['oa_user_id'] ?? '')) ?>" inputmode="numeric" pattern="\d{1,10}" placeholder="ยังไม่เชื่อม" aria-label="รหัสผู้ใช้ RVC-ONE" class="oa-input"></td>
                    <td data-label="สถานะ">
                        <?php if ($self): ?>
                            <input type="hidden" name="is_active" value="1" form="<?= e($formId) ?>"><span class="tone-ok">เปิดใช้งาน</span>
                        <?php else: ?>
                            <label class="check"><input type="checkbox" name="is_active" value="1" form="<?= e($formId) ?>" <?= (int) $row['is_active'] === 1 ? 'checked' : '' ?>> เปิดใช้งาน</label>
                        <?php endif; ?>
                    </td>
                    <?php if ($passwordLogin): ?>
                        <td data-label="รหัสผ่านใหม่"><input type="password" name="password" form="<?= e($formId) ?>" minlength="8" placeholder="ไม่เปลี่ยน" autocomplete="new-password" aria-label="รหัสผ่านใหม่" class="oa-input"></td>
                    <?php endif; ?>
                    <td class="users-save"><button class="btn" type="submit" form="<?= e($formId) ?>">บันทึก</button></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($users === []): ?><tr><td colspan="7" class="muted">ไม่พบผู้ใช้</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<script>
document.querySelectorAll("[data-person-picker]").forEach((picker) => {
    const form = picker.closest("form");
    const hidden = picker.querySelector('input[name="teacher_id"]');
    const input = picker.querySelector(".person-search");
    const list = picker.querySelector(".person-options");
    const items = [...list.querySelectorAll("li[data-id]")];
    const empty = list.querySelector(".person-empty");
    let active = -1;
    const norm = (text) => text.toLowerCase().replace(/\s+/g, " ").trim();
    items.forEach((li) => { li.dataset.search = norm(li.textContent); });
    const visible = () => items.filter((li) => !li.hidden);
    const open = (show) => { list.hidden = !show; input.setAttribute("aria-expanded", show ? "true" : "false"); };
    const highlight = (index) => {
        const shown = visible();
        items.forEach((li) => li.classList.remove("active"));
        active = shown.length ? Math.max(0, Math.min(index, shown.length - 1)) : -1;
        if (active >= 0) { shown[active].classList.add("active"); shown[active].scrollIntoView({ block: "nearest" }); }
    };
    const filter = () => {
        const words = norm(input.value).split(" ").filter(Boolean);
        items.forEach((li) => { li.hidden = !words.every((w) => li.dataset.search.includes(w)); });
        empty.hidden = visible().length > 0;
        open(true);
        highlight(0);
    };
    const choose = (li) => {
        hidden.value = li.dataset.id;
        input.value = li.dataset.label;
        input.setCustomValidity("");
        open(false);
    };
    input.addEventListener("input", () => { hidden.value = ""; filter(); });
    input.addEventListener("focus", filter);
    input.addEventListener("keydown", (event) => {
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault();
            if (list.hidden) { filter(); return; }
            highlight(active + (event.key === "ArrowDown" ? 1 : -1));
        } else if (event.key === "Enter" && !list.hidden) {
            event.preventDefault();
            const li = visible()[active];
            if (li) choose(li);
        } else if (event.key === "Escape") {
            open(false);
        }
    });
    list.addEventListener("mousedown", (event) => {
        const li = event.target.closest("li[data-id]");
        if (li) { event.preventDefault(); choose(li); }
    });
    input.addEventListener("blur", () => open(false));
    form.addEventListener("submit", (event) => {
        if (hidden.value === "") {
            event.preventDefault();
            input.setCustomValidity("เลือกครูหรือบุคลากรจากรายการก่อน");
            input.reportValidity();
        }
    });
});
</script>
