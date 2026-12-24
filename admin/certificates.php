<?php
// ADMIN: see who attended, which certificates are already issued, issue / revoke them, and open or verify each one.
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);

$ENDED = SQL_EVENT_ENDED; // finished by date AND end time

function cert_mail(array $c): void {
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://';
    $base = APP_URL;
    $link =
        $scheme .
        ($_SERVER['HTTP_HOST'] ?? 'localhost') .
        $base .
        '/certificate.php?code=' .
        rawurlencode($c['ticket_code']);
    @mail(
        $c['email'],
        'Your Evenza certificate: ' . $c['title'],
        "Hi {$c['full_name']},\n\nThe certificate for " .
            seat_name($c['guest_name'], $c['full_name']) .
            " ({$c['title']}) is available in the Evenza portal: {$link}\n\nEvenza",
        "From: no-reply@evenza.local\r\n",
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Please try again.');
        redirect('admin/certificates.php');
    }
    $act = $_POST['action'] ?? '';
    $back =
        'admin/certificates.php' .
        (($_POST['qs'] ?? '') !== '' ? '?' . preg_replace('/[^A-Za-z0-9=&_%.\-+]/', '', $_POST['qs']) : '');
    try {
        if ($act === 'issue') {
            $c = db_row(
                "SELECT r.id, r.ticket_code, r.guest_name, u.full_name, u.email, e.title FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id
                    JOIN attendance a ON a.registration_id=r.id WHERE r.id=? AND r.certificate_issued_at IS NULL AND e.deleted_at IS NULL AND $ENDED",
                [(int) ($_POST['id'] ?? 0)],
            );
            if ($c) {
                db_run('UPDATE registrations SET certificate_issued_at=NOW() WHERE id=?', [$c['id']]);
                cert_mail($c);
                flash('success', 'Certificate issued to ' . seat_name($c['guest_name'], $c['full_name']) . '.');
            } else {
                flash(
                    'warning',
                    'That certificate cannot be issued (not attended, already issued, or the event is not finished).',
                );
            }
        } elseif ($act === 'issue_event') {
            $eid = (int) ($_POST['event_id'] ?? 0);
            $list = db_all(
                "SELECT r.id, r.ticket_code, r.guest_name, u.full_name, u.email, e.title FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id
                       JOIN attendance a ON a.registration_id=r.id WHERE e.id=? AND r.certificate_issued_at IS NULL AND e.deleted_at IS NULL AND $ENDED",
                [$eid],
            );
            foreach ($list as $c) {
                db_run('UPDATE registrations SET certificate_issued_at=NOW() WHERE id=?', [$c['id']]);
                cert_mail($c);
            }
            flash(
                $list ? 'success' : 'info',
                $list
                    ? count($list) . ' certificate(s) issued for this event.'
                    : 'Nothing to issue for this event (event not finished, or all already issued).',
            );
        } elseif ($act === 'revoke') {
            $n = db_run(
                'UPDATE registrations SET certificate_issued_at=NULL WHERE id=? AND certificate_issued_at IS NOT NULL',
                [(int) ($_POST['id'] ?? 0)],
            );
            flash(
                $n ? 'success' : 'info',
                $n
                    ? 'Certificate withdrawn. The participant can no longer open it.'
                    : 'That certificate was not issued.',
            );
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        flash('danger', 'Database error. Please try again.');
    }
    redirect($back);
}

/* ---------- filters ---------- */
$q = trim($_GET['q'] ?? '');
$eventId = (int) ($_GET['event'] ?? 0);
$st = in_array($_GET['status'] ?? '', ['issued', 'ready', 'waiting'], true) ? $_GET['status'] : '';
$where = ['e.deleted_at IS NULL'];
$p = [];
if ($q !== '') {
    $where[] =
        '(u.full_name LIKE ? OR r.guest_name LIKE ? OR u.email LIKE ? OR e.title LIKE ? OR r.ticket_code LIKE ?)';
    array_push($p, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($eventId) {
    $where[] = 'e.id = ?';
    $p[] = $eventId;
}
if ($st === 'issued') {
    $where[] = 'r.certificate_issued_at IS NOT NULL';
}
if ($st === 'ready') {
    $where[] = "r.certificate_issued_at IS NULL AND $ENDED";
}
if ($st === 'waiting') {
    $where[] = "r.certificate_issued_at IS NULL AND NOT ($ENDED)";
}

$rows = db_all(
    'SELECT r.id, r.ticket_code, r.guest_name, r.certificate_issued_at, a.status AS att, a.checked_in_at, u.full_name, u.email, e.id AS event_id, e.title, e.event_date, e.end_date,
                       (' .
        $ENDED .
        ') AS ended
                  FROM registrations r JOIN attendance a ON a.registration_id = r.id JOIN users u ON u.id = r.user_id JOIN events e ON e.id = r.event_id
                 WHERE ' .
        implode(' AND ', $where) .
        ' ORDER BY (r.certificate_issued_at IS NULL) DESC, r.certificate_issued_at DESC, e.event_date DESC, u.full_name LIMIT 400',
    $p,
);
$all = db_row("SELECT COUNT(*) AS attended, SUM(r.certificate_issued_at IS NOT NULL) AS issued,
                      SUM(r.certificate_issued_at IS NULL AND $ENDED) AS ready, SUM(r.certificate_issued_at IS NULL AND NOT ($ENDED)) AS waiting
                 FROM registrations r JOIN attendance a ON a.registration_id=r.id JOIN events e ON e.id=r.event_id WHERE e.deleted_at IS NULL");
$events = db_all(
    'SELECT DISTINCT e.id, e.title FROM events e JOIN registrations r ON r.event_id=e.id JOIN attendance a ON a.registration_id=r.id WHERE e.deleted_at IS NULL ORDER BY e.title',
);
$qs = $_SERVER['QUERY_STRING'] ?? '';

$pageTitle = 'Certificates';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Certificates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div class="ph-text">
        <h1>Certificates</h1>
        <p>Check who attended, which certificates are issued, and issue them once an event has finished.</p>
    </div>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico b"><i class="bi bi-person-check"></i></div>
            <div>
                <div class="num"><?= (int) $all['attended'] ?></div>
                <div class="lbl">Attended</div>
                <div class="note">checked in at the door</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico g"><i class="bi bi-award"></i></div>
            <div>
                <div class="num"><?= (int) $all['issued'] ?></div>
                <div class="lbl">Issued</div>
                <div class="note">participants can open them</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico o"><i class="bi bi-hourglass-split"></i></div>
            <div>
                <div class="num"><?= (int) $all['ready'] ?></div>
                <div class="lbl">Ready to issue</div>
                <div class="note">event finished, not issued yet</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico v"><i class="bi bi-calendar-event"></i></div>
            <div>
                <div class="num"><?= (int) $all['waiting'] ?></div>
                <div class="lbl">Waiting</div>
                <div class="note">event still running</div>
            </div>
        </div>
    </div>
</div>
<div class="cardx h-auto">
    <form method="get" class="row g-2 align-items-end filter-panel mx-0">
        <div class="col-12 col-lg-4">
            <label class="sub mb-1">Search</label>
            <div class="search w-100">
                <i class="bi bi-search"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email, event or code" aria-label="Search certificates">
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <label class="sub mb-1">Event</label><select name="event" class="form-select" onchange="this.form.submit()">
                <option value="0">All events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int) $ev['id'] ?>" <?= $eventId === (int) $ev['id'] ? 'selected' : '' ?>>
                        <?= e($ev['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-3">
            <label class="sub mb-1">Status</label><select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">All</option>
                <?php foreach (
                    ['issued' => 'Issued', 'ready' => 'Ready to issue', 'waiting' => 'Waiting (event running)']
                    as $k => $l
                ): ?>
                    <option value="<?= $k ?>" <?= $st === $k ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-lg-auto d-flex gap-2">
            <button class="btn btn-evenza"><i class="bi bi-funnel"></i>Apply</button>
            <?php if ($q !== '' || $eventId || $st !== ''): ?>
                <a class="btn btn-outline-secondary" href="admin/certificates.php"><i class="bi bi-x-lg"></i>Clear</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($eventId): ?>
        <form method="post" class="mb-3" onsubmit="return confirm('Issue every pending certificate for this event?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="issue_event"><input type="hidden" name="event_id" value="<?= $eventId ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
            <button class="btn btn-evenza"><i class="bi bi-award"></i>Issue all pending for this event</button>
        </form>
    <?php endif; ?>
    <div class="sub mb-2">
        Showing
        <b><?= count($rows) ?></b>
        attendee<?= count($rows) === 1 ? '' : 's' ?><?= count($rows) === 400 ? ' (first 400)' : '' ?>.
    </div>
    <div class="table-responsive">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Participant</th>
                    <th>Event</th>
                    <th>Attendance</th>
                    <th>Certificate</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="5" class="text-center sub py-4">
                            No attendees match. Certificates are only for people who were checked in.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r):
                $issued = $r['certificate_issued_at'] !== null; ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e(seat_name($r['guest_name'], $r['full_name'])) ?></div>
                        <div class="sub">
                            <?= seat_name($r['guest_name'], $r['full_name']) !== $r['full_name'] ? 'Booked by ' . e($r['full_name']) . ' · ' : '' ?><?= e($r['email']) ?>
                        </div>
                    </td>
                    <td><?= e($r['title']) ?><div class="sub"><?= e(ev_dates($r)) ?></div></td>
                    <td>
                        <span class="pill <?= e($r['att']) ?>"><?= e($r['att']) ?></span>
                        <div class="sub"><?= e(date('j M, g:i A', strtotime($r['checked_in_at']))) ?></div>
                    </td>
                    <td>
                        <?php if ($issued): ?>
                            <span class="pill Approved"><i class="bi bi-check2 me-1"></i>Issued</span>
                            <div class="sub">
                                <?= e(date('j M Y', strtotime($r['certificate_issued_at']))) ?>
                                ·
                                <span class="code"><?= e($r['ticket_code']) ?></span>
                            </div>
                        <?php elseif ($r['ended']): ?>
                            <span class="pill Pending">Ready to issue</span>
                        <?php else: ?>
                            <span class="pill Upcoming">Waiting for event to end</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="row-actions">
                            <?php if ($issued): ?>
                                <a class="btn btn-sm btn-outline-secondary btn-icon" href="certificate.php?code=<?= rawurlencode($r['ticket_code']) ?>" target="_blank" rel="noopener" title="Open certificate" aria-label="Open certificate">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a class="btn btn-sm btn-outline-primary btn-icon" href="verify.php?code=<?= rawurlencode($r['ticket_code']) ?>&amp;sig=<?= e(cert_sig($r['ticket_code'], $r['certificate_issued_at'])) ?>" target="_blank" rel="noopener" title="Verify e-signature" aria-label="Verify e-signature">
                                    <i class="bi bi-patch-check"></i>
                                </a>
                                <form method="post" onsubmit="return confirm('Withdraw this certificate? The participant will no longer be able to open it.')">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
                                    <button class="btn btn-sm btn-outline-danger btn-icon" title="Withdraw certificate" aria-label="Withdraw certificate">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </form>
                            <?php elseif ($r['ended']): ?>
                                <form method="post">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="issue"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
                                    <button class="btn btn-sm btn-evenza"><i class="bi bi-award"></i>Issue</button>
                                </form>
                            <?php else: ?>
                                <span class="sub">Not yet</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php
                endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
