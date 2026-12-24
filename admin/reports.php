<?php
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);
if (isset($_GET['export'])) {
    $eventId = (int) ($_GET['event_id'] ?? 0);
    $ev = db_row('SELECT title FROM events WHERE id=? AND deleted_at IS NULL AND status="Published"', [$eventId]);
    if (!$ev) {
        http_response_code(404);
        exit('Event not found');
    }
    $rows = db_all(
        'SELECT IF(r.guest_name IS NULL,u.full_name,CONCAT(r.guest_name," · booked by ",u.full_name)) AS full_name,u.email,u.phone,r.ticket_code,r.status,r.payment_status,r.registered_at,COALESCE(a.status, IF(r.status="Approved", IF(COALESCE(ev.end_date,ev.event_date)<CURDATE(),"Absent","Not checked in"), "-")) AS attendance FROM registrations r JOIN users u ON u.id=r.user_id JOIN events ev ON ev.id=r.event_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',
        [$eventId],
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="event_' . $eventId . '_participants.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Event', $ev['title']]);
    fputcsv($out, [
        'Participant',
        'Email',
        'Phone',
        'Registration code',
        'Registration status',
        'Payment',
        'Registered at',
        'Attendance',
    ]);
    foreach ($rows as $r) {
        fputcsv($out, array_values($r));
    }
    fclose($out);
    exit();
}
/* ---------- search + filter ---------- */
$q = trim($_GET['q'] ?? '');
$when = in_array($_GET['when'] ?? '', ['upcoming', 'today', 'completed'], true) ? $_GET['when'] : '';
$cat = trim($_GET['cat'] ?? '');
$where = [SQL_EVENT_PUBLIC];
$params = []; // drafts never appear in reports
if ($q !== '') {
    $where[] = '(e.title LIKE ? OR e.category LIKE ? OR e.venue LIKE ? OR e.event_date LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($when === 'upcoming') {
    $where[] = 'e.event_date > CURDATE()';
}
if ($when === 'today') {
    $where[] = 'CURDATE() BETWEEN e.event_date AND COALESCE(e.end_date, e.event_date)';
}
if ($when === 'completed') {
    $where[] = 'COALESCE(e.end_date, e.event_date) < CURDATE()';
}
if ($cat !== '') {
    $where[] = 'FIND_IN_SET(?, REPLACE(e.category, ", ", ","))';
    $params[] = $cat;
}
// Order: today + upcoming events at the TOP (soonest first), completed events at the BOTTOM (most recent first).
$events = db_all(
    'SELECT e.id,e.title,e.category,e.venue,e.event_date,e.end_date,e.start_time,e.end_time,e.capacity,COUNT(r.id) registrations, COALESCE(SUM(r.payment_status="Paid"),0) paid, COALESCE(SUM(r.payment_amount),0) revenue,
                           (SELECT COUNT(*) FROM attendance a0 JOIN registrations x0 ON x0.id=a0.registration_id WHERE x0.event_id=e.id) attended
                    FROM events e LEFT JOIN registrations r ON r.event_id=e.id
                   WHERE ' .
        implode(' AND ', $where) .
        ' GROUP BY e.id ' .
        SQL_EVENT_ORDER_SMART,
    $params,
);
$catList = event_categories();
$filtered = $q !== '' || $when !== '' || $cat !== '';
$today = date('Y-m-d');
$tot = ['events' => count($events), 'regs' => 0, 'paid' => 0, 'att' => 0, 'rev' => 0.0];
foreach ($events as $x) {
    $tot['regs'] += (int) $x['registrations'];
    $tot['paid'] += (int) $x['paid'];
    $tot['att'] += (int) $x['attended'];
    $tot['rev'] += (float) $x['revenue'];
}
function rp_pill(string $kind, ?string $v): string {
    $v = (string) $v;
    if ($v === '' || $v === '-') {
        return '<span class="sub">—</span>';
    }
    $map = [
        'Approved' => 'Approved',
        'Pending' => 'Pending',
        'Paid' => 'Approved',
        'Unpaid' => 'Pending',
        'Refunded' => 'Completed',
        'Present' => 'Present',
        'Late' => 'Late',
        'Absent' => 'Full',
        'Not checked in' => 'Completed',
    ];
    return '<span class="pill ' . e($map[$v] ?? '') . '">' . e($v) . '</span>';
}
$pageTitle = 'Event Reports';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Event reports';
require __DIR__ . '/../includes/header.php';
?>
<section class="rp-hero">
    <div class="rp-hero-text">
        <div class="rp-kicker"><i class="bi bi-bar-chart-line me-1"></i>Reports</div>
        <h1>Event Reports</h1>
        <p>
            Event-wise participant details. Upcoming events come first, completed events are at the bottom. Open an event to see its participants or download the CSV.
        </p>
    </div>
    <div class="rp-kpis">
        <div><b><?= $tot['events'] ?></b><small>Events</small></div>
        <div><b><?= $tot['regs'] ?></b><small>Registrations</small></div>
        <div><b><?= $tot['att'] ?></b><small>Attended</small></div>
        <div><b>LKR <?= number_format($tot['rev']) ?></b><small>Collected</small></div>
    </div>
</section>
<form method="get" class="rp-filter">
    <div class="search">
        <i class="bi bi-search"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search event, venue, category, date…" aria-label="Search event reports">
    </div>
    <select name="when" class="form-select" aria-label="Filter by status" onchange="this.form.submit()">
        <option value="">All events</option>
        <?php foreach (['upcoming' => 'Upcoming', 'today' => 'Today', 'completed' => 'Completed'] as $k => $l): ?>
            <option value="<?= $k ?>" <?= $when === $k ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
    </select>
    <select name="cat" class="form-select" aria-label="Filter by category" onchange="this.form.submit()">
        <option value="">All categories</option>
        <?php foreach ($catList as $c): ?>
            <option <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-evenza"><i class="bi bi-search"></i>Search</button>
    <?php if ($filtered): ?>
        <a class="btn btn-outline-secondary" href="admin/reports.php"><i class="bi bi-x-lg"></i>Clear</a>
    <?php endif; ?>
</form>
<div class="sub mb-3">
    Showing
    <b><?= count($events) ?></b>
    event<?= count($events) === 1 ? '' : 's' ?><?= $q !== '' ? ' matching “' . e($q) . '”' : '' ?>.
</div>
<?php if (!$events): ?>
    <div class="cardx text-center sub py-5">
        <i class="bi bi-calendar-x fs-1 d-block mb-2"></i>No events match your search.
    </div>
<?php endif; ?>
<?php foreach ($events as $n => $ev):

$people = db_all(
    'SELECT IF(r.guest_name IS NULL,u.full_name,CONCAT(r.guest_name," · booked by ",u.full_name)) AS full_name,u.email,u.profile_picture,r.ticket_code,r.status,r.payment_status,COALESCE(a.status, IF(r.status="Approved", IF(COALESCE(ev.end_date,ev.event_date)<CURDATE(),"Absent","Not checked in"), "-")) attendance FROM registrations r JOIN users u ON u.id=r.user_id JOIN events ev ON ev.id=r.event_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY r.registered_at DESC, r.id DESC',
    [(int) $ev['id']],
);
$state = ev_is_today($ev) ? 'Today' : (ev_is_past($ev) ? 'Completed' : 'Upcoming');
$cls = ev_is_today($ev) ? 'Ongoing' : (ev_is_past($ev) ? 'Completed' : 'Upcoming');
$ts = strtotime($ev['event_date']);
$cap = (int) $ev['capacity'];
$reg = (int) $ev['registrations'];
$pct = $cap ? min(100, round(($reg / $cap) * 100)) : 0;
?>
<details class="rp-event" <?= $n === 0 ? 'open' : '' ?>>
    <summary>
        <div class="datebox <?= $state === 'Today' ? 'live' : ($state === 'Completed' ? 'done' : '') ?>">
            <small><?= strtoupper(date('M', $ts)) ?></small><span><?= date('d', $ts) ?></span>
        </div>
        <div class="rp-title">
            <b><?= e($ev['title']) ?></b>
            <div class="sub">
                <?= e(ev_dates($ev)) ?><?= ev_days($ev) > 1 ? ' (' . ev_days($ev) . ' days)' : '' ?>
                ·
                <?= e($ev['category']) ?>
                ·
                <i class="bi bi-geo-alt"></i>
                <?= e($ev['venue']) ?>
            </div>
        </div>
        <span class="pill <?= $cls ?>"><?= $state ?></span>
        <div class="rp-mini">
            <div>
                <b><?= $reg ?><?= $cap ? '<span> / ' . $cap . '</span>' : '' ?></b><small>Registered</small>
                <div class="prog"><span style="width:<?= $pct ?>%"></span></div>
            </div>
            <div><b><?= (int) $ev['paid'] ?></b><small>Paid</small></div>
            <div><b><?= (int) $ev['attended'] ?></b><small>Attended</small></div>
        </div>
        <a class="btn btn-evenza btn-sm" href="admin/reports.php?export=1&amp;event_id=<?= (int) $ev['id'] ?>" title="Download Excel-compatible CSV">
            <i class="bi bi-download"></i><span class="d-none d-md-inline">CSV</span>
        </a>
        <i class="bi bi-chevron-down rp-chev"></i>
    </summary>
    <div class="rp-body">
        <?php if (!$people): ?>
            <div class="sub text-center py-4">Nobody has registered for this event yet.</div>
        <?php else: ?>
            <div class="rp-tools">
                <div class="search">
                    <i class="bi bi-search"></i><input type="search" placeholder="Find a participant in this event…" data-rp-filter aria-label="Find a participant">
                </div>
                <span class="sub">
                    <b data-rp-count><?= count($people) ?></b>
                    participant<?= count($people) === 1 ? '' : 's' ?>
                    · newest first
                </span>
            </div>
            <div class="table-responsive">
                <table class="tbl rp-table">
                    <thead>
                        <tr>
                            <th>Participant</th>
                            <th>Registration code</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Attendance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($people as $p): ?>
                            <tr data-rp-row>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <?= avatar_for(preg_replace('/ · booked by .*/u', '', $p['full_name']), $p['profile_picture'], 'avatar', 'width:38px;height:38px;font-size:.8rem') ?>
                                        <div>
                                            <b><?= e($p['full_name']) ?></b>
                                            <div class="sub"><?= e($p['email']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="code"><?= e($p['ticket_code']) ?></span></td>
                                <td><?= rp_pill('s', $p['status']) ?></td>
                                <td><?= rp_pill('p', $p['payment_status']) ?></td>
                                <td><?= rp_pill('a', $p['attendance']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</details>
<?php
endforeach; ?>
<?php
$pageScripts = ['assets/js/reports.js'];
require __DIR__ . '/../includes/footer.php';
