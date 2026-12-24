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
        'SELECT u.full_name,u.email,u.phone,r.ticket_code,r.status,r.payment_status,r.registered_at,a.status AS attendance FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',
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
/* ---------- filters ---------- */
$q = trim($_GET['q'] ?? '');
$when = in_array($_GET['when'] ?? '', ['upcoming', 'today', 'completed'], true) ? $_GET['when'] : '';
$status = ''; // only published events are reported
$cat = trim($_GET['cat'] ?? '');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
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
if ($status !== '') {
    $where[] = 'e.status = ?';
    $params[] = $status;
}
if ($cat !== '') {
    $where[] = 'FIND_IN_SET(?, REPLACE(e.category, ", ", ","))';
    $params[] = $cat;
}
if ($from !== '') {
    $where[] = 'COALESCE(e.end_date, e.event_date) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'e.event_date <= ?';
    $params[] = $to;
}

/* ---------- sorting (whitelist: the column name never comes from the visitor) ---------- */
$sorts = [
    'smart' => null,
    'date' => 'e.event_date',
    'title' => 'e.title',
    'registrations' => 'registrations',
    'capacity' => 'e.capacity',
    'paid' => 'paid',
    'attended' => 'attended',
];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'smart';
$dir = ($_GET['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
$order = $sort === 'smart' ? SQL_EVENT_ORDER_SMART : 'ORDER BY ' . $sorts[$sort] . ' ' . $dir . ', e.id DESC';

/* ---------- one row per event (filtered) ---------- */
$events = db_all(
    'SELECT e.id, e.title, e.category, e.venue, e.event_date, e.end_date, e.capacity, e.status,
                         COUNT(r.id) AS registrations,
                         COALESCE(SUM(r.payment_status = "Paid"), 0) AS paid,
                         COUNT(a.id) AS attended
                    FROM events e
                    LEFT JOIN registrations r ON r.event_id = e.id
                    LEFT JOIN attendance a ON a.registration_id = r.id
                   WHERE ' .
        implode(' AND ', $where) .
        '
                   GROUP BY e.id ' .
        $order,
    $params,
);
$catList = event_categories();
$filtered = $q !== '' || $when !== '' || $status !== '' || $cat !== '' || $from !== '' || $to !== '';
// Clickable column headings keep the current filters.
$th = function (string $key, string $label, string $first = 'asc') use ($sort, $dir) {
    $cur = $sort === $key;
    $next = $cur ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $icon = $cur ? ($dir === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up';
    $qs = http_build_query(array_merge($_GET, ['sort' => $key, 'dir' => $next]));
    return '<th><a class="th-sort' .
        ($cur ? ' active' : '') .
        '" href="admin/summary.php?' .
        e($qs) .
        '">' .
        e($label) .
        ' <i class="bi ' .
        $icon .
        '"></i></a></th>';
};

/* ---------- totals of the rows shown ---------- */
$t = ['events' => count($events), 'regs' => 0, 'cap' => 0, 'paid' => 0, 'att' => 0];
foreach ($events as $x) {
    $t['regs'] += (int) $x['registrations'];
    $t['cap'] += (int) $x['capacity'];
    $t['paid'] += (int) $x['paid'];
    $t['att'] += (int) $x['attended'];
}

/* ---------- overall totals (all events, ignoring the search) ---------- */
$allEvents = (int) db_val('SELECT COUNT(*) FROM events e WHERE e.deleted_at IS NULL AND e.status = "Published"');
$upcomingCnt = (int) db_val(
    'SELECT COUNT(*) FROM events e WHERE e.deleted_at IS NULL AND e.status = "Published" AND COALESCE(e.end_date, e.event_date) >= CURDATE()',
);
$allRegs = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN events e ON e.id=r.event_id WHERE e.deleted_at IS NULL AND e.status = "Published"',
);
$people = (int) db_val(
    'SELECT COUNT(DISTINCT r.user_id) FROM registrations r JOIN events e ON e.id=r.event_id WHERE e.deleted_at IS NULL AND e.status = "Published"',
);
$allPaid = (int) db_val(
    'SELECT COUNT(*) FROM registrations r JOIN events e ON e.id=r.event_id WHERE e.deleted_at IS NULL AND e.status = "Published" AND r.payment_status = "Paid"',
);
$allAttended = (int) db_val(
    'SELECT COUNT(*) FROM attendance a JOIN registrations r ON r.id=a.registration_id JOIN events e ON e.id=r.event_id WHERE e.deleted_at IS NULL AND e.status = "Published"',
);
$allCap = (int) db_val(
    'SELECT COALESCE(SUM(capacity),0) FROM events e WHERE e.deleted_at IS NULL AND e.status = "Published"',
);
$rate = $allRegs ? round(($allAttended / $allRegs) * 100) : 0;
$paidPct = $allRegs ? round(($allPaid / $allRegs) * 100) : 0;

$pageTitle = 'Events Summary';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Summary';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div class="ph-text">
        <h1>Events Summary</h1>
        <p>
            Totals across all events with search, filters and sorting. Export a participant list or open the full report from each row.
        </p>
    </div>
    <div class="ph-actions">
        <a class="btn btn-outline-secondary" href="admin/reports.php">
            <i class="bi bi-file-earmark-spreadsheet"></i>Event reports
        </a><a class="btn btn-evenza" href="admin/events.php"><i class="bi bi-calendar-plus"></i>Manage events</a>
    </div>
</div>
<?= flash_render() ?>
<!-- Overall totals -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico v"><i class="bi bi-calendar3"></i></div>
            <div>
                <div class="num"><?= $allEvents ?></div>
                <div class="lbl">Total events</div>
                <div class="note"><?= $upcomingCnt ?> upcoming · <?= $allEvents - $upcomingCnt ?> completed</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico b"><i class="bi bi-people"></i></div>
            <div>
                <div class="num"><?= $allRegs ?></div>
                <div class="lbl">Registrations</div>
                <div class="note"><?= $people ?> participant<?= $people === 1 ? '' : 's' ?> · <?= $allCap ?> seats</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico g"><i class="bi bi-credit-card"></i></div>
            <div>
                <div class="num"><?= $allPaid ?></div>
                <div class="lbl">Paid</div>
                <div class="note"><?= $paidPct ?>% of registrations</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat">
            <div class="ico o"><i class="bi bi-upc-scan"></i></div>
            <div>
                <div class="num"><?= $allAttended ?></div>
                <div class="lbl">Checked in</div>
                <div class="note"><?= $rate ?>% attendance rate</div>
            </div>
        </div>
    </div>
</div>
<!-- Search + table -->
<div class="cardx" style="height:auto">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="card-title mb-0">All events</h2>
    </div>
    <form method="get" class="row g-2 align-items-end filter-panel mx-0">
        <input type="hidden" name="sort" value="<?= e($sort) ?>"><input type="hidden" name="dir" value="<?= e($dir) ?>">
        <div class="col-12 col-lg-4">
            <label class="sub mb-1">Search</label>
            <div class="search w-100">
                <i class="bi bi-search"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Title, venue, category, date…" aria-label="Search events">
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <label class="sub mb-1">When</label>
            <select name="when" class="form-select" onchange="this.form.submit()">
                <option value="">All events</option>
                <?php foreach (['upcoming' => 'Upcoming', 'today' => 'Today', 'completed' => 'Completed'] as $k => $l): ?>
                    <option value="<?= $k ?>" <?= $when === $k ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="sub mb-1">Category</label>
            <select name="cat" class="form-select" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach ($catList as $c): ?>
                    <option <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="sub mb-1">Sort by</label>
            <select class="form-select" onchange="var u=new URLSearchParams(location.search);var v=this.value.split(':');u.set('sort',v[0]);u.set('dir',v[1]);location.search=u.toString()">
                <?php foreach (
                    [
                        'smart:asc' => 'Upcoming first',
                        'date:desc' => 'Date: newest',
                        'date:asc' => 'Date: oldest',
                        'title:asc' => 'Name A → Z',
                        'title:desc' => 'Name Z → A',
                        'registrations:desc' => 'Most registered',
                        'paid:desc' => 'Most paid',
                        'attended:desc' => 'Most checked in',
                        'capacity:desc' => 'Largest capacity',
                    ]
                    as $k => $l
                ): ?>
                    <option value="<?= $k ?>" <?= $k === $sort . ':' . $dir || ($sort === 'smart' && $k === 'smart:asc') ? 'selected' : '' ?>>
                        <?= $l ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="sub mb-1">From date</label><input type="date" class="form-control" name="from" value="<?= e($from) ?>">
        </div>
        <div class="col-6 col-lg-2">
            <label class="sub mb-1">To date</label><input type="date" class="form-control" name="to" value="<?= e($to) ?>">
        </div>
        <div class="col-12 col-lg-auto d-flex gap-2">
            <button class="btn btn-evenza"><i class="bi bi-funnel me-1"></i>Apply</button>
            <?php if ($filtered): ?>
                <a class="btn btn-outline-secondary" href="admin/summary.php"><i class="bi bi-x-lg me-1"></i>Clear</a>
            <?php endif; ?>
        </div>
    </form>
    <div class="sub mb-2">
        Showing
        <b><?= $t['events'] ?></b>
        of
        <?= $allEvents ?>
        event<?= $allEvents === 1 ? '' : 's' ?><?= $q !== '' ? ' matching “' . e($q) . '”' : '' ?><?= $filtered ? ' with the current filters' : '' ?>.
    </div>
    <div class="table-responsive">
        <table class="tbl">
            <thead>
                <tr>
                    <?= $th('title', 'Event') ?><?= $th('date', 'Date', 'desc') ?>
                    <th>Status</th>
                    <?= $th('registrations', 'Registered / Capacity', 'desc') ?><?= $th('paid', 'Paid', 'desc') ?><?= $th('attended', 'Checked in', 'desc') ?>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$events): ?>
                    <tr>
                        <td colspan="7" class="text-center sub py-4">No events match your filters.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($events as $x):

                $isToday = ev_is_today($x);
                $isPast = ev_is_past($x);
                $label = $isToday ? 'Today' : ($isPast ? 'Completed' : 'Upcoming');
                $fill = (int) $x['capacity'] ? min(100, round(($x['registrations'] / $x['capacity']) * 100)) : 0;
                ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($x['title']) ?> </div>
                        <div class="sub"><?= e($x['category']) ?> · <?= e($x['venue']) ?></div>
                    </td>
                    <td class="text-nowrap">
                        <?= e(ev_dates($x)) ?><?= ev_days($x) > 1 ? '<div class="sub">' . ev_days($x) . ' days</div>' : '' ?>
                    </td>
                    <td>
                        <span class="pill <?= $isToday ? 'Ongoing' : ($isPast ? 'Completed' : 'Upcoming') ?>">
                            <?= $label ?>
                        </span>
                    </td>
                    <td>
                        <b><?= (int) $x['registrations'] ?></b>
                        /
                        <?= (int) $x['capacity'] ?>
                        <div class="meter mt-1" title="<?= $fill ?>% full">
                            <span style="width:<?= $fill ?>%"></span>
                        </div>
                    </td>
                    <td><?= (int) $x['paid'] ?></td>
                    <td><?= (int) $x['attended'] ?></td>
                    <td class="text-end text-nowrap">
                        <div class="row-actions">
                            <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin/summary.php?export=1&amp;event_id=<?= (int) $x['id'] ?>" title="Download participants (CSV)" aria-label="Download participants (CSV)">
                                <i class="bi bi-download"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-primary btn-icon" href="admin/reports.php?q=<?= urlencode($x['title']) ?>" title="Open event reports" aria-label="Open event reports">
                                <i class="bi bi-file-earmark-spreadsheet"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php
                endforeach; ?>
            </tbody>
            <?php if ($events): ?>
                <tfoot class="sum-total">
                    <tr>
                        <td>Total (<?= $t['events'] ?> event<?= $t['events'] === 1 ? '' : 's' ?>)</td>
                        <td></td>
                        <td></td>
                        <td><?= $t['regs'] ?> / <?= $t['cap'] ?></td>
                        <td><?= $t['paid'] ?></td>
                        <td><?= $t['att'] ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
