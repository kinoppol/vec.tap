<?php if ($problem !== ''): ?>
<div class="banner warn"><?= e($problem) ?></div>
<?php return; endif; ?>
<?php
$termId = (int) $term['id'];
$periodId = (int) ($period['id'] ?? 0);
$closed = $period !== null && $period['closed_at'] !== null;
$base = ['term' => $termId, 'dept' => $dept, 'period' => $periodId];
$link = static fn (array $query): string => e(url(claims_url($query + $base)));
$hidden = static function (string $action, array $extra = []) use ($base, $tab): string {
    $html = Csrf::field();
    foreach (['action' => $action, 'tab' => $tab] + $extra + $base as $name => $value) {
        $html .= '<input type="hidden" name="' . e((string) $name) . '" value="' . e((string) $value) . '">';
    }
    return $html;
};
$action = e(url('/claims'));
$money = static fn (float $value): string => number_format($value, 2);
$time = static fn (int $period): string => str_replace(':', '.', ScheduleEngine::TIMES[$period - 1] ?? '');
$span = static fn (int $start, int $hours): string => $time($start) . '–' . $time($start + $hours) . ' (คาบ ' . $start . ($hours > 1 ? '–' . ($start + $hours - 1) : '') . ')';
$tabs = ['summary' => ['สรุปและพิมพ์', 'bi-printer'], 'lessons' => ['คาบสอน', 'bi-calendar3'], 'changes' => ['ลา สอนแทน ชดเชย สลับคาบ', 'bi-arrow-left-right'], 'split' => ['แบ่งคาบเบิก', 'bi-scissors'], 'groups' => ['จำนวนผู้เรียน', 'bi-people']] + ($admin ? ['settings' => ['ตั้งค่า', 'bi-gear']] : []);
?>
<div class="card toolbar claim-pick">
    <form method="get" action="<?= $action ?>" class="row-actions">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label>ภาคเรียน
            <select name="term" onchange="this.form.period && (this.form.period.value = ''); this.form.submit()">
                <?php foreach ($terms as $item): ?><option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $termId ? 'selected' : '' ?>><?= e($item['label']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label>แผนกวิชา
            <select name="dept" onchange="this.form.period && (this.form.period.value = ''); this.form.submit()">
                <?php if ($depts === []): ?><option value="">ยังไม่มีข้อมูลแผนก</option><?php endif; ?>
                <?php foreach ($depts as $item): ?><option value="<?= e($item) ?>" <?= $item === $dept ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
            </select>
        </label>
        <?php if ($periods !== []): ?>
        <label>งวดเบิก
            <select name="period" onchange="this.form.submit()">
                <option value="" hidden></option>
                <?php foreach ($periods as $item): ?><option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $periodId ? 'selected' : '' ?>>สัปดาห์ที่ <?= (int) $item['week_from'] ?>–<?= (int) $item['week_to'] ?><?= $item['closed_at'] !== null ? ' (ปิดแล้ว)' : '' ?></option><?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <noscript><button class="btn" type="submit">แสดง</button></noscript>
    </form>
</div>
<div class="toolbar plain"><div class="tabs">
    <?php foreach ($tabs as $key => $meta): ?><a class="tab <?= $tab === $key ? 'on' : '' ?>" href="<?= $link(['tab' => $key]) ?>"><i class="bi <?= $meta[1] ?>"></i> <?= e($meta[0]) ?></a><?php endforeach; ?>
</div></div>
<?php if ($tab === 'settings') { require app_root() . '/views/partials/claims_settings.php'; return; } ?>
<?php if (!$started): ?>
<div class="banner warn">ภาคเรียนนี้ยังไม่มีวันเปิดภาคเรียน จึงนับสัปดาห์ไม่ได้<?= $admin ? ' ซิงค์จาก RVC-ONE ที่ ตั้งค่า › ซิงค์ RVC-ONE หรือกรอกเองที่แท็บตั้งค่า' : ' ให้ผู้ดูแลซิงค์จาก RVC-ONE หรือตั้งค่าให้' ?></div>
<?php return; endif; ?>
<?php if ($dept === ''): ?><p class="empty">ยังไม่มีครูที่ระบุแผนก ซิงค์ข้อมูลครูจาก RVC-ONE ก่อน</p><?php return; endif; ?>
<?php if ($tab === 'lessons') { require app_root() . '/views/partials/claims_lessons.php'; return; } ?>
<?php if ($closed): ?><div class="banner ok">งวดนี้ปิดเมื่อ <?= e(thai_datetime((string) $period['closed_at'])) ?> เอกสารเป็นฉบับที่เก็บไว้ แก้ไขไม่ได้<?= $admin ? '' : ' ถ้าต้องแก้ให้ผู้ดูแลหรืองานวิชาการยกเลิกการปิดงวด' ?></div><?php endif; ?>
<?php if ($period === null && $tab !== 'summary'): ?><p class="empty">สร้างงวดเบิกที่แท็บสรุปและพิมพ์ก่อน</p><?php return; endif; ?>

<?php if ($tab === 'summary'): ?>
    <?php if ($periods !== []): ?>
    <section class="card">
        <header class="card-head"><strong>งวดเบิกทั้งหมด</strong><a class="btn" href="#new-period"><i class="bi bi-plus-lg"></i> สร้างงวดใหม่</a></header>
        <p class="hint">ทำหลายงวดพร้อมกันได้ ไม่ต้องปิดงวดก่อนหน้า ปิดงวดเมื่อเอกสารเรียบร้อยแล้วเพื่อเก็บฉบับที่พิมพ์ไว้</p>
        <div class="table-wrap"><table>
            <thead><tr><th>งวด</th><th>สถานะ</th><th class="num">คาบเบิก</th><th class="num">จำนวนเงิน</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($periodDocs as $item): ?>
                <?php
                $row = $item['period'];
                $id = (int) $row['id'];
                $weeks = (int) $row['week_from'] . '–' . (int) $row['week_to'];
                $warn = array_sum(array_map(static fn (array $person): int => array_sum(array_map(static fn (array $week): int => count($week['warnings']), $person['weeks'])), $item['doc']['people']));
                ?>
                <tr class="<?= $id === $periodId ? 'is-current' : '' ?>">
                    <td><a href="<?= $link(['tab' => 'summary', 'period' => $id]) ?>"><strong>สัปดาห์ที่ <?= $weeks ?></strong></a><small><?= e(Overload::shortDate($item['doc']['start']) . ' ถึง ' . Overload::shortDate($item['doc']['end'])) ?></small></td>
                    <td><?php if ($row['closed_at'] !== null): ?><span class="tone-ok"><i class="bi bi-lock"></i> ปิดแล้ว</span><?php else: ?>กำลังทำ<?php if ($warn > 0): ?><small class="tone-danger"><?= $warn ?> จุดที่ควรตรวจ</small><?php endif; ?><?php endif; ?></td>
                    <td class="num"><?= array_sum(array_map(static fn (array $person): int => (int) array_sum($person['summary']['claim']), $item['doc']['people'])) ?></td>
                    <td class="num"><?= $money((float) $item['doc']['total']) ?></td>
                    <td><div class="row-actions">
                        <?php if ($id !== $periodId): ?><a class="btn" href="<?= $link(['tab' => 'summary', 'period' => $id]) ?>">ดูข้อมูล</a><?php endif; ?>
                        <a class="btn" href="<?= e(url('/claims/print?period=' . $id)) ?>"><i class="bi bi-printer"></i> พิมพ์</a>
                        <?php if ($row['closed_at'] === null): ?>
                            <a class="btn" href="<?= $link(['tab' => 'summary', 'period' => $id]) ?>#edit-period">แก้ไข</a>
                            <form method="post" action="<?= $action ?>" data-confirm="ปิดงวดสัปดาห์ที่ <?= $weeks ?>? <?= $warn > 0 ? 'ยังมี ' . $warn . ' จุดที่ควรตรวจ ' : '' ?>หลังปิดแล้วแก้การลา สอนแทน และการแบ่งคาบของงวดนี้ไม่ได้"><?= $hidden('close', ['period' => $id]) ?><button class="btn btn-line" type="submit"><i class="bi bi-lock"></i> ปิดงวด</button></form>
                            <form method="post" action="<?= $action ?>" data-confirm="ลบงวดสัปดาห์ที่ <?= $weeks ?>?"><?= $hidden('period_delete', ['period' => $id]) ?><button class="btn btn-danger" type="submit">ลบ</button></form>
                        <?php elseif ($admin): ?>
                            <form method="post" action="<?= $action ?>" data-confirm="ยกเลิกการปิดงวดสัปดาห์ที่ <?= $weeks ?> เพื่อแก้ไข? เอกสารฉบับที่เก็บไว้จะถูกแทนด้วยการคำนวณใหม่"><?= $hidden('reopen', ['period' => $id]) ?><button class="btn" type="submit"><i class="bi bi-unlock"></i> ยกเลิกการปิดงวด</button></form>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
    <?php if ($period !== null): ?>
    <section class="card">
        <header class="card-head">
            <strong>สัปดาห์ที่ <?= $doc['week_from'] ?>–<?= $doc['week_to'] ?> · <?= e(Overload::shortDate($doc['start'])) ?> ถึง <?= e(Overload::shortDate($doc['end'])) ?></strong>
            <div class="row-actions">
                <a class="btn" href="<?= e(url('/claims/print?what=memo&period=' . $periodId)) ?>"><i class="bi bi-file-text"></i> บันทึกข้อความ</a>
                <a class="btn btn-primary" href="<?= e(url('/claims/print?period=' . $periodId)) ?>"><i class="bi bi-printer"></i> พิมพ์ทั้งชุด</a>
            </div>
        </header>
        <?php if ($doc['people'] === []): ?><p class="empty">ยังไม่มีคาบสอนของครูแผนกนี้ในภาคเรียนนี้</p><?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>ครู</th><th class="num">คาบปกติ</th><th class="num">คาบเบิก</th><th class="num">จำนวนเงิน</th><th>คาบเบิกแต่ละสัปดาห์</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($doc['people'] as $person): ?>
                <?php
                $notes = [];
                $points = 0;
                foreach ($person['weeks'] as $week) {
                    foreach ($week['warnings'] as $text) {
                        $points++;
                        // จำนวนผู้เรียนที่ขาดแสดงเป็นช่องกรอกแทนข้อความ
                        if ($closed || !str_ends_with($text, Overload::NO_COUNT)) {
                            $notes[] = 'สัปดาห์ ' . $week['no'] . ': ' . $text;
                        }
                    }
                }
                ?>
                <tr id="teacher-<?= (int) $person['id'] ?>">
                    <td><strong><?= e($person['name']) ?></strong><?php if ($points > 0): ?><details class="claim-warn"><summary><i class="bi bi-exclamation-triangle"></i> <?= $points ?> จุดที่ควรตรวจ</summary><?php foreach ($notes as $text): ?><div><?= e($text) ?></div><?php endforeach; ?><?php require app_root() . '/views/partials/claims_missing.php'; ?></details><?php endif; ?></td>
                    <td class="num"><?= array_sum($person['summary']['normal']) ?></td>
                    <td class="num"><?= array_sum($person['summary']['claim']) ?></td>
                    <td class="num"><?= $money((float) $person['summary']['total']) ?></td>
                    <td><?= e(implode(' · ', array_map(static fn (array $week): string => (string) array_sum($week['claim']), $person['weeks']))) ?></td>
                    <td><div class="row-actions"><a class="btn" href="<?= $link(['tab' => 'split', 'teacher' => $person['id']]) ?>">แบ่งคาบ</a><a class="btn" href="<?= e(url('/claims/print?period=' . $periodId . '&teacher=' . $person['id'])) ?>"><i class="bi bi-printer"></i> พิมพ์</a></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="3">รวม <?= e(Overload::bahtText((float) $doc['total'])) ?></th><th class="num"><?= $money((float) $doc['total']) ?></th><th colspan="2"></th></tr></tfoot>
        </table></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php $last = $periods !== [] ? (int) $periods[count($periods) - 1]['week_to'] : 0; ?>
    <?php foreach ($period !== null && !$closed ? ['แก้ไขงวดสัปดาห์ที่ ' . (int) $period['week_from'] . '–' . (int) $period['week_to'] => $period, 'สร้างงวดใหม่' => null] : ['สร้างงวดใหม่' => null] as $title => $item): ?>
    <section class="card" id="<?= $item === null ? 'new-period' : 'edit-period' ?>">
        <header class="card-head"><strong><?= e($title) ?></strong></header>
        <form method="post" action="<?= $action ?>" class="claim-form">
            <?= $hidden('period', ['period' => (int) ($item['id'] ?? 0)]) ?>
            <label>ตั้งแต่สัปดาห์ที่<input type="number" name="week_from" min="1" max="30" required value="<?= (int) ($item['week_from'] ?? $last + 1) ?>"></label>
            <label>ถึงสัปดาห์ที่<input type="number" name="week_to" min="1" max="30" required value="<?= (int) ($item['week_to'] ?? $last + 4) ?>"></label>
            <label>วันที่ในเอกสาร<input type="date" name="doc_date" required value="<?= e((string) ($item['doc_date'] ?? date('Y-m-d'))) ?>"></label>
            <button class="btn <?= $item === null && $period === null ? 'btn-primary' : '' ?>" type="submit"><?= $item === null ? 'สร้างงวด' : 'บันทึก' ?></button>
        </form>
        <?php if ($item === null): ?><p class="hint">หนึ่งงวดมีได้ไม่เกิน <?= Claims::MAX_WEEKS ?> สัปดาห์ สัปดาห์ที่ 1 เริ่มวันจันทร์ที่ <?= e(Overload::longDate(Overload::monday((string) $term['start_date'], 1))) ?></p><?php endif; ?>
    </section>
    <?php endforeach; ?>

<?php elseif ($tab === 'changes'): ?>
    <?php require app_root() . '/views/partials/claims_changes.php'; ?>

<?php elseif ($tab === 'groups'): ?>
    <section class="card">
        <header class="card-head"><strong>จำนวนผู้เรียนของกลุ่มที่แผนกนี้สอน</strong></header>
        <p class="hint">ใช้คิดอัตราต่อคาบ เว้นว่างไว้เพื่อใช้จำนวนในข้อมูลพื้นฐาน กรอกเมื่อจำนวนไม่ตรงหรือกลุ่มนั้นไม่มีในระบบ เช่น กลุ่ม ป.ตรี จำนวนที่กรอกใช้ร่วมกันทุกแผนกในภาคเรียนนี้</p>
        <?php if ($groups === []): ?><p class="empty">ยังไม่มีกลุ่ม</p><?php else: ?>
        <form method="post" action="<?= $action ?>">
            <?= $hidden('groups') ?>
            <div class="claim-groups">
                <?php $index = 0; foreach ($groups as $name => $count): ?>
                <label class="<?= $count <= 0 ? 'is-missing' : '' ?>"><?= e((string) ($loose[$name] ?? $name)) ?><input type="hidden" name="group[<?= $index ?>]" value="<?= e((string) $name) ?>"><input type="number" min="0" max="999" name="students[<?= $index ?>]" value="<?= isset($typed[$name]) ? $typed[$name] : '' ?>" placeholder="<?= isset($typed[$name]) ? '' : ($count > 0 ? $count . ' (จากระบบ)' : 'ยังไม่มีข้อมูล') ?>" <?= $closed ? 'disabled' : '' ?>></label>
                <?php $index++; endforeach; ?>
            </div>
            <?php if (!$closed): ?><button class="btn btn-primary" type="submit">บันทึกจำนวนผู้เรียน</button><?php endif; ?>
        </form>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'split'): ?>
    <?php require app_root() . '/views/partials/claims_split.php'; ?>
<?php endif; ?>
