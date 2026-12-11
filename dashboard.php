<?php
// ADMIN dashboard. All numbers on this page come from the database.
require __DIR__ . '/includes/auth.php';
require_role(['Administrator']);
$user = $_SESSION['user'];

$categories = ['Career', 'Technology', 'Workshop', 'Networking', 'Other'];

/* ======================= ACTIONS (forms on this page post here) ======================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_ok()) { flash('danger', 'Session expired. Please try again.'); redirect('dashboard.php'); }
  $action = $_POST['action'] ?? '';
  try {
    switch ($action) {

      case 'create_event':
        $title = trim($_POST['title'] ?? '');
        $venue = trim($_POST['venue'] ?? '');
        $desc  = trim($_POST['description'] ?? '');
        $cat   = $_POST['category'] ?? '';
        $date  = $_POST['event_date'] ?? '';
        $time  = $_POST['start_time'] ?? '';
        $cap   = (int) ($_POST['capacity'] ?? 0);
        $d = DateTime::createFromFormat('Y-m-d', $date);
        $t = DateTime::createFromFormat('H:i', $time);
        if ($title === '' || $venue === '' || !in_array($cat, $categories, true) || !$d || $d->format('Y-m-d') !== $date
            || !$t || $cap < 1 || $cap > 100000) {
          flash('danger', 'Please fill in every event field correctly.');
        } else {
          db_run('INSERT INTO events (title, description, category, venue, event_date, start_time, capacity, created_by)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                 [mb_substr($title, 0, 150), mb_substr($desc, 0, 500), $cat, mb_substr($venue, 0, 150), $date, $t->format('H:i:s'), $cap, $user['id']]);
          flash('success', 'Event “' . $title . '” created.');
        }
        break;

      case 'approve':
        $n = db_run('UPDATE registrations SET status = "Approved" WHERE id = ? AND status = "Pending"', [(int) ($_POST['id'] ?? 0)]);
        flash($n ? 'success' : 'warning', $n ? 'Registration approved.' : 'Nothing to approve.');
        break;

      case 'checkin':
        $res = checkin_ticket((string)($_POST['code'] ?? ''));
        flash($res['level'], $res['msg']);
        break;

      case 'issue_certs':
        // Issue certificates to attendees after the event and email each participant a portal link.
        $eligible = db_all('SELECT r.id,r.ticket_code,u.full_name,u.email,e.title FROM registrations r JOIN users u ON u.id=r.user_id JOIN events e ON e.id=r.event_id JOIN attendance a ON a.registration_id=r.id WHERE r.certificate_issued_at IS NULL AND e.event_date < CURDATE()');
        $n = db_run('UPDATE registrations r JOIN attendance a ON a.registration_id = r.id JOIN events e ON e.id = r.event_id SET r.certificate_issued_at = NOW() WHERE r.certificate_issued_at IS NULL AND e.event_date < CURDATE()');
        $sent = 0;
        foreach ($eligible as $cert) {
          $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
          $base = rtrim(dirname($_SERVER['PHP_SELF'] ?? '/evenza/dashboard.php'), '/\\');
          $link = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . '/certificate.php?code=' . rawurlencode($cert['ticket_code']);
          $body = "Hi {$cert['full_name']},\n\nYour certificate for {$cert['title']} is available in the Evenza portal: {$link}\n\nEvenza";
          if (@mail($cert['email'], 'Your Evenza certificate: ' . $cert['title'], $body, "From: no-reply@evenza.local\r\n")) $sent++;
        }
        flash($n ? 'success' : 'info', $n ? "$n certificate(s) issued. Email handoff: $sent." : 'No pending certificates.');
        break;
    }
  } catch (PDOException $ex) {
    error_log($ex->getMessage());
    flash('danger', 'Database error. Please try again.');
  }
  redirect('dashboard.php');
}

/* ======================= DATA FOR THE PAGE ======================= */
$today = date('Y-m-d');

// Stat cards
$totalEvents  = (int) db_val('SELECT COUNT(*) FROM events');
$upcomingCnt  = (int) db_val('SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()');
$next30       = (int) db_val('SELECT COUNT(*) FROM events WHERE event_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY');
$totalRegs    = (int) db_val('SELECT COUNT(*) FROM registrations');
$totalAttend  = (int) db_val('SELECT COUNT(*) FROM attendance');
$certIssued   = (int) db_val('SELECT COUNT(*) FROM registrations WHERE certificate_issued_at IS NOT NULL');
$certPending  = (int) db_val('SELECT COUNT(*) FROM registrations r JOIN attendance a ON a.registration_id = r.id
                               JOIN events e ON e.id = r.event_id
                              WHERE r.certificate_issued_at IS NULL AND e.event_date < CURDATE()');
$pendingRegs  = (int) db_val('SELECT COUNT(*) FROM registrations WHERE status = "Pending"');

// Attendance rate = checked in / approved registrations for events that have started
$due = (int) db_val('SELECT COUNT(*) FROM registrations r JOIN events e ON e.id = r.event_id
                      WHERE r.status = "Approved" AND e.event_date <= CURDATE()');
$present = (int) db_val('SELECT COUNT(*) FROM attendance WHERE status = "Present"');
$late    = (int) db_val('SELECT COUNT(*) FROM attendance WHERE status = "Late"');
$absent  = max(0, $due - $present - $late);
$rate    = $due ? round(($present + $late) / $due * 100) : 0;
$pPresent = $due ? $present / $due * 100 : 0;
$pLate    = $due ? $late / $due * 100 : 0;
$donut = "conic-gradient(#7c3aed 0 {$pPresent}%, #f59e0b {$pPresent}% " . ($pPresent + $pLate) . "%, #e5e7eb " . ($pPresent + $pLate) . "% 100%)";

$stats = [
  ['Total Events',        $totalEvents,                'bi-calendar-event', "$upcomingCnt upcoming"],
  ['Upcoming Events',     $upcomingCnt,                'bi-clock',          "$next30 in the next 30 days"],
  ['Total Registrations', number_format($totalRegs),   'bi-people',         "$pendingRegs awaiting approval"],
  ['Total Attendance',    number_format($totalAttend), 'bi-check2',         "$rate% attendance rate"],
  ['Certificates Issued', number_format($certIssued),  'bi-award',          "$certPending pending"],
];

// Registration trend: registrations per month for the last 6 months
$byMonth = array_column(db_all(
  'SELECT DATE_FORMAT(registered_at, "%Y-%m") AS ym, COUNT(*) AS c
     FROM registrations
    WHERE registered_at >= DATE_FORMAT(CURDATE() - INTERVAL 5 MONTH, "%Y-%m-01")
    GROUP BY ym'), 'c', 'ym');
$months = []; $vals = [];
for ($i = 5; $i >= 0; $i--) {
  $ts = strtotime("first day of -$i months");
  $months[] = date('M', $ts);
  $vals[]   = (int) ($byMonth[date('Y-m', $ts)] ?? 0);
}
$ymax = max(4, (int) (ceil(max($vals) / 4) * 4));   // chart scale adapts to the data
$pts = [];
foreach ($vals as $i => $v) $pts[] = [30 + $i * 108, 190 - $v / $ymax * 175];
$line = 'M' . $pts[0][0] . ',' . $pts[0][1];
for ($i = 1; $i < count($pts); $i++) {
  $mx = ($pts[$i-1][0] + $pts[$i][0]) / 2;
  $line .= " C$mx," . $pts[$i-1][1] . " $mx," . $pts[$i][1] . ' ' . $pts[$i][0] . ',' . $pts[$i][1];
}
$area = $line . ' L' . end($pts)[0] . ',190 L30,190 Z';

// Events with registration counts; split into upcoming / completed
$allEvents = db_all('SELECT e.*, COUNT(r.id) AS registered
                       FROM events e LEFT JOIN registrations r ON r.event_id = e.id
                      GROUP BY e.id ORDER BY e.event_date, e.start_time');
$upcoming = []; $completed = [];
foreach ($allEvents as $ev) {
  $ts = strtotime($ev['event_date']);
  $ev['mon'] = strtoupper(date('M', $ts)); $ev['day'] = date('d', $ts);
  if ($ev['event_date'] < $today) { $ev['state'] = 'Completed'; $completed[] = $ev; }
  else { $ev['state'] = $ev['event_date'] === $today ? 'Ongoing' : 'Upcoming'; $upcoming[] = $ev; }
}
$completed = array_reverse($completed); // most recent first

// Recent registrations (with person + event)
$people = db_all('SELECT r.id, r.status, r.registered_at, u.full_name, e.title
                    FROM registrations r JOIN users u ON u.id = r.user_id JOIN events e ON e.id = r.event_id
                   ORDER BY r.registered_at DESC, r.id DESC LIMIT 6');

// Today's check-ins
$checkins = db_all('SELECT a.checked_in_at, a.status, u.full_name, e.title
                      FROM attendance a
                      JOIN registrations r ON r.id = a.registration_id
                      JOIN users u ON u.id = r.user_id
                      JOIN events e ON e.id = r.event_id
                     WHERE DATE(a.checked_in_at) = CURDATE()
                     ORDER BY a.checked_in_at DESC LIMIT 5');

$capacity = array_slice($upcoming, 0, 4); // capacity bars for the next 4 events

$menu = [
  ['Dashboard',        'bi-grid',       'dashboard.php',  true],
  ['Events',           'bi-calendar3',  'admin_events.php'],
  ['Participants',      'bi-people',     'admin_participants.php'],['Student letters','bi-mortarboard','admin_waivers.php'],
  ['Check-in',         'bi-upc-scan',   'checkin.php'],
  ['Events Summary',    'bi-calendar-event', 'summary.php'],
  ['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php'],
  ['My Profile',       'bi-person', 'profile.php'],
];
render_head('Admin Dashboard');
?>
<body>
<?php render_sidebar($menu, $user); ?>

<div class="app-main">
  <header class="topbar">
    <div class="search"><i class="bi bi-search"></i><input type="search" id="pageSearch" placeholder="Filter events and people..." aria-label="Search"></div>
    <div class="d-flex align-items-center gap-2">
      <?= avatar_html($user) ?>
      <div class="d-none d-md-block small lh-sm"><b><?= e($user['name']) ?></b><br><span class="sub"><?= e($user['role']) ?></span></div>
    </div>
  </header>

  <main class="content">
    <?= flash_render() ?>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
      <div>
        <div class="date"><?= date('l, F j') ?></div>
        <h1 class="h3 fw-bold mb-1"><?= greeting() ?>, <?= e(explode(' ', $user['name'])[0]) ?></h1>
        <div class="sub">Here’s what’s happening with your events today.</div>
      </div>
      <button class="btn btn-evenza" data-bs-toggle="modal" data-bs-target="#eventModal"><i class="bi bi-plus-lg me-2"></i>Create Event</button>
    </div>

    <!-- Stats -->
    <div class="row g-3 mb-3">
      <?php foreach ($stats as $i => $s): ?>
        <div class="col-6 col-md-4 col-xl">
          <div class="cardx">
            <div class="d-flex justify-content-between">
              <span class="text-secondary fw-medium"><?= e($s[0]) ?></span>
              <div class="stat-icon <?= $i == 3 ? 'good' : ($i == 4 ? 'warn' : '') ?>"><i class="bi <?= e($s[2]) ?>"></i></div>
            </div>
            <div class="stat-val my-1"><?= e($s[1]) ?></div>
            <span class="sub"><?= e($s[3]) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Charts -->
    <div class="row g-3 mb-3">
      <div class="col-lg-8">
        <div class="cardx">
          <div class="mb-2"><h2 class="card-title">Registration trend</h2><div class="sub">Registrations over the last 6 months</div></div>
          <svg viewBox="0 0 640 220" class="w-100" role="img" aria-label="Registration trend chart">
            <defs><linearGradient id="fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7c3aed" stop-opacity=".25"/><stop offset="1" stop-color="#f43f5e" stop-opacity="0"/></linearGradient></defs>
            <?php for ($k = 0; $k <= 4; $k++): $g = $ymax / 4 * $k; $y = 190 - $g / $ymax * 175; ?>
              <line x1="30" x2="632" y1="<?= $y ?>" y2="<?= $y ?>" stroke="#e5e7eb" stroke-dasharray="4 4"/>
              <text x="0" y="<?= $y + 3 ?>" font-size="9" fill="#9ca3af"><?= (int) $g ?></text>
            <?php endfor; ?>
            <path d="<?= $area ?>" fill="url(#fill)"/>
            <path d="<?= $line ?>" fill="none" stroke="#7c3aed" stroke-width="3" stroke-linecap="round"/>
            <?php foreach ($pts as $i => $p): ?>
              <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="4.5" fill="#fff" stroke="#7c3aed" stroke-width="2.5"><title><?= $vals[$i] ?> registrations</title></circle>
              <text x="<?= $p[0] ?>" y="208" font-size="9" fill="#9ca3af" text-anchor="middle"><?= e($months[$i]) ?></text>
            <?php endforeach; ?>
          </svg>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="cardx">
          <div class="mb-3"><h2 class="card-title">Attendance rate</h2><div class="sub">Events that have started</div></div>
          <div class="donut" style="background:<?= $donut ?>"><div><b><?= $rate ?>%</b><span class="sub" style="font-size:.7rem">Overall rate</span></div></div>
          <div class="legend">
            <div><i style="background:#7c3aed"></i>Present<b><?= $present ?></b></div>
            <div><i style="background:#f59e0b"></i>Late<b><?= $late ?></b></div>
            <div><i style="background:#d1d5db"></i>Absent<b><?= $absent ?></b></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Check-in / capacity / quick actions -->
    <div class="row g-3 mb-3">
      <div class="col-lg-5" id="checkin">
        <div class="cardx">
          <div class="mb-2"><h2 class="card-title">QR check-in</h2><div class="sub">Scan or type the ticket code at the door · <a href="checkin.php" class="auth-link">Open full check-in page</a></div></div>
          <form method="post" class="d-flex gap-2 mb-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="checkin">
            <input class="form-control code text-uppercase" name="code" placeholder="e.g. K4B5C6D714" maxlength="12" required autocomplete="off">
            <button class="btn btn-evenza" type="submit">Check in</button>
          </form>
          <div class="sub mb-1 mt-3 fw-semibold">Today’s check-ins</div>
          <?php if (!$checkins): ?><div class="sub py-3 text-center">No check-ins yet today.</div><?php endif; ?>
          <?php foreach ($checkins as $c): ?>
            <div class="row-item searchable">
              <div class="mini-avatar"><?= e(initials($c['full_name'])) ?></div>
              <div class="flex-grow-1"><div class="fw-semibold"><?= e($c['full_name']) ?></div><div class="sub"><?= e($c['title']) ?></div></div>
              <span class="sub"><?= date('g:i A', strtotime($c['checked_in_at'])) ?></span>
              <span class="pill <?= e($c['status']) ?>"><?= e($c['status']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="cardx">
          <div class="mb-2"><h2 class="card-title">Event capacity</h2><div class="sub">Registered vs. available seats</div></div>
          <?php if (!$capacity): ?><div class="sub py-3 text-center">No upcoming events.</div><?php endif; ?>
          <?php foreach ($capacity as $c): $pct = $c['capacity'] ? min(100, round($c['registered'] / $c['capacity'] * 100)) : 0; ?>
            <div class="mt-3">
              <div class="d-flex justify-content-between"><span class="fw-semibold"><?= e($c['title']) ?></span><span class="sub"><?= (int) $c['registered'] ?> / <?= (int) $c['capacity'] ?></span></div>
              <div class="prog mt-1"><span style="width:<?= $pct ?>%"></span></div>
              <div class="sub mt-1"><?= $pct ?>% full</div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-lg-3">
        <div class="cardx">
          <div class="mb-3"><h2 class="card-title">Quick actions</h2><div class="sub">Common tasks</div></div>
          <div class="row g-2">
            <div class="col-6"><button type="button" class="qa" data-bs-toggle="modal" data-bs-target="#eventModal"><i class="bi bi-plus-circle"></i>Create event</button></div>
            <div class="col-6"><a href="checkin.php" class="qa"><i class="bi bi-upc-scan"></i>QR check-in</a></div>
            <div class="col-6">
              <form method="post" class="m-0" onsubmit="return confirm('Issue certificates to everyone who attended a finished event?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="issue_certs">
                <button type="submit" class="qa"><i class="bi bi-award"></i>Issue certificates</button>
              </form>
            </div>
            <div class="col-6"><a href="events.php" class="qa"><i class="bi bi-globe2"></i>Public page</a></div>
          </div>
        </div>
      </div>
    </div>

    <!-- Lists -->
    <div class="row g-3">
      <div class="col-lg-7" id="events">
        <div class="cardx">
          <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div><h2 class="card-title">Events</h2><div class="sub">Your scheduled and finished events</div></div>
            <ul class="nav ev-tabs" role="tablist">
              <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-upcoming" type="button" role="tab">Upcoming (<?= count($upcoming) ?>)</button></li>
              <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-completed" type="button" role="tab">Completed (<?= count($completed) ?>)</button></li>
            </ul>
          </div>
          <div class="tab-content">
            <?php foreach ([['tab-upcoming', $upcoming, 'No upcoming events.', true], ['tab-completed', $completed, 'No completed events yet.', false]] as [$id, $list, $empty, $first]): ?>
              <div class="tab-pane fade <?= $first ? 'show active' : '' ?>" id="<?= $id ?>" role="tabpanel">
                <?php if (!$list): ?><div class="sub py-4 text-center"><?= $empty ?></div><?php endif; ?>
                <?php foreach ($list as $ev): ?>
                  <div class="row-item searchable">
                    <div class="datebox <?= $ev['state'] === 'Ongoing' ? 'live' : ($ev['state'] === 'Completed' ? 'done' : '') ?>"><small><?= $ev['mon'] ?></small><span><?= $ev['day'] ?></span></div>
                    <div class="flex-grow-1">
                      <div class="fw-semibold"><?= e($ev['title']) ?></div>
                      <div class="sub"><i class="bi bi-clock"></i> <?= e(fmt_time($ev['start_time'])) ?> &nbsp;<i class="bi bi-geo-alt"></i> <?= e($ev['venue']) ?></div>
                    </div>
                    <div class="text-end lh-sm"><b><?= (int) $ev['registered'] ?></b><div class="sub">of <?= (int) $ev['capacity'] ?></div></div>
                    <span class="pill <?= e($ev['state']) ?>"><?= e($ev['state']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="col-lg-5" id="registrations">
        <div class="cardx">
          <div class="mb-2"><h2 class="card-title">Recent registrations</h2><div class="sub">Approve pending requests here</div></div>
          <?php if (!$people): ?><div class="sub py-4 text-center">No registrations yet.</div><?php endif; ?>
          <?php foreach ($people as $p): ?>
            <div class="row-item searchable">
              <div class="mini-avatar"><?= e(initials($p['full_name'])) ?></div>
              <div class="flex-grow-1">
                <div class="fw-semibold"><?= e($p['full_name']) ?></div>
                <div class="sub"><?= e($p['title']) ?></div>
              </div>
              <span class="sub small"><?= date('M j', strtotime($p['registered_at'])) ?></span>
              <?php if ($p['status'] === 'Pending'): ?>
                <form method="post" class="m-0">
                  <?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <button type="submit" class="btn-mini" title="Approve registration" aria-label="Approve registration"><i class="bi bi-check-lg"></i></button>
                </form>
              <?php else: ?><span class="pill Approved">Approved</span><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </main>
  <?php render_footer(); ?>
</div>

<!-- Create event modal -->
<div class="modal fade" id="eventModal" tabindex="-1" aria-labelledby="eventModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content" style="border-radius:16px">
      <?= csrf_field() ?><input type="hidden" name="action" value="create_event">
      <div class="modal-header"><h2 class="modal-title h5 fw-bold" id="eventModalLabel">Create event</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label" for="ev_title">Title</label><input class="form-control" id="ev_title" name="title" maxlength="150" required></div>
        <div class="col-12"><label class="form-label" for="ev_desc">Description</label><textarea class="form-control" id="ev_desc" name="description" rows="2" maxlength="500"></textarea></div>
        <div class="col-6"><label class="form-label" for="ev_date">Date</label><input class="form-control" type="date" id="ev_date" name="event_date" min="<?= $today ?>" required></div>
        <div class="col-6"><label class="form-label" for="ev_time">Start time</label><input class="form-control" type="time" id="ev_time" name="start_time" required></div>
        <div class="col-12"><label class="form-label" for="ev_venue">Venue</label><input class="form-control" id="ev_venue" name="venue" maxlength="150" placeholder="e.g. BMICH, Colombo 07 or Online event" required></div>
        <div class="col-6"><label class="form-label" for="ev_cat">Category</label>
          <select class="form-select" id="ev_cat" name="category"><?php foreach ($categories as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label" for="ev_cap">Capacity</label><input class="form-control" type="number" id="ev_cap" name="capacity" min="1" max="100000" value="100" required></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-evenza">Create event</button></div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/dashboard.js"></script>
<script src="assets/js/auth.js"></script>
</body>
</html>
