<?php
// Printable certificate. Allowed for: the participant who owns it, or an Administrator.
require __DIR__ . '/includes/auth.php';
require_login();
$me = $_SESSION['user'];

$code = strtoupper(trim($_GET['code'] ?? ''));
// DB QUERY: a certificate exists only if the person attended AND the admin issued it.
$c = db_row(
  'SELECT r.ticket_code, r.user_id, r.certificate_issued_at,
          u.full_name, e.title, e.event_date, e.venue
     FROM registrations r
     JOIN users u      ON u.id = r.user_id
     JOIN events e     ON e.id = r.event_id
     JOIN attendance a ON a.registration_id = r.id
    WHERE r.ticket_code = ? AND r.certificate_issued_at IS NOT NULL', [$code]);

if (!$c || ($me['role'] !== 'Administrator' && (int) $c['user_id'] !== (int) $me['id'])) {
  http_response_code(404);
  flash('warning', 'Certificate not found.');
  redirect(home_for_role($me['role']));
}
$back = home_for_role($me['role']);
render_head('Certificate – ' . $c['full_name']);
?>
<body class="cert-page">
<div class="cert-actions">
  <a href="<?= e($back) ?>" class="btn-ghost"><i class="bi bi-arrow-left me-1"></i>Back</a>
  <button type="button" class="btn btn-evenza" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print / Save as PDF</button>
</div>

<div class="cert">
  <div class="cert-inner">
    <div class="logo-icon lg"><?= logo_svg() ?></div>
    <div class="cert-brand">EvenzA</div>
    <h1 class="cert-title">Certificate of Participation</h1>
    <p class="cert-small">This is proudly presented to</p>
    <div class="cert-name"><?= e($c['full_name']) ?></div>
    <p class="cert-text">for attending and actively participating in</p>
    <div class="cert-event"><?= e($c['title']) ?></div>
    <p class="cert-text">held on <b><?= date('F j, Y', strtotime($c['event_date'])) ?></b> at <b><?= e($c['venue']) ?></b></p>

    <div class="cert-foot">
      <div><div class="cert-line"></div>Event Organiser<br><span>EvenzA</span></div>
      <div class="cert-id">Certificate ID<br><b class="code"><?= e($c['ticket_code']) ?></b><br>
        <span>Issued <?= date('M j, Y', strtotime($c['certificate_issued_at'])) ?></span></div>
    </div>
  </div>
</div>
</body>
</html>
