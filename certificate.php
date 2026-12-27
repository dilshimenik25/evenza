<?php
// Printable certificate. Allowed for: the participant who owns it, or an Administrator.
require __DIR__ . '/includes/auth.php';
require_login();
$me = $_SESSION['user'];

$code = strtoupper(trim($_GET['code'] ?? ''));
// DB QUERY: a certificate exists only if the person attended AND the admin issued it.
$c = db_row(
    'SELECT r.ticket_code, r.user_id, r.guest_name, r.certificate_issued_at,
          u.full_name, e.title, e.event_date, e.end_date, e.venue
     FROM registrations r
     JOIN users u      ON u.id = r.user_id
     JOIN events e     ON e.id = r.event_id
     JOIN attendance a ON a.registration_id = r.id
    WHERE r.ticket_code = ? AND r.certificate_issued_at IS NOT NULL',
    [$code],
);

if (!$c || ($me['role'] !== 'Administrator' && (int) $c['user_id'] !== (int) $me['id'])) {
    http_response_code(404);
    flash('warning', 'Certificate not found.');
    redirect(home_for_role($me['role']));
}
$back = home_for_role($me['role']);
$holder = seat_name($c['guest_name'], $c['full_name']); // the name typed for this seat, not always the account holder
$pageTitle = 'Certificate – ' . $holder;
$layout = 'plain';
$bodyClass = 'cert-page';
$hideFooter = true;
require __DIR__ . '/includes/header.php';
?>
<div class="cert-actions">
    <a href="<?= e($back) ?>" class="btn-ghost">Back</a>
    <button type="button" class="btn btn-evenza" onclick="window.print()">
        <i class="bi bi-printer"></i>Print / Save as PDF
    </button>
</div>
<?php require __DIR__ . '/includes/certificate_view.php'; ?>
<?php require __DIR__ . '/includes/footer.php';
