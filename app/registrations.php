<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$visitedSchools = safe_list('visits');
$schoolOptions = [];
$seenSchools = [];
foreach ($visitedSchools as $v) {
    $name = trim((string) ($v['school_name'] ?? ''));
    $code = trim((string) ($v['school_code'] ?? ''));
    $key = strtolower($name . '|' . $code);
    if ($name === '' || isset($seenSchools[$key])) continue;
    $seenSchools[$key] = true;
    $schoolOptions[] = [
        'name' => $name,
        'code' => $code,
        'label' => $name,
    ];
}
usort($schoolOptions, fn($a, $b) => strcmp($a['label'], $b['label']));

$ourEvents = array_values(array_filter(safe_list('our_events'), fn($e) => strtolower((string) ($e['status'] ?? 'Active')) === 'active'));

if (is_post()) {
    verify_csrf();
    try {
        if (post('action') === 'delete' && is_super()) {
            noco()->destroy('registrations', post('id'));
            flash('success', 'Registration deleted.');
            redirect('registrations');
        }
        $schoolValue = trim((string) post('school_name', ''));
        $schoolName = $schoolValue;
        $schoolCode = trim((string) post('school_code', ''));
        // value may be "name||code"
        if (str_contains($schoolValue, '||')) {
            [$schoolName, $schoolCode] = array_pad(explode('||', $schoolValue, 2), 2, '');
            $schoolName = trim($schoolName);
            $schoolCode = trim($schoolCode);
        }
        noco()->create('registrations', [
            'student_name' => trim((string) post('student_name', '')),
            'district'     => trim((string) post('district', '')),
            'area'         => trim((string) post('area', '')),
            'event_name'   => trim((string) post('event_name', '')),
            'event_item'   => trim((string) post('event_item', '')),
            'phone_number' => trim((string) post('phone_number', '')),
            'amount'       => post('amount', '') !== '' ? (float) post('amount') : null,
            'status'       => in_array((string) post('status', 'Registered'), ['Registered', 'Participated', 'Waiting'], true) ? (string) post('status', 'Registered') : 'Registered',
            'school_name'  => $schoolName,
            'school_id'    => null,
        ]);
        flash('success', 'Student registration added.');
        redirect('registrations');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('registrations');
    }
}

$rows = safe_list('registrations');
$allRows = $rows;
$registeredCount = count($allRows);
$participatedCount = 0;
$waitingCount = 0;
foreach ($allRows as $r) {
    $st = strtolower(trim((string) ($r['status'] ?? ($r['participation_status'] ?? ($r['participated'] ?? '')))));
    if (in_array($st, ['participated', 'present', 'attended', 'yes', '1', 'true'], true)) $participatedCount++;
    elseif (in_array($st, ['waiting', 'pending', 'waitlist', 'not participated', 'absent', 'no', '0', 'false', ''], true)) $waitingCount++;
    else $waitingCount++;
}
$regStats = [
    ['label' => 'Total Students', 'num' => $registeredCount, 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'Participated Students', 'num' => $participatedCount, 'ico' => '&#10003;', 'cls' => 'green'],
    ['label' => 'Waiting Students', 'num' => $waitingCount, 'ico' => '&#9788;', 'cls' => 'blue'],
];
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($r) =>
        str_contains(strtolower((string) ($r['student_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['event_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['event_item'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['district'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['area'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['phone_number'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['status'] ?? '')), $q)
    ));
}
$totalAmount = array_sum(array_map(fn($r) => (float) ($r['amount'] ?? 0), $rows));

render_header('Student Registrations', 'registrations');
?>
<div class="page-head">
  <div><h1>Student Registrations</h1><div class="sub"><?= count($rows) ?> records - Total amount <?= number_format($totalAmount, 2) ?></div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('reg-modal', [], ['reset' => 1, 'title' => 'Add Registration', 'submit-label' => 'Save Registration']) ?>>+ Add Registration</button>
  </div>
</div>


<div class="stats">
<?php foreach ($regStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('registrations')) ?>">
  <input type="search" name="q" list="registrations-suggestions" autocomplete="off" placeholder="Search student, school, event, district, area..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['student_name', 'school_name', 'event_name', 'event_item', 'district', 'area', 'phone_number', 'status'], 'registrations-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('registrations')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No registrations found.</div><?php else: ?>
  <table>
    <thead><tr><th>Student</th><th>District</th><th>Area</th><th>Event Name</th><th>Event Item</th><th>Status</th><th>Phone</th><th>Amount</th><th>School (Visited)</th><th>Created</th><?php if (is_super()): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['student_name'] ?: '-') ?></strong></td>
        <td><?= h($r['district'] ?: '-') ?></td>
        <td><?= h($r['area'] ?: '-') ?></td>
        <td><?= h($r['event_name'] ?: '-') ?></td>
        <td><?= h($r['event_item'] ?: '-') ?></td>
        <td><?= badge($r['status'] ?? 'Registered') ?></td>
        <td><?= h($r['phone_number'] ?: '-') ?></td>
        <td><?= h($r['amount'] ?? '-') ?></td>
        <td><?= h($r['school_name'] ?: '-') ?></td>
        <td><?= h(fmt_date($r['created_at'] ?? null)) ?></td>
        <?php if (is_super()): ?><td><form method="post" action="<?= h(page_url('registrations')) ?>" onsubmit="return confirm('Delete this registration?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($r['id']) ?>"><button class="btn sm danger" type="submit">X</button></form></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="reg-modal" hidden>
  <div class="modal">
    <header><h3>Add Student Registration</h3><button class="btn ghost sm" type="button" data-close-modal="reg-modal">X</button></header>
    <form method="post" action="<?= h(page_url('registrations')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="body"><div class="form-grid">
        <label class="field">Student name <input name="student_name" required></label>
        <label class="field">District <input name="district"></label>
        <label class="field">Area <input name="area"></label>
        <label class="field">Event name
          <select name="event_name" required>
            <option value="">- Select event -</option>
            <?php
              $regEventNames = [];
              foreach (safe_list('events') as $ev) {
                  $en = trim((string) ($ev['event_name'] ?? ''));
                  if ($en !== '' && !in_array($en, $regEventNames, true)) $regEventNames[] = $en;
              }
              sort($regEventNames, SORT_NATURAL | SORT_FLAG_CASE);
              foreach ($regEventNames as $en): ?>
              <option value="<?= h($en) ?>"><?= h($en) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Event item
          <select name="event_item">
            <option value="">- Select event item -</option>
            <?php foreach ($ourEvents as $ev): ?>
              <option value="<?= h($ev['event_name'] ?? '') ?>"><?= h($ev['event_name'] ?? '') ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Registered','Participated','Waiting'] as $st): ?>
              <option value="<?= h($st) ?>"><?= h($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Phone number <input name="phone_number"></label>
        <label class="field">Amount <input name="amount" type="number" step="0.01"></label>
        <label class="field full">School
          <select name="school_name">
            <option value="">- Select visited school -</option>
            <?php foreach ($schoolOptions as $s): ?>
              <option value="<?= h($s['name'] . '||' . $s['code']) ?>"><?= h($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php if (!$schoolOptions): ?><div class="field full" style="color:var(--text-muted);font-size:12px">No visited schools found yet. Add a School Visit first.</div><?php endif; ?>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="reg-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
