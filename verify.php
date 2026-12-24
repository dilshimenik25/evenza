<?php
// PUBLIC page: anyone can check that a certificate and its e-signature are genuine.
require __DIR__ . '/includes/auth.php';
$code = strtoupper(trim($_GET['code'] ?? '')); $sig = strtoupper(trim($_GET['sig'] ?? ''));
$c = $code === '' ? null : db_row('SELECT r.ticket_code,r.guest_name,r.certificate_issued_at,u.full_name,e.title,e.event_date,e.end_date FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id JOIN attendance a ON a.registration_id=r.id WHERE r.ticket_code=? AND r.certificate_issued_at IS NOT NULL', [$code]);
$ok = $c && $sig !== '' && hash_equals(cert_sig($c['ticket_code'], $c['certificate_issued_at']), $sig);
render_head('Verify certificate'); ?>
<body class="auth-page"><div class="auth-card" style="max-width:520px;width:100%;background:#fff;border-radius:16px;padding:32px;box-shadow:0 10px 30px rgba(0,0,0,.08)">
<h1 class="h4 fw-bold mb-3">Certificate verification</h1>
<?php if ($ok): ?>
  <div class="alert alert-success"><i class="bi bi-patch-check-fill me-1"></i>Valid certificate. The e-signature matches.</div>
  <div class="mb-1"><b>Awarded to:</b> <?= e(seat_name($c['guest_name'], $c['full_name'])) ?></div>
  <div class="mb-1"><b>Event:</b> <?= e($c['title']) ?></div>
  <div class="mb-1"><b>Event date:</b> <?= e(ev_dates($c)) ?></div>
  <div class="mb-1"><b>Issued:</b> <?= date('F j, Y', strtotime($c['certificate_issued_at'])) ?></div>
<?php elseif ($code !== '' || $sig !== ''): ?>
  <div class="alert alert-danger"><i class="bi bi-x-octagon-fill me-1"></i>This certificate could not be verified. The code or e-signature is not valid.</div>
<?php endif; ?>
<?php if (!$ok): ?>
<form method="get" action="verify.php" class="mt-3">
  <label class="form-label fw-semibold" for="vc">Certificate ID</label>
  <input class="form-control mb-2" id="vc" name="code" maxlength="12" value="<?= e($code) ?>" required>
  <label class="form-label fw-semibold" for="vs">E-signature</label>
  <input class="form-control mb-3" id="vs" name="sig" maxlength="16" value="<?= e($sig) ?>" required>
  <button class="btn btn-primary w-100" type="submit">Verify certificate</button>
</form>
<?php endif; ?>
<a class="auth-link mt-3 d-inline-block" href="events.php">Back to events</a>
</div><?php render_footer(); ?></body></html>
