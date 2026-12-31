<?php
require __DIR__ . '/../includes/auth.php';
require_role(['Administrator']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('danger', 'Session expired. Try again.');
        redirect('admin/events.php');
    }
    $act = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    // SOFT DELETE: the row stays in the database (deleted_at is set). Nobody sees the event any more, nothing is lost.
    if ($act === 'delete') {
        $n = db_run('UPDATE events SET deleted_at=NOW() WHERE id=? AND status="Draft" AND deleted_at IS NULL', [$id]);
        flash(
            $n ? 'success' : 'warning',
            $n
                ? 'Draft event deleted.'
                : 'Only draft events can be deleted. Published events are locked and cannot be deleted.',
        );
        redirect('admin/events.php');
    }
    // PUBLISH: a published event is locked. Nobody (not even an administrator) can edit it afterwards.
    if ($act === 'publish') {
        // A draft whose start date/time has already passed can no longer be published.
        $d = db_row('SELECT event_date,start_time FROM events WHERE id=? AND status="Draft" AND deleted_at IS NULL', [
            $id,
        ]);
        if ($d && $d['event_date'] . ' ' . substr((string) $d['start_time'], 0, 5) < date('Y-m-d H:i')) {
            flash(
                'danger',
                'This draft cannot be published because its start date/time has already passed (now ' .
                    date('j M Y, g:i A') .
                    '). Edit the draft and choose a future date/time.',
            );
            redirect('admin/events.php');
        }
        $n = db_run('UPDATE events SET status="Published" WHERE id=? AND status="Draft" AND deleted_at IS NULL', [$id]);
        flash(
            $n ? 'success' : 'warning',
            $n
                ? 'Event published. It is now live and locked: it can no longer be edited.'
                : 'This event is already published or no longer exists.',
        );
        redirect('admin/events.php');
    }
    // Editing is only possible while the event is a draft.
    if ($act === 'save') {
        $cur = db_row('SELECT status,deleted_at FROM events WHERE id=?', [$id]);
        if (!$cur || $cur['deleted_at'] !== null) {
            flash('danger', 'Event not found.');
            redirect('admin/events.php');
        }
        if ($cur['status'] === 'Published') {
            flash('warning', 'This event is published and locked. Published events cannot be edited.');
            redirect('admin/events.php');
        }
    }
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $venue = trim($_POST['venue'] ?? '');
    $map = trim($_POST['map_url'] ?? '');
    $date = $_POST['event_date'] ?? '';
    $edate = $_POST['end_date'] ?? '';
    if ($edate === '') {
        $edate = $date;
    }
    $time = $_POST['start_time'] ?? '';
    $etime = $_POST['end_time'] ?? '';
    $cap = (int) ($_POST['capacity'] ?? 0);
    $stu = !empty($_POST['student_event']) ? 1 : 0;
    // Categories: tick one or many from the list, and/or type new ones (comma separated). New ones are added to the list for next time.
    $cats = [];
    foreach ((array) ($_POST['cats'] ?? []) as $c) {
        $c = clean_category((string) $c);
        if ($c !== '') {
            $cats[mb_strtolower($c)] = $c;
        }
    }
    foreach (explode(',', (string) ($_POST['new_categories'] ?? '')) as $c) {
        $c = clean_category($c);
        if ($c !== '') {
            $cats[mb_strtolower($c)] = $c;
        }
    }
    $cat = mb_substr(implode(', ', array_values($cats)), 0, 255);
    $back = 'admin/events.php' . ($id ? '?edit=' . $id : '');
    if (
        !$title ||
        !$desc ||
        !$cats ||
        !$venue ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
        !preg_match('/^\d{2}:\d{2}$/', $time) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $edate) ||
        !preg_match('/^\d{2}:\d{2}$/', $etime) ||
        $cap < 1
    ) {
        flash(
            'danger',
            'Complete all required fields (including the description and end time), tick at least one category and use a capacity of at least 1.',
        );
        redirect($back);
    }
    // Map link is optional, but if given it must be a web link (http/https).
    if ($map !== '' && (!preg_match('~^https?://~i', $map) || strlen($map) > 500)) {
        flash('danger', 'Map link must start with http:// or https:// (paste the Google Maps share link).');
        redirect($back);
    }
    if ($edate < $date) {
        flash('danger', 'The end date cannot be before the start date.');
        redirect($back);
    }
    if ((strtotime($edate) - strtotime($date)) / 86400 > 30) {
        flash('danger', 'An event can run for at most 31 days.');
        redirect($back);
    }
    if ($etime <= $time) {
        flash('danger', 'The daily end time must be after the daily start time.');
        redirect($back);
    }
    // Never accept an event that starts in the past: compare with the current date AND time (Asia/Colombo).
    if ($date < date('Y-m-d')) {
        flash('danger', 'The start date has already passed. Choose today or a future date.');
        redirect($back);
    }
    if ($date . ' ' . $time < date('Y-m-d H:i')) {
        flash(
            'danger',
            'The start time has already passed. Today is ' .
                date('j M Y') .
                ' and it is now ' .
                date('g:i A') .
                '. Choose a later start time.',
        );
        redirect($back);
    }
    $map = $map !== '' ? $map : null;
    $tickets = parse_tickets($_POST['tickets'] ?? '');
    foreach ($cats as $c) {
        db_run('INSERT IGNORE INTO event_categories(name) VALUES(?)', [$c]);
    }
    $publishNow = !empty($_POST['publish_now']);
    $status = $publishNow ? 'Published' : 'Draft';
    if ($act === 'save' && $id) {
        db_run(
            'UPDATE events SET title=?,description=?,category=?,venue=?,map_url=?,event_date=?,end_date=?,start_time=?,end_time=?,capacity=?,status=?,student_event=? WHERE id=? AND status="Draft" AND deleted_at IS NULL',
            [$title, $desc, $cat, $venue, $map, $date, $edate, $time . ':00', $etime . ':00', $cap, $status, $stu, $id],
        );
        flash(
            'success',
            $publishNow ? 'Event saved and published. It is now locked.' : 'Draft saved. Publish it when it is ready.',
        );
    } else {
        db_run(
            'INSERT INTO events(title,description,category,venue,map_url,event_date,end_date,start_time,end_time,capacity,status,student_event,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $title,
                $desc,
                $cat,
                $venue,
                $map,
                $date,
                $edate,
                $time . ':00',
                $etime . ':00',
                $cap,
                $status,
                $stu,
                $_SESSION['user']['id'],
            ],
        );
        $id = (int) db()->lastInsertId();
        flash(
            'success',
            $publishNow
                ? 'Event created and published. It is now locked.'
                : 'Draft created. Publish it when it is ready.',
        );
    }
    // Ticket types: replace the list (existing registrations keep the ticket name and amount they chose).
    db_run('DELETE FROM event_tickets WHERE event_id=?', [$id]);
    foreach ($tickets as $i => $t) {
        db_run('INSERT INTO event_tickets(event_id,name,price,sort_order) VALUES(?,?,?,?)', [$id, $t[0], $t[1], $i]);
    }
    redirect('admin/events.php');
}
$edit = isset($_GET['edit'])
    ? db_row('SELECT * FROM events WHERE id=? AND deleted_at IS NULL', [(int) $_GET['edit']])
    : null;
if ($edit && $edit['status'] === 'Published') {
    flash('warning', 'This event is published and locked. Published events cannot be edited.');
    redirect('admin/events.php');
}
$allCats = event_categories();
$editCats = $edit ? split_categories((string) $edit['category']) : [];
foreach ($editCats as $c) {
    if (!in_array($c, $allCats, true)) {
        $allCats[] = $c;
    }
} // keep a category that is no longer in the list ticked
// Sorting (whitelisted, so the column name can never come from the visitor)
$sorts = [
    'created' => 'e.id',
    'date' => 'e.event_date',
    'title' => 'e.title',
    'registrations' => 'registrations',
    'capacity' => 'e.capacity',
];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'created'; // newest created event first
$dir = ($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$events = db_all(
    'SELECT e.*,COUNT(r.id) registrations FROM events e LEFT JOIN registrations r ON r.event_id=e.id WHERE e.deleted_at IS NULL GROUP BY e.id ORDER BY ' .
        $sorts[$sort] .
        ' ' .
        $dir .
        ', e.id DESC',
);
$newSince = date('Y-m-d H:i:s', strtotime('-2 days'));
$th = function (string $key, string $label, string $first = 'asc') use ($sort, $dir) {
    $cur = $sort === $key;
    $next = $cur ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $icon = $cur ? ($dir === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up';
    return '<th><a class="th-sort' .
        ($cur ? ' active' : '') .
        '" href="admin/events.php?sort=' .
        $key .
        '&amp;dir=' .
        $next .
        '" title="Sort by ' .
        e($label) .
        '">' .
        e($label) .
        ' <i class="bi ' .
        $icon .
        '"></i></a></th>';
};
// One event in detail (click an event name or the eye icon)
$view = isset($_GET['view'])
    ? db_row('SELECT * FROM events WHERE id=? AND deleted_at IS NULL', [(int) $_GET['view']])
    : null;
if ($view) {
    $vTickets = ticket_types((int) $view['id']);
    $vRegs = db_all(
        'SELECT r.user_id,r.ticket_code,r.ticket_name,r.status,r.payment_status,u.full_name,u.email,a.status AS attendance,a.checked_in_at,u.profile_picture FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY r.registered_at DESC, r.id DESC',
        [(int) $view['id']],
    );
    $vPaid = 0;
    $vIn = 0;
    foreach ($vRegs as $x) {
        if ($x['payment_status'] === 'Paid') {
            $vPaid++;
        }
        if ($x['attendance']) {
            $vIn++;
        }
    }
    $vToday = ev_is_today($view);
    $vPast = ev_is_past($view);
}
$pageTitle = 'Manage Events';
$layout = 'app';
$topbarLabel = 'Admin area';
$topbarTitle = 'Manage events';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div class="ph-text">
        <h1>Manage Events</h1>
        <p>Create drafts, publish when ready (published events are locked), and track registrations.</p>
    </div>
    <?php if (!$view): ?>
        <div class="ph-actions">
            <button type="button" class="btn btn-evenza" id="toggleForm">
                <i class="bi bi-plus-lg"></i><span><?= $edit ? 'Editing draft' : 'New event' ?></span>
            </button>
        </div>
    <?php endif; ?>
</div>
<?php if ($view): ?>
    <a href="admin/events.php" class="auth-link d-inline-block mb-3">Back to all events</a>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 fw-bold mb-0"><?= e($view['title']) ?></h1>
        <?= category_pills((string) $view['category']) ?>
        <span class="pill <?= $vToday ? 'Ongoing' : ($vPast ? 'Completed' : 'Upcoming') ?>">
            <?= $vToday ? 'Today' : ($vPast ? 'Completed' : 'Upcoming') ?>
        </span>
        <span class="pill <?= $view['status'] === 'Published' ? 'Approved' : 'Pending' ?>">
            <?= e($view['status']) ?>
        </span>
        <div class="ms-auto d-flex gap-2">
            <?php if ($view['status'] === 'Draft'): ?>
                <a class="btn btn-evenza btn-icon" href="admin/events.php?edit=<?= (int) $view['id'] ?>" title="Edit draft" aria-label="Edit draft">
                    <i class="bi bi-pencil"></i>
                </a>
                <form method="post" class="m-0" onsubmit="return confirm('Publish this event? Once published it is locked and nobody can edit it.')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>"><button class="btn btn-success btn-icon" title="Publish event" aria-label="Publish event">
                        <i class="bi bi-send-check"></i>
                    </button>
                </form>
            <?php else: ?>
                <span class="btn btn-outline-secondary btn-icon disabled" title="Published events are locked" aria-label="Locked">
                    <i class="bi bi-lock-fill"></i>
                </span>
            <?php endif; ?>
            <a class="btn btn-outline-secondary btn-icon" href="admin/checkin.php?event=<?= (int) $view['id'] ?>" title="Open check-in for this event" aria-label="Open check-in for this event">
                <i class="bi bi-upc-scan"></i>
            </a>
            <?php if ($view['status'] === 'Draft'): ?>
                <form method="post" class="m-0" onsubmit="return confirm('Delete this event? It will be hidden from everyone (the data is kept in the database).')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $view['id'] ?>"><button class="btn btn-outline-danger btn-icon" title="Delete event" aria-label="Delete event">
                        <i class="bi bi-trash"></i>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="cardx h-auto">
                <h2 class="card-title">Event details</h2>
                <div class="ev-facts">
                    <div>
                        <span class="k"><?= ev_days($view) > 1 ? 'Dates' : 'Date' ?></span><span class="c">:</span><span class="v">
                            <?= e(ev_dates($view, true)) ?><?= ev_days($view) > 1 ? ' (' . ev_days($view) . ' days)' : '' ?>
                        </span>
                    </div>
                    <div>
                        <span class="k">Time</span><span class="c">:</span><span class="v"><?= e(ev_time($view)) ?></span>
                    </div>
                    <div>
                        <span class="k">Venue</span><span class="c">:</span><span class="v"><?= e($view['venue']) ?></span>
                    </div>
                    <div>
                        <span class="k">Categories</span><span class="c">:</span><span class="v"><?= e($view['category']) ?></span>
                    </div>
                    <div>
                        <span class="k">Price</span><span class="c">:</span><span class="v"><?= e(price_label($vTickets)) ?></span>
                    </div>
                    <div>
                        <span class="k">School students</span><span class="c">:</span><span class="v">
                            <?= !empty($view['student_event']) ? 'Yes: free seats with a recommendation letter' : 'No' ?>
                        </span>
                    </div>
                </div>
                <h3 class="h6 fw-bold mt-4 mb-2">About this event</h3>
                <div class="ev-desc"><?= format_description((string) $view['description']) ?></div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="row g-3">
                <div class="col-6">
                    <div class="cardx h-auto">
                        <div class="sub">Registered</div>
                        <div class="sum-num"><?= count($vRegs) ?></div>
                        <div class="sub">of <?= (int) $view['capacity'] ?> seats</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="cardx h-auto">
                        <div class="sub">Seats left</div>
                        <div class="sum-num"><?= max(0, (int) $view['capacity'] - count($vRegs)) ?></div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="cardx h-auto">
                        <div class="sub">Paid</div>
                        <div class="sum-num"><?= $vPaid ?></div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="cardx h-auto">
                        <div class="sub">Checked in</div>
                        <div class="sum-num"><?= $vIn ?></div>
                    </div>
                </div>
            </div>
            <div class="cardx h-auto mt-3">
                <h2 class="card-title">Price types</h2>
                <?php if (!$vTickets): ?>
                    <div class="sub">No price types: this is a free event.</div>
                <?php endif; ?>
                <?php foreach ($vTickets as $tk): ?>
                    <div class="row-item">
                        <div class="flex-grow-1 fw-semibold"><?= e($tk['name']) ?></div>
                        <span class="fw-semibold"><?= e(fmt_lkr($tk['price'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="cardx h-auto mt-3 text-center">
                <h2 class="card-title">Event QR code</h2>
                <div id="qr" class="d-flex justify-content-center mb-2" data-url="<?= e(event_url((int) $view['id'])) ?>" data-size="200" data-file="event-<?= (int) $view['id'] ?>-qr.png">
                </div>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-evenza btn-icon" id="qrDownload" title="Download QR image" aria-label="Download QR image">
                        <i class="bi bi-download"></i>
                    </button>
                    <a class="btn btn-outline-secondary btn-icon" href="admin/event_qr.php?id=<?= (int) $view['id'] ?>" title="Open big QR to print" aria-label="Open big QR to print">
                        <i class="bi bi-printer"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    <div class="cardx h-auto">
        <h2 class="card-title">Registered participants <span class="sub">(<?= count($vRegs) ?>)</span></h2>
        <?php if (!$vRegs): ?>
            <div class="sub py-3">Nobody has registered for this event yet.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Participant</th>
                            <th>Type</th>
                            <th>Code</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Attendance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vRegs as $x): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?= avatar_for($x['full_name'], $x['profile_picture'], 'avatar') ?>
                                        <div>
                                            <a class="link-ev" href="admin/participants.php?view=<?= (int) $x['user_id'] ?>">
                                                <?= e($x['full_name']) ?>
                                            </a>
                                            <div class="sub"><?= e($x['email']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e($x['ticket_name'] ?: '—') ?></td>
                                <td><code><?= e($x['ticket_code']) ?></code></td>
                                <td><span class="pill <?= e($x['status']) ?>"><?= e($x['status']) ?></span></td>
                                <td>
                                    <span class="pill <?= $x['payment_status'] === 'Paid' ? 'Approved' : ($x['payment_status'] === 'Refunded' ? 'Completed' : 'Pending') ?>">
                                        <?= e($x['payment_status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $x['attendance'] ? '<span class="pill ' . e($x['attendance']) . '">' . e($x['attendance']) . '</span><div class="sub">' . e(date('j M, g:i A', strtotime($x['checked_in_at']))) . '</div>' : '<span class="sub">Not checked in</span>' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div id="evFormWrap" <?= $edit ? '' : 'hidden' ?>>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="<?= $edit ? 'save' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="fsec">
                <div class="fsec-h">
                    <span class="n">1</span>
                    <h3>
                        <?= $edit ? 'Edit draft event' : 'Add event' ?><small>What is the event and where is it?</small>
                    </h3>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Event title *</label><input class="form-control" name="title" required maxlength="150" placeholder="e.g. Career Guidance Days" value="<?= e($edit['title'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Venue *</label><input class="form-control" name="venue" required maxlength="150" placeholder="e.g. BMICH, Colombo 07 or Online event" value="<?= e($edit['venue'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">
                            Map link
                            <span class="sub">
                                (optional: paste the Google Maps share link. If empty, a map is found from the venue name)
                            </span>
                        </label>
                        <input class="form-control" type="url" name="map_url" maxlength="500" placeholder="https://maps.app.goo.gl/..." value="<?= e($edit['map_url'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">
                            Description *
                            <span class="sub">(long text is fine: line breaks are kept)</span>
                        </label>
                        <textarea class="form-control" name="description" rows="8" required placeholder="About the event, agenda, speakers, what to bring, dress code..."><?= e($edit['description'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="fsec">
                <div class="fsec-h">
                    <span class="n">2</span>
                    <h3>Categories<small>Tick one or more. Not in the list? Add a new one.</small></h3>
                </div>
                <div class="cat-box" id="catBox">
                    <?php foreach ($allCats as $c): ?>
                        <label class="cat-opt">
                            <input type="checkbox" name="cats[]" value="<?= e($c) ?>" <?= in_array($c, $editCats, true) ? 'checked' : '' ?>><span><?= e($c) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex gap-2 mt-3" style="max-width:480px">
                    <input class="form-control" id="newCat" name="new_categories" maxlength="80" placeholder="New category (comma separated for several)"><button type="button" class="btn btn-outline-secondary" id="addCat">
                        <i class="bi bi-plus-lg"></i>Add
                    </button>
                </div>
            </div>
            <div class="fsec">
                <div class="fsec-h">
                    <span class="n">3</span>
                    <h3>
                        Schedule &amp; capacity<small>
                            Multi-day events repeat the same daily hours (for example 9:00 AM to 5:00 PM each day).
                        </small>
                    </h3>
                </div>
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <label class="form-label">Start date *</label><input class="form-control" type="date" name="event_date" id="evStart" required min="<?= date('Y-m-d') ?>" value="<?= e($edit['event_date'] ?? '') ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">End date * <span class="sub">(last day)</span></label><input class="form-control" type="date" name="end_date" id="evEnd" required value="<?= e($edit['end_date'] ?? '' ?: $edit['event_date'] ?? '') ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Daily start time *</label><input class="form-control" type="time" name="start_time" id="evStartTime" required value="<?= e(isset($edit['start_time']) ? substr($edit['start_time'], 0, 5) : '') ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Daily end time *</label><input class="form-control" type="time" name="end_time" required value="<?= e(!empty($edit['end_time']) ? substr($edit['end_time'], 0, 5) : '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Participant limit *</label><input class="form-control" type="number" min="1" name="capacity" required value="<?= e($edit['capacity'] ?? '100') ?>">
                    </div>
                    <div class="col-md-8 d-flex align-items-end">
                        <div class="sub" id="durNote"></div>
                    </div>
                </div>
            </div>
            <div class="fsec">
                <div class="fsec-h">
                    <span class="n">4</span>
                    <h3>
                        Prices &amp; audience<small>Leave prices empty for a free event (no payment screen).</small>
                    </h3>
                </div>
                <label class="form-label">
                    Price types &amp; prices
                    <span class="sub">(one per line: <b>Name | price in LKR</b>)</span>
                </label>
                <textarea class="form-control" name="tickets" rows="3" placeholder="Early Bird | 17500&#10;Table of 10 | 170000"><?= e(isset($edit['id']) ? tickets_to_text(ticket_types((int) $edit['id'])) : '') ?></textarea>
                <div class="mt-3">
                    <label class="cat-opt">
                        <input type="checkbox" name="student_event" value="1" <?= !empty($edit['student_event']) ? 'checked' : '' ?>><span><i class="bi bi-mortarboard"></i>This event is for school students</span>
                    </label>
                    <div class="type-hint mt-2">
                        Tick only if school students can join
                        <b>free</b>
                        with a recommendation letter. If unticked, the "School student" option is hidden. Free events never need it.
                    </div>
                </div>
            </div>
            <div class="actionbar">
                <div class="hint">
                    <i class="bi bi-info-circle me-1"></i>Save as a
                    <b>draft</b>
                    while you work.
                    <b>Publish</b>
                    makes it live and
                    <b>locked</b>: nobody can edit it again.
                </div>
                <?php if ($edit): ?>
                    <a class="btn btn-outline-secondary" href="admin/events.php">Cancel</a>
                <?php endif; ?>
                <button class="btn btn-outline-primary" name="publish_now" value="0">
                    <i class="bi bi-save"></i>Save as draft
                </button>
                <button class="btn btn-evenza" name="publish_now" value="1" onclick="return confirm('Publish this event? Once published it is locked and nobody can edit it.')">
                    <i class="bi bi-send-check"></i>Publish event
                </button>
            </div>
        </form>
    </div>
    <div class="mb-4"></div>
    <div class="cardx">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h2 class="card-title mb-0 me-auto">Events</h2>
            <form method="get" class="d-flex align-items-center gap-2 m-0">
                <label class="sub mb-0" for="sortBy"><i class="bi bi-sort-down me-1"></i>Sort by</label>
                <select class="form-select form-select-sm" id="sortBy" name="sort" style="width:auto" onchange="this.form.submit()">
                    <?php foreach (
                        [
                            'created' => 'Recently created',
                            'date' => 'Event date',
                            'title' => 'Event name',
                            'registrations' => 'Participants',
                            'capacity' => 'Capacity',
                        ]
                        as $k => $l
                    ): ?>
                        <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
                <select class="form-select form-select-sm" name="dir" style="width:auto" aria-label="Sort direction" onchange="this.form.submit()">
                    <option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>
                        <?= $sort === 'title' ? 'A → Z' : ($sort === 'created' ? 'Oldest first' : 'Low / oldest first') ?>
                    </option>
                    <option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>
                        <?= $sort === 'title' ? 'Z → A' : ($sort === 'created' ? 'Newest first' : 'High / newest first') ?>
                    </option>
                </select><noscript><button class="btn btn-sm btn-evenza">Sort</button></noscript>
            </form>
        </div>
        <div class="table-responsive">
            <table class="tbl">
                <thead>
                    <tr>
                        <?= $th('title', 'Event') ?><?= $th('date', 'Date', 'desc') ?>
                        <?= $th('registrations', 'Participants', 'desc') ?><?= $th('capacity', 'Capacity', 'desc') ?>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$events): ?>
                        <tr>
                            <td colspan="5" class="text-center sub py-4">No events yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td>
                                <a class="link-ev" href="admin/events.php?view=<?= (int) $ev['id'] ?>" title="View event details">
                                    <?= e($ev['title']) ?>
                                </a>
                                <span class="pill <?= $ev['status'] === 'Published' ? 'Approved' : 'Pending' ?>">
                                    <?= e($ev['status']) ?>
                                </span>
                                <?php if (($ev['created_at'] ?? '') >= $newSince): ?>
                                    <span class="pill Ongoing">New</span>
                                <?php endif; ?>
                                <div class="sub"><?= e($ev['category']) ?> · <?= e($ev['venue']) ?></div>
                            </td>
                            <td class="text-nowrap">
                                <?= e(ev_dates($ev)) ?><?= ev_days($ev) > 1 ? '<div class="sub">' . ev_days($ev) . ' days</div>' : '' ?>
                            </td>
                            <td>
                                <b><?= (int) $ev['registrations'] ?></b>
                                <span class="sub">/ <?= (int) $ev['capacity'] ?></span>
                                <div class="meter mt-1">
                                    <span style="width:<?= (int) $ev['capacity'] ? min(100, round(($ev['registrations'] / $ev['capacity']) * 100)) : 0 ?>%">
                                    </span>
                                </div>
                            </td>
                            <td><?= (int) $ev['capacity'] ?></td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin/events.php?view=<?= (int) $ev['id'] ?>" title="View event" aria-label="View event">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin/event_qr.php?id=<?= (int) $ev['id'] ?>" title="Event QR code" aria-label="Event QR code">
                                        <i class="bi bi-qr-code"></i>
                                    </a>
                                    <?php if ($ev['status'] === 'Draft'): ?>
                                        <a class="btn btn-sm btn-outline-primary btn-icon" href="admin/events.php?edit=<?= (int) $ev['id'] ?>" title="Edit draft" aria-label="Edit draft">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form method="post" class="m-0" onsubmit="return confirm('Publish this event? Once published it is locked and nobody can edit it.')">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>"><button class="btn btn-sm btn-success btn-icon" title="Publish event" aria-label="Publish event">
                                                <i class="bi bi-send-check"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary btn-icon disabled" title="Published: locked, cannot be edited" aria-label="Locked">
                                            <i class="bi bi-lock-fill"></i>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($ev['status'] === 'Draft'): ?>
                                        <form method="post" class="m-0" onsubmit="return confirm('Delete this event? It will be hidden from everyone (the data is kept in the database).')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger btn-icon" title="Delete event" aria-label="Delete event">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php
$pageScripts = $view
    ? ['https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', 'assets/js/event-qr.js']
    : ['assets/js/event-form.js', 'assets/js/clear-fields.js'];
require __DIR__ . '/../includes/footer.php';
