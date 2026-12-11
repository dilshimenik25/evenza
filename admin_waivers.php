<?php
// ADMIN page: review school-student recommendation letters. Approve = ticket becomes free (no payment needed).
require __DIR__ . '/includes/auth.php'; require_role(['Administrator']);
$user = $_SESSION['user'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok()) { flash('danger', 'Session expired. Please try again.'); redirect('admin_waivers.php'); }
  $id  = (int)($_POST['id'] ?? 0);
  $act = $_POST['action'] ?? '';
  $r = db_row('SELECT r.id, u.full_name, u.email, e.title
                 FROM registrations r JOIN users u ON u.id = r.user_id JOIN events e ON e.id = r.event_id
                WHERE r.id = ? AND r.waiver_status = "Pending"', [$id]);
  if (!$r) { flash('warning', 'That request was already reviewed.'); redirect('admin_waivers.php'); }

  if ($act === 'approve') {
    // Free ticket: mark it paid with a zero amount so the QR ticket works and revenue reports stay correct.
    db_run('UPDATE registrations SET waiver_status="Approved", status="Approved", payment_status="Paid", amount_due=0, payment_amount=0,
                   payment_reference="SCHOOL-WAIVER", waiver_note=NULL, waiver_reviewed_at=NOW()
             WHERE id=? AND waiver_status="Pending"', [$id]);
    @mail($r['email'], 'Evenza: your free ticket is approved - ' . $r['title'],
          "Hi {$r['full_name']},\n\nYour school recommendation letter for {$r['title']} was approved. Your ticket is free. Open My Tickets to see your QR ticket.\n\nEvenza", "From: no-reply@evenza.local\r\n");
    flash('success', 'Approved. ' . $r['full_name'] . ' now has a free ticket.');
  } elseif ($act === 'reject') {
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 250);
    db_run('UPDATE registrations SET waiver_status="Rejected", waiver_note=?, waiver_reviewed_at=NOW() WHERE id=? AND waiver_status="Pending"', [$note !== '' ? $note : null, $id]);
    @mail($r['email'], 'Evenza: school-student request not accepted - ' . $r['title'],
          "Hi {$r['full_name']},\n\nYour school recommendation letter for {$r['title']} was not accepted." . ($note !== '' ? "\nNote: $note" : '') . "\nYou can still pay for your seat from My Tickets.\n\nEvenza", "From: no-reply@evenza.local\r\n");
    flash('info', 'Request rejected. The student can still pay for the seat.');
  }
  redirect('admin_waivers.php');
}

$cols = 'r.id, r.ticket_name, r.registered_at, r.waiver_status, r.waiver_note, r.waiver_reviewed_at, u.full_name, u.email, u.phone, e.title, e.event_date';
$pending = db_all("SELECT $cols FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id WHERE r.waiver_status=\"Pending\" ORDER BY r.registered_at");
$done    = db_all("SELECT $cols FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id WHERE r.waiver_status IN (\"Approved\",\"Rejected\") ORDER BY r.waiver_reviewed_at DESC LIMIT 30");
render_head('Student letters'); ?>
<body>
<?php render_sidebar([['Dashboard','bi-grid','dashboard.php'],
  ['Events','bi-calendar3','admin_events.php'],
  ['Participants','bi-people','admin_participants.php'],
  ['Student letters','bi-mortarboard','admin_waivers.php',true],
  ['Check-in','bi-upc-scan','checkin.php'],
  ['Events Summary','bi-calendar-event','summary.php'],
  ['Event reports','bi-file-earmark-spreadsheet','reports.php'],
  ['My Profile','bi-person','profile.php']], $user); ?>
<div class="app-main">
<?php render_topbar('Admin area', 'Student letters'); ?>
<main class="content">
<?= flash_render() ?>
<h1 class="h3 fw-bold mb-1">School-student letters</h1>
<p class="sub mb-4">Open the recommendation letter, then approve (ticket becomes free) or reject (the student can still pay).</p>

<div class="cardx mb-4">
  <h2 class="h5 fw-bold mb-3">Waiting for review <span class="pill Pending ms-1"><?= count($pending) ?></span></h2>
  <?php if (!$pending): ?><div class="sub py-3">No requests waiting. 🎉</div><?php endif; ?>
  <?php foreach ($pending as $p): ?>
    <div class="border-top py-3">
      <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
          <div class="fw-semibold"><?= e($p['full_name']) ?> <span class="sub">· <?= e($p['email']) ?><?= $p['phone'] ? ' · ' . e($p['phone']) : '' ?></span></div>
          <div class="sub"><?= e($p['title']) ?> · <?= date('M j, Y', strtotime($p['event_date'])) ?> · <?= e($p['ticket_name'] ?: 'General ticket') ?> · sent <?= date('M j, g:i A', strtotime($p['registered_at'])) ?></div>
        </div>
        <a class="btn btn-outline-secondary btn-sm align-self-start" href="waiver_file.php?id=<?= (int)$p['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-text me-1"></i>Open letter</a>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <form method="post" class="m-0" onsubmit="return confirm('Approve a free ticket for <?= e(addslashes($p['full_name'])) ?>?')"><?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="action" value="approve">
          <button class="btn btn-evenza btn-sm"><i class="bi bi-check-lg me-1"></i>Approve · free ticket</button></form>
        <form method="post" class="m-0 d-flex gap-2"><?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="action" value="reject">
          <input class="form-control form-control-sm" name="note" maxlength="250" placeholder="Reason (optional)" style="width:220px">
          <button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1"></i>Reject</button></form>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="cardx">
  <h2 class="h5 fw-bold mb-3">Recently reviewed</h2>
  <?php if (!$done): ?><div class="sub">Nothing reviewed yet.</div><?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Student</th><th>Event</th><th>Result</th><th>Reviewed</th><th>Note</th><th></th></tr></thead><tbody>
    <?php foreach ($done as $d): ?>
      <tr><td><?= e($d['full_name']) ?><div class="sub"><?= e($d['email']) ?></div></td><td><?= e($d['title']) ?></td>
        <td><span class="pill <?= $d['waiver_status'] === 'Approved' ? 'Approved' : 'Completed' ?>"><?= e($d['waiver_status']) ?></span></td>
        <td><?= $d['waiver_reviewed_at'] ? date('M j, g:i A', strtotime($d['waiver_reviewed_at'])) : '' ?></td>
        <td><?= e($d['waiver_note'] ?? '') ?></td>
        <td><a href="waiver_file.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener" class="auth-link">Letter</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
</main>
<?php render_footer(); ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
