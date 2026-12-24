<?php
// ADMIN page: review school-student recommendation letters. Approve = ticket becomes free (no payment needed).
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);
$user = $_SESSION['user'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Please try again.');
        redirect('admin/student_letters.php');
    }
    $id = (int) ($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    // One request = every seat of the same booking (a teacher can ask for many student seats at once).
    $r = db_row(
        'SELECT r.id, r.user_id, r.event_id, COALESCE(r.booking_ref, r.ticket_code) AS ref, u.full_name, u.email, e.title
                 FROM registrations r JOIN users u ON u.id = r.user_id JOIN events e ON e.id = r.event_id
                WHERE r.id = ? AND r.waiver_status = "Pending"',
        [$id],
    );
    if (!$r) {
        flash('warning', 'That request was already reviewed.');
        redirect('admin/student_letters.php');
    }
    $where = 'user_id = ? AND event_id = ? AND COALESCE(booking_ref, ticket_code) = ? AND waiver_status = "Pending"';
    $params = [(int) $r['user_id'], (int) $r['event_id'], $r['ref']];
    $requested = (int) db_val("SELECT COUNT(*) FROM registrations WHERE $where", $params);

    if ($act === 'approve') {
        // The admin may approve fewer seats than were asked for. Extra seats are released back to the event.
        $seats = max(1, min($requested, (int) ($_POST['seats'] ?? $requested)));
        $ids = array_column(db_all("SELECT id FROM registrations WHERE $where ORDER BY id", $params), 'id');
        $keep = array_slice($ids, 0, $seats);
        $drop = array_slice($ids, $seats);
        if ($drop) {
            db_run('DELETE FROM registrations WHERE id IN (' . implode(',', array_map('intval', $drop)) . ')');
        }
        // Free tickets: mark them paid with a zero amount so the QR tickets work and revenue reports stay correct.
        db_run(
            'UPDATE registrations SET waiver_status="Approved", status="Approved", payment_status="Paid", amount_due=0, payment_amount=0,
                   payment_reference="SCHOOL-WAIVER", waiver_note=NULL, waiver_reviewed_at=NOW()
             WHERE id IN (' .
                implode(',', array_map('intval', $keep)) .
                ')',
        );
        @mail(
            $r['email'],
            'Evenza: your free seats are approved - ' . $r['title'],
            "Hi {$r['full_name']},\n\nYour school recommendation letter for {$r['title']} was approved for {$seats} free seat(s). Open My Tickets to see the QR tickets.\n\nEvenza",
            "From: no-reply@evenza.local\r\n",
        );
        flash(
            'success',
            'Approved ' .
                $seats .
                ' free seat(s) for ' .
                $r['full_name'] .
                '.' .
                ($drop ? ' ' . count($drop) . ' requested seat(s) were released.' : ''),
        );
    } elseif ($act === 'reject') {
        $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 250);
        db_run(
            "UPDATE registrations SET waiver_status=\"Rejected\", waiver_note=?, waiver_reviewed_at=NOW() WHERE $where",
            array_merge([$note !== '' ? $note : null], $params),
        );
        @mail(
            $r['email'],
            'Evenza: school-student request not accepted - ' . $r['title'],
            "Hi {$r['full_name']},\n\nYour school recommendation letter for {$r['title']} was not accepted." .
                ($note !== '' ? "\nNote: $note" : '') .
                "\nYou can still pay for your seat from My Tickets.\n\nEvenza",
            "From: no-reply@evenza.local\r\n",
        );
        flash('info', 'Request rejected. The student can still pay for the seats.');
    }
    redirect('admin/student_letters.php');
}

$grp = 'COUNT(*) AS seats, MIN(r.id) AS id, MAX(r.registered_at) AS registered_at';
$cols =
    'r.ticket_name, r.waiver_status, r.waiver_note, MAX(r.waiver_reviewed_at) AS waiver_reviewed_at, u.full_name, u.email, u.phone, e.title, e.event_date';
$gby =
    'GROUP BY r.user_id, r.event_id, COALESCE(r.booking_ref, r.ticket_code), r.waiver_status, r.ticket_name, r.waiver_note, u.full_name, u.email, u.phone, e.title, e.event_date';
$pending = db_all(
    "SELECT $grp, $cols FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id WHERE r.waiver_status=\"Pending\" AND e.deleted_at IS NULL $gby ORDER BY registered_at",
);
$done = db_all(
    "SELECT $grp, $cols FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id WHERE r.waiver_status IN (\"Approved\",\"Rejected\") AND e.deleted_at IS NULL $gby ORDER BY waiver_reviewed_at DESC LIMIT 30",
);
$pageTitle = 'Student letters';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Student letters';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div class="ph-text">
        <h1>School-student letters</h1>
        <p>
            Open the recommendation letter, then approve (the seats become free; you can approve fewer seats than requested) or reject (the student can still pay).
        </p>
    </div>
</div>
<div class="cardx mb-4">
    <h2 class="h5 fw-bold mb-3">Waiting for review <span class="pill Pending ms-1"><?= count($pending) ?></span></h2>
    <?php if (!$pending): ?>
        <div class="sub py-3">No requests waiting. 🎉</div>
    <?php endif; ?>
    <?php foreach ($pending as $p): ?>
        <div class="border-top py-3">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="fw-semibold">
                        <?= e($p['full_name']) ?>
                        <span class="sub">· <?= e($p['email']) ?><?= $p['phone'] ? ' · ' . e($p['phone']) : '' ?></span>
                    </div>
                    <div class="sub">
                        <?= e($p['title']) ?>
                        ·
                        <?= date('M j, Y', strtotime($p['event_date'])) ?>
                        ·
                        <?= e($p['ticket_name'] ?: 'General ticket') ?>
                        ·
                        <b><?= (int) $p['seats'] ?> seat<?= (int) $p['seats'] === 1 ? '' : 's' ?> requested</b>
                        · sent
                        <?= date('M j, g:i A', strtotime($p['registered_at'])) ?>
                    </div>
                </div>
                <a class="btn btn-outline-secondary btn-sm align-self-start" href="waiver_file.php?id=<?= (int) $p['id'] ?>" target="_blank" rel="noopener">
                    <i class="bi bi-file-earmark-text me-1"></i>Open letter
                </a>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <form method="post" class="m-0 d-flex align-items-center gap-2" onsubmit="return confirm('Approve free seats for <?= e(addslashes($p['full_name'])) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="approve">
                    <label class="sub mb-0" for="seats<?= (int) $p['id'] ?>">Seats</label>
                    <input class="form-control form-control-sm" style="width:80px" type="number" id="seats<?= (int) $p['id'] ?>" name="seats" min="1" max="<?= (int) $p['seats'] ?>" value="<?= (int) $p['seats'] ?>" title="You can approve fewer seats than requested">
                    <button class="btn btn-evenza btn-sm"><i class="bi bi-check-lg me-1"></i>Approve · free</button>
                </form>
                <form method="post" class="m-0 d-flex gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="reject">
                    <input class="form-control form-control-sm" name="note" maxlength="250" placeholder="Reason (optional)" style="width:220px">
                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1"></i>Reject</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<div class="cardx">
    <h2 class="h5 fw-bold mb-3">Recently reviewed</h2>
    <?php if (!$done): ?>
        <div class="sub">Nothing reviewed yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Event</th>
                        <th>Seats</th>
                        <th>Result</th>
                        <th>Reviewed</th>
                        <th>Note</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($done as $d): ?>
                        <tr>
                            <td><?= e($d['full_name']) ?><div class="sub"><?= e($d['email']) ?></div></td>
                            <td><?= e($d['title']) ?></td>
                            <td><?= (int) $d['seats'] ?></td>
                            <td>
                                <span class="pill <?= $d['waiver_status'] === 'Approved' ? 'Approved' : 'Completed' ?>">
                                    <?= e($d['waiver_status']) ?>
                                </span>
                            </td>
                            <td>
                                <?= $d['waiver_reviewed_at'] ? date('M j, g:i A', strtotime($d['waiver_reviewed_at'])) : '' ?>
                            </td>
                            <td><?= e($d['waiver_note'] ?? '') ?></td>
                            <td>
                                <a href="waiver_file.php?id=<?= (int) $d['id'] ?>" target="_blank" rel="noopener" class="auth-link">
                                    Letter
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php';
