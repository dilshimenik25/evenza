<?php
require __DIR__ . '/includes/auth.php'; require_role(['Participant']);
$user = $_SESSION['user']; $uid = (int)$user['id'];

/* Cancel a registration (only before the event, and only if it is not paid) */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok()) { flash('danger', 'Session expired. Please try again.'); redirect('my_tickets.php'); }
  if (($_POST['action'] ?? '') === 'cancel') {
    $eventId = (int)($_POST['event_id'] ?? 0);
    $files = db_all('SELECT r.waiver_file FROM registrations r JOIN events e ON e.id=r.event_id
                      WHERE r.event_id=? AND r.user_id=? AND e.event_date>CURDATE() AND r.payment_status<>"Paid" AND r.waiver_file IS NOT NULL', [$eventId, $uid]);
    $n = db_run('DELETE r FROM registrations r JOIN events e ON e.id=r.event_id
                  WHERE r.event_id=? AND r.user_id=? AND e.event_date>CURDATE() AND r.payment_status<>"Paid"', [$eventId, $uid]);
    if ($n) foreach ($files as $f) { $p = __DIR__ . '/uploads/letters/' . basename((string)$f['waiver_file']); if (is_file($p)) @unlink($p); }
    flash($n ? 'success' : 'warning', $n ? 'Registration cancelled.' : 'This registration cannot be cancelled. Paid registrations must be handled by the organiser.');
  }
  redirect('my_tickets.php');
}

$tickets = db_all('SELECT r.id, r.ticket_code, r.guest_name, r.booking_ref, r.waiver_status, r.waiver_note, r.ticket_name, r.amount_due, r.status, r.payment_status, r.payment_reference,
                          r.certificate_issued_at, e.id AS event_id, e.title, e.venue, e.event_date, e.start_time,
                          a.status AS attended
                     FROM registrations r
                     JOIN events e ON e.id = r.event_id
                     LEFT JOIN attendance a ON a.registration_id = r.id
                    WHERE r.user_id = ?
                    ORDER BY e.event_date DESC, r.registered_at DESC', [$uid]);

render_head('My Tickets'); ?>
<body>
<?php render_sidebar([['Dashboard','bi-grid','participant.php'],['Browse Events','bi-calendar3','browse_events.php'],['My Tickets','bi-ticket-perforated','my_tickets.php',true],['Certificates','bi-award','certificates.php'],['My Profile','bi-person','profile.php']], $user); ?>
<div class="app-main">
<header class="topbar">
  <div><div class="sub">Participant area</div><div class="fw-semibold">Your registrations</div></div>
  <div class="d-flex align-items-center gap-3"><a class="btn-mini" href="browse_events.php"><i class="bi bi-plus-lg me-1"></i>Browse Events</a><?= topbar_user($user) ?></div>
</header>
<main class="content">
<?= flash_render() ?>
<div class="mb-4"><h1 class="h3 fw-bold mb-1">My Tickets</h1><div class="sub">Your registrations, QR tickets, payments and certificates in one place.</div></div>

<?php if (!$tickets): ?>
  <div class="cardx text-center py-5"><i class="bi bi-ticket-perforated fs-1"></i><div class="fw-semibold mt-2">No tickets yet</div>
  <div class="sub mb-3">Browse events and register to see your tickets here.</div><a class="btn btn-evenza btn-sm" href="browse_events.php">Browse Events</a></div>
<?php endif; ?>

<div class="tk-list">
<?php foreach ($tickets as $t):
  $past   = $t['event_date'] < date('Y-m-d');
  $paid   = ($t['payment_status'] ?? 'Unpaid') === 'Paid';
  $showQr = $t['status'] === 'Approved' && !$past && !$t['attended'];
  $amount = (float)$t['amount_due'] > 0 ? 'LKR ' . number_format((float)$t['amount_due'], 2) : 'Free';
?>
  <article class="tk">
    <div class="tk-main">
      <div class="d-flex flex-wrap gap-2 mb-2">
        <?php if ($t['attended']): ?><span class="pill <?= e($t['attended']) ?>">Attended · <?= e($t['attended']) ?></span>
        <?php elseif ($past): ?><span class="pill Completed">Event ended</span>
        <?php else: ?><span class="pill <?= e($t['status']) ?>"><?= e($t['status']) ?></span><?php endif; ?>
        <?php $wv = $t['waiver_status'] ?? 'None'; ?>
        <?php if ($wv === 'Pending'): ?><span class="pill Pending">Letter under review</span>
        <?php elseif ($wv === 'Approved'): ?><span class="pill Approved">Fee waived · School student</span>
        <?php else: ?><span class="pill <?= $paid ? 'Approved' : 'Pending' ?>"><?= $paid ? 'Paid' : 'Payment due' ?></span><?php endif; ?>
        <?php if ($wv === 'Rejected'): ?><span class="pill Completed">Letter not accepted</span><?php endif; ?>
        <?php if ($t['certificate_issued_at']): ?><span class="pill">Certificate ready</span><?php endif; ?>
      </div>
      <h2 class="tk-title"><?= e($t['title']) ?></h2>
      <ul class="tk-meta">
        <li><i class="bi bi-calendar3"></i><?= date('D, M j, Y', strtotime($t['event_date'])) ?> · <?= e(fmt_time($t['start_time'])) ?></li>
        <li><i class="bi bi-geo-alt"></i><?= e($t['venue']) ?></li>
        <li><i class="bi bi-ticket-perforated"></i><?= e($t['ticket_name'] ?: 'General ticket') ?> · <?= e($amount) ?></li>
        <?php if ($wv === 'Rejected' && $t['waiver_note']): ?><li><i class="bi bi-info-circle"></i>Admin note: <?= e($t['waiver_note']) ?></li><?php endif; ?>
        <?php if ($t['guest_name']): ?><li><i class="bi bi-person"></i><?= e($t['guest_name']) ?></li><?php endif; ?>
        <?php if ($paid && $t['payment_reference']): ?><li><i class="bi bi-receipt"></i>Receipt <?= e($t['payment_reference']) ?></li><?php endif; ?>
      </ul>
      <div class="tk-actions">
        <?php if (!$paid && !$past && $wv !== 'Pending'): ?><a class="btn btn-evenza btn-sm" href="payment.php?code=<?= rawurlencode($t['ticket_code']) ?>"><i class="bi bi-credit-card me-1"></i>Pay now (whole booking)</a><?php endif; ?>
        <?php if ($t['certificate_issued_at']): ?><a class="btn btn-outline-secondary btn-sm" href="certificate.php?code=<?= rawurlencode($t['ticket_code']) ?>"><i class="bi bi-award me-1"></i>View certificate</a><?php endif; ?>
        <?php if (!$paid && $t['event_date'] > date('Y-m-d')): ?>
          <form method="post" class="m-0" onsubmit="return confirm('Cancel all unpaid seats you booked for this event?')"><?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel"><input type="hidden" name="event_id" value="<?= (int)$t['event_id'] ?>">
            <button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1"></i>Cancel</button></form>
        <?php endif; ?>
      </div>
    </div>
    <div class="tk-side">
      <?php if ($showQr): ?>
        <div class="tk-qr" data-code="<?= e($t['ticket_code']) ?>" title="Show this QR at the entrance"></div>
        <div class="sub mt-2">Show at entrance</div>
      <?php else: ?>
        <i class="bi bi-qr-code tk-noqr"></i>
        <div class="sub mt-1"><?= $t['status'] !== 'Approved' ? ($wv === 'Pending' ? 'QR appears once your letter is approved' : 'QR appears once approved') : ($t['attended'] ? 'Checked in' : 'Event ended') ?></div>
      <?php endif; ?>
      <div class="code mt-1"><?= e($t['ticket_code']) ?></div>
    </div>
  </article>
<?php endforeach; ?>
</div>
</main>
<?php render_footer(); ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>document.querySelectorAll(".tk-qr").forEach(function(b){new QRCode(b,{text:b.dataset.code,width:380,height:380,correctLevel:QRCode.CorrectLevel.M});});</script>
</body></html>
