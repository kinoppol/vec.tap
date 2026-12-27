<?php
$kinds = [
    'group' => 'ตารางเรียน',
    'teacher' => 'ตารางสอน',
    'room' => 'ตารางใช้ห้องเรียน',
];
$termQuery = $termId > 0 ? '&term=' . (int) $termId : '';
$kindQuery = 'kind=' . rawurlencode($kind) . $termQuery;
?>
<div class="toolbar print-tools">
    <?php if ($terms !== []): ?>
        <form method="get" action="<?= e(url('/print')) ?>" class="term-switch">
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <label>ภาคเรียน
                <select name="term" onchange="this.form.submit()" aria-label="ภาคเรียนที่พิมพ์">
                    <?php foreach ($terms as $item): ?>
                        <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === (int) $termId ? 'selected' : '' ?>><?= e($item['label']) ?><?= (int) $item['is_current'] === 1 ? ' (ปัจจุบัน)' : '' ?> · <?= (int) $item['group_count'] ?> กลุ่ม</option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    <?php endif; ?>
    <div class="tabs">
        <?php foreach ($kinds as $key => $label): ?>
            <a class="tab <?= $kind === $key ? 'on' : '' ?>" href="<?= e(url('/print?kind=' . $key . $termQuery)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <?php if ($options !== []): ?>
        <?php if ($kind === 'teacher'): ?>
            <?php
            $selectedLabel = '';
            if (!$showAll) {
                foreach ($options as $option) {
                    if ((int) $option['id'] === $selectedId) {
                        $selectedLabel = (string) $option['label'];
                        break;
                    }
                }
            }
            ?>
            <div class="group-filter" data-teacher-filter>
                <input type="search" value="<?= e($selectedLabel) ?>" placeholder="พิมพ์ชื่อครู" autocomplete="off" aria-label="ค้นชื่อครู" aria-expanded="false" aria-controls="teacher-filter-list">
                <div class="group-filter-list" id="teacher-filter-list" data-teacher-list>
                    <?php foreach ($options as $option): ?>
                        <a href="<?= e(url('/print?kind=teacher' . $termQuery . '&id=' . (int) $option['id'])) ?>" data-search="<?= e((string) $option['label']) ?>" <?= !$showAll && (int) $option['id'] === $selectedId ? 'aria-current="true"' : '' ?>>
                            <strong><?= e((string) $option['label']) ?></strong>
                        </a>
                    <?php endforeach; ?>
                    <p class="empty" data-teacher-empty hidden>ไม่พบครูที่ตรงกับคำค้น</p>
                </div>
            </div>
        <?php else: ?>
        <form method="get" action="<?= e(url('/print')) ?>" class="inline">
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <?php if ($termId > 0): ?><input type="hidden" name="term" value="<?= (int) $termId ?>"><?php endif; ?>
            <select name="id" onchange="this.form.submit()" aria-label="เลือกรายการที่จะพิมพ์">
                <?php foreach ($options as $option): ?>
                    <option value="<?= (int) $option['id'] ?>" <?= (int) $option['id'] === $selectedId ? 'selected' : '' ?>><?= e($option['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>
        <div class="print-actions">
        <?php if ($showAll): ?>
            <a class="btn" href="<?= e(url('/print?' . $kindQuery . '&id=' . $selectedId)) ?>">แสดงทีละรายการ</a>
        <?php else: ?>
            <a class="btn" href="<?= e(url('/print?' . $kindQuery . '&all=1')) ?>">แสดงทั้งหมด</a>
        <?php endif; ?>
        <button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer"></i> พิมพ์</button>
        </div>
    <?php endif; ?>
</div>
<?php if ($rvcCount > 0): ?>
    <p class="hint print-tools"><i class="bi bi-cloud-arrow-down"></i> ลงตารางจาก RVC-ONE ของภาคเรียนนี้บนกระดานให้อัตโนมัติ (ข้อมูลล่าสุด <?= e(thai_datetime((string) $rvcFetched)) ?>) <?php if ($rvcMissing > 0): ?>คาบที่มีเครื่องหมาย <i class="bi bi-cloud-arrow-down"></i> มีใน RVC-ONE แต่ลงกระดานไม่ได้หรือไม่ตรงกับกระดาน <a href="<?= e(url('/schedule?' . ltrim($termQuery, '&') . '#rvc-report')) ?>">ดูเหตุผล</a><?php else: ?>ทุกคาบอยู่บนกระดานแล้ว<?php endif; ?></p>
<?php endif; ?>
<?php if ($showAll): ?><p class="hint print-tools">กำลังแสดงเฉพาะรายการที่มีคาบเรียนแล้ว กดพิมพ์เพื่อสั่งพิมพ์ทั้งหมด</p><?php endif; ?>
<?php if ($options === []): ?>
    <p class="empty">ยังไม่มีข้อมูลสำหรับพิมพ์ตารางนี้</p>
<?php elseif ($sheets === []): ?>
    <p class="empty">ยังไม่มีคาบเรียนให้พิมพ์</p>
<?php endif; ?>
<?php if ($guessed): ?><p class="hint print-tools">ชั่วโมง ท. และ ป. ของวิชาที่แผนการเรียนยังไม่ได้แยกไว้ คำนวณจากหน่วยกิตกับจำนวนคาบต่อสัปดาห์ ถ้าไม่ตรงหลักสูตร แก้ ท-ป-น ของวิชานั้นในแผนการเรียน</p><?php endif; ?>
<?php if ($sheets !== []): ?><link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;700&display=swap" rel="stylesheet"><?php endif; ?>
<?php foreach ($sheets as $sheet): ?>
    <?php
    // แบบฟอร์มมีรายวิชาข้างละ 9 แถว ตารางสอนมีแถวรวมแยก ตารางอื่นใช้แถวสุดท้ายฝั่งขวาเป็นแถวรวม
    $subjects = $sheet['subjects'];
    $ownTotalRow = $kind === 'teacher';
    $rowCount = max(9, (int) ceil((count($subjects) + ($ownTotalRow ? 0 : 1)) / 2));
    $total = ['t' => 0, 'p' => 0, 'n' => 0, 'h' => 0];
    foreach ($subjects as $subject) {
        foreach ($total as $key => $sum) {
            $total[$key] = $sum + (int) $subject[$key];
        }
    }
    ?>
    <article class="print-sheet">
        <div class="print-paper" style="--rows: <?= $rowCount + ($ownTotalRow ? 2 : 1) ?>">
            <div class="print-head">
                <div class="print-info">
                    <img src="<?= e(url('/assets/img/ovec.png')) ?>" alt="สำนักงานคณะกรรมการการอาชีวศึกษา">
                    <h2><?= e($schoolName) ?></h2>
                    <dl>
                        <dt><?= $kind === 'teacher' ? 'ภาคเรียน' : 'ภาคเรียนที่' ?></dt><dd><?= e(PrintSheet::termText($termLabel)) ?></dd>
                        <?php foreach ($sheet['info'] as $label => $value): ?>
                            <dt><?= e($label) ?></dt><dd><?= e($value) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
                <table class="print-subjects">
                    <colgroup><?php for ($side = 0; $side < 2; $side++): ?><col class="c-code"><col><col class="c-num"><col class="c-num"><col class="c-num"><col class="c-num"><?php endfor; ?></colgroup>
                    <thead><tr><?php for ($side = 0; $side < 2; $side++): ?><th>รหัสวิชา</th><th>ชื่อรายวิชา</th><th>ท.</th><th>ป.</th><th>น.</th><th>ช.</th><?php endfor; ?></tr></thead>
                    <tbody>
                    <?php for ($row = 0; $row < $rowCount; $row++): ?>
                        <tr>
                            <?php foreach ([$row, $row + $rowCount] as $index): ?>
                                <?php if (!$ownTotalRow && $index === $rowCount * 2 - 1): ?>
                                    <td></td><th class="is-total">รวม</th><th><?= $total['t'] ?></th><th><?= $total['p'] ?></th><th><?= $total['n'] ?></th><th><?= $total['h'] ?></th>
                                <?php else: ?>
                                    <?php $subject = $subjects[$index] ?? null; ?>
                                    <td><?= PrintSheet::fitCode((string) ($subject['code'] ?? '')) ?></td><td class="is-name"><?= e((string) ($subject['name'] ?? '')) ?></td><td><?= e((string) ($subject['t'] ?? '')) ?></td><td><?= e((string) ($subject['p'] ?? '')) ?></td><td><?= e((string) ($subject['n'] ?? '')) ?></td><td><?= e((string) ($subject['h'] ?? '')) ?></td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endfor; ?>
                    <?php if ($ownTotalRow): ?>
                        <tr><td></td><th class="is-total">รวม</th><th><?= $total['t'] ?></th><th><?= $total['p'] ?></th><th><?= $total['n'] ?></th><th><?= $total['h'] ?></th><td colspan="6">(รวมใน: <?= $sheet['inOut'][0] ?>) (รวมนอก: <?= $sheet['inOut'][1] ?>)</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <table class="print-table">
                <tbody>
                    <tr>
                        <th>เวลา</th><th>07:40 - 08:00</th>
                        <?php for ($period = 1; $period <= ScheduleEngine::LAST_PERIOD; $period++): ?>
                            <th><?= e(ScheduleEngine::TIMES[$period - 1] . ' - ' . ScheduleEngine::TIMES[$period]) ?></th>
                        <?php endfor; ?>
                    </tr>
                    <tr>
                        <th>วัน/คาบ</th>
                        <th class="print-flag" rowspan="<?= count(ScheduleEngine::DAYS) + 1 ?>"><span>กิจกรรมหน้าเสาธง</span></th>
                        <?php for ($period = 1; $period <= ScheduleEngine::LAST_PERIOD; $period++): ?><th><?= $period ?></th><?php endfor; ?>
                    </tr>
                <?php foreach (ScheduleEngine::DAYS as $day => $dayName): ?>
                    <tr class="print-day">
                        <th>วัน<?= e($dayName) ?></th>
                        <?php foreach (ScheduleEngine::printDaySpans($sheet['grid'][$day]) as $cell): ?>
                            <td<?= (int) $cell['span'] > 1 ? ' colspan="' . (int) $cell['span'] . '"' : '' ?><?= count($cell['items']) > 1 ? ' class="is-crowded"' : '' ?>>
                                <?php foreach ($cell['items'] as $item): ?>
                                    <div class="print-lesson<?= !empty($item['from_rvc']) ? ' from-rvc' : '' ?>"<?= !empty($item['from_rvc']) ? ' title="มีใน RVC-ONE แต่ลงกระดานไม่ได้หรือไม่ตรงกับกระดาน"' : '' ?>>
                                        <?php foreach (PrintSheet::cellLines($kind, $item) as $line => $text): ?>
                                            <span><?= e($text) ?><?php if ($line === 0 && !empty($item['from_rvc'])): ?> <i class="bi bi-cloud-arrow-down" aria-label="จาก RVC-ONE"></i><?php endif; ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($sheet['loose'] !== []): ?>
                <p class="print-loose">อยู่นอกตารางนี้ (ยังไม่ลงเวลาใน RMS หรือไม่ใช่วันจันทร์–ศุกร์): <?= e(implode(', ', array_map(static fn (array $row): string => trim($row['subject_code'] . ' ' . $row['subject_name'] . ($row['group_name'] !== '' ? ' (' . $row['group_name'] . ')' : '')), $sheet['loose']))) ?></p>
            <?php endif; ?>
            <div class="print-signs">
                <?php foreach ($sheet['signers'] as $signer): ?>
                    <div><p>ลงชื่อ<span></span></p><p>(<?= $signer['name'] !== '' ? e($signer['name']) : str_repeat('.', 44) ?>)</p><p><?= e($signer['role']) ?></p></div>
                <?php endforeach; ?>
            </div>
        </div>
    </article>
<?php endforeach; ?>
<?php if ($kind === 'teacher' && $options !== []): ?>
<script>
(() => {
    const root = document.querySelector("[data-teacher-filter]");
    if (!root) return;
    const input = root.querySelector("input");
    const list = root.querySelector("[data-teacher-list]");
    if (!input || !list) return;
    const items = [...list.querySelectorAll("[data-search]")];
    const empty = list.querySelector("[data-teacher-empty]");
    const current = input.value;
    let active = -1;

    const shown = () => items.filter((item) => !item.hidden);
    const place = () => {
        const box = input.getBoundingClientRect();
        list.style.position = "fixed";
        list.style.zIndex = "80";
        list.style.left = box.left + "px";
        list.style.top = (box.bottom + 4) + "px";
        list.style.width = Math.max(box.width, 280) + "px";
    };
    const paint = () => {
        items.forEach((item) => item.classList.remove("on"));
        const rows = shown();
        if (rows[active]) {
            rows[active].classList.add("on");
            rows[active].scrollIntoView({ block: "nearest" });
        }
    };
    const open = (query) => {
        const q = query.trim().toLowerCase();
        items.forEach((item) => {
            const hay = (item.dataset.search || "").toLowerCase();
            item.hidden = q !== "" && !hay.includes(q);
        });
        const rows = shown();
        if (empty) empty.hidden = rows.length > 0;
        active = rows.findIndex((item) => item.getAttribute("aria-current") === "true");
        if (active < 0 && q !== "" && rows.length > 0) active = 0;
        list.classList.add("is-open");
        list.style.display = "block";
        input.setAttribute("aria-expanded", "true");
        place();
        paint();
    };
    const close = (restore) => {
        list.classList.remove("is-open");
        list.style.display = "none";
        input.setAttribute("aria-expanded", "false");
        active = -1;
        if (restore) input.value = current;
    };

    input.addEventListener("focus", () => {
        input.select();
        open("");
    });
    input.addEventListener("input", () => open(input.value));
    input.addEventListener("search", () => open(input.value));
    input.addEventListener("keydown", (event) => {
        const rows = shown();
        if (event.key === "ArrowDown" || event.key === "ArrowUp") {
            event.preventDefault();
            if (!list.classList.contains("is-open")) open(input.value === current ? "" : input.value);
            const next = shown();
            if (next.length === 0) return;
            active = event.key === "ArrowDown" ? (active + 1) % next.length : (active - 1 + next.length) % next.length;
            paint();
        } else if (event.key === "Enter") {
            const target = rows[active] || (rows.length === 1 ? rows[0] : null);
            if (!target) return;
            event.preventDefault();
            window.location = target.href;
        } else if (event.key === "Escape") {
            close(true);
            input.blur();
        }
    });
    document.addEventListener("pointerdown", (event) => {
        if (root.contains(event.target) || list.contains(event.target)) return;
        close(true);
    });
    window.addEventListener("resize", place);
    window.addEventListener("scroll", place, true);
})();
</script>
<?php endif; ?>
