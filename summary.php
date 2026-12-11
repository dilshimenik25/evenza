<?php
require __DIR__ . '/includes/auth.php'; require_role(['Administrator']);
if(isset($_GET['export'])){
 $eventId=(int)($_GET['event_id']??0);
 $ev=db_row('SELECT title FROM events WHERE id=?',[$eventId]); if(!$ev){http_response_code(404);exit('Event not found');}
 $rows=db_all('SELECT u.full_name,u.email,u.phone,r.ticket_code,r.status,r.payment_status,r.registered_at,a.status AS attendance FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',[$eventId]);
 header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="event_'.$eventId.'_participants.csv"');
 $out=fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF"); fputcsv($out,['Event', $ev['title']]); fputcsv($out,['Participant','Email','Phone','Registration code','Registration status','Payment','Registered at','Attendance']); foreach($rows as $r) fputcsv($out,array_values($r)); fclose($out); exit;
}
/* ---------- filters ---------- */
$q      = trim($_GET['q'] ?? '');
$when   = in_array($_GET['when'] ?? '', ['upcoming','completed'], true) ? $_GET['when'] : '';
$whenSql = $when === 'upcoming' ? ' AND e.event_date >= CURDATE()' : ($when === 'completed' ? ' AND e.event_date < CURDATE()' : '');

/* ---------- one row per event (filtered) ---------- */
$events = db_all('SELECT e.id, e.title, e.category, e.venue, e.event_date, e.capacity,
                         COUNT(r.id) AS registrations,
                         COALESCE(SUM(r.payment_status = "Paid"), 0) AS paid,
                         COUNT(a.id) AS attended
                    FROM events e
                    LEFT JOIN registrations r ON r.event_id = e.id
                    LEFT JOIN attendance a ON a.registration_id = r.id
                   WHERE (? = "" OR e.title LIKE CONCAT("%", ?, "%") OR e.category LIKE CONCAT("%", ?, "%")
                          OR e.venue LIKE CONCAT("%", ?, "%") OR e.event_date LIKE CONCAT("%", ?, "%"))' . $whenSql . '
                   GROUP BY e.id ORDER BY e.event_date DESC', [$q, $q, $q, $q, $q]);

/* ---------- totals of the rows shown ---------- */
$t = ['events' => count($events), 'regs' => 0, 'cap' => 0, 'paid' => 0, 'att' => 0];
foreach ($events as $x) { $t['regs'] += (int)$x['registrations']; $t['cap'] += (int)$x['capacity']; $t['paid'] += (int)$x['paid']; $t['att'] += (int)$x['attended']; }

/* ---------- overall totals (all events, ignoring the search) ---------- */
$allEvents   = (int) db_val('SELECT COUNT(*) FROM events');
$upcomingCnt = (int) db_val('SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()');
$allRegs     = (int) db_val('SELECT COUNT(*) FROM registrations');
$people      = (int) db_val('SELECT COUNT(DISTINCT user_id) FROM registrations');
$allPaid     = (int) db_val('SELECT COUNT(*) FROM registrations WHERE payment_status = "Paid"');
$allAttended = (int) db_val('SELECT COUNT(*) FROM attendance');
$allCap      = (int) db_val('SELECT COALESCE(SUM(capacity),0) FROM events');
$rate        = $allRegs ? round($allAttended / $allRegs * 100) : 0;
$paidPct     = $allRegs ? round($allPaid / $allRegs * 100) : 0;

render_head('Events Summary'); ?>
<body><?php render_sidebar([['Dashboard','bi-grid','dashboard.php'],
    ['Events','bi-calendar3',  'admin_events.php'],
    ['Participants','bi-people','admin_participants.php'],['Student letters','bi-mortarboard','admin_waivers.php'],
    ['Check-in',         'bi-upc-scan',   'checkin.php'],
    ['Events Summary',    'bi-calendar-event', 'summary.php',true],
    ['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php'],
    ['My Profile',       'bi-person', 'profile.php']],$_SESSION['user']); ?>
  <div class="app-main">
    <?php render_topbar('Admin area','Summary'); ?>
    <main class="content">
      <h1 class="h3 fw-bold">Events Summary</h1>
      <p class="sub">Totals across all events, with search. Use the icons to export a participant list or open the full report.</p>
      <?= flash_render() ?>

      <!-- Overall totals -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="cardx"><div class="sub"><i class="bi bi-calendar3 me-1"></i>Total events</div><div class="sum-num"><?= $allEvents ?></div><div class="sub"><?= $upcomingCnt ?> upcoming · <?= $allEvents - $upcomingCnt ?> completed</div></div></div>
        <div class="col-6 col-lg-3"><div class="cardx"><div class="sub"><i class="bi bi-people me-1"></i>Registrations</div><div class="sum-num"><?= $allRegs ?></div><div class="sub"><?= $people ?> participant<?= $people === 1 ? '' : 's' ?> · <?= $allCap ?> seats in total</div></div></div>
        <div class="col-6 col-lg-3"><div class="cardx"><div class="sub"><i class="bi bi-credit-card me-1"></i>Paid</div><div class="sum-num"><?= $allPaid ?></div><div class="sub"><?= $paidPct ?>% of registrations paid</div></div></div>
        <div class="col-6 col-lg-3"><div class="cardx"><div class="sub"><i class="bi bi-upc-scan me-1"></i>Checked in</div><div class="sum-num"><?= $allAttended ?></div><div class="sub"><?= $rate ?>% of registrations attended</div></div></div>
      </div>

      <!-- Search + table -->
      <div class="cardx" style="height:auto">
        <form method="get" class="d-flex flex-wrap align-items-center gap-2 mb-3">
          <h2 class="card-title mb-0 me-auto">All events</h2>
          <div class="search" style="min-width:240px"><i class="bi bi-search"></i><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, venue, category, date…" aria-label="Search events"></div>
          <select name="when" class="form-select" style="width:auto" aria-label="Filter by status" onchange="this.form.submit()">
            <option value="" <?= $when === '' ? 'selected' : '' ?>>All events</option>
            <option value="upcoming" <?= $when === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
            <option value="completed" <?= $when === 'completed' ? 'selected' : '' ?>>Completed</option>
          </select>
          <button class="btn btn-evenza btn-icon" title="Search" aria-label="Search"><i class="bi bi-search"></i></button>
          <?php if ($q !== '' || $when !== ''): ?><a class="btn btn-outline-secondary btn-icon" href="summary.php" title="Clear search" aria-label="Clear search"><i class="bi bi-x-lg"></i></a><?php endif; ?>
        </form>
        <div class="sub mb-2">Showing <b><?= $t['events'] ?></b> of <?= $allEvents ?> event<?= $allEvents === 1 ? '' : 's' ?><?= $q !== '' ? ' matching “' . e($q) . '”' : '' ?>.</div>

        <div class="table-responsive"><table class="table align-middle">
          <thead><tr><th>Event</th><th>Date</th><th>Status</th><th>Registered / Capacity</th><th>Paid</th><th>Checked in</th><th class="text-end">Actions</th></tr></thead>
          <tbody>
          <?php if (!$events): ?><tr><td colspan="7" class="text-center sub py-4">No events match your search.</td></tr><?php endif; ?>
          <?php foreach ($events as $x):
            $isToday = $x['event_date'] === date('Y-m-d'); $isPast = $x['event_date'] < date('Y-m-d');
            $label = $isToday ? 'Today' : ($isPast ? 'Completed' : 'Upcoming');
            $fill = (int)$x['capacity'] ? min(100, round($x['registrations'] / $x['capacity'] * 100)) : 0; ?>
            <tr>
              <td><div class="fw-semibold"><?= e($x['title']) ?></div><div class="sub"><?= e($x['category']) ?> · <?= e($x['venue']) ?></div></td>
              <td class="text-nowrap"><?= e(date('j M Y', strtotime($x['event_date']))) ?></td>
              <td><span class="pill <?= $isToday ? 'Ongoing' : ($isPast ? 'Completed' : 'Upcoming') ?>"><?= $label ?></span></td>
              <td><b><?= (int)$x['registrations'] ?></b> / <?= (int)$x['capacity'] ?><div class="sum-fill mt-1" title="<?= $fill ?>% full"><span style="width:<?= $fill ?>%"></span></div></td>
              <td><?= (int)$x['paid'] ?></td>
              <td><?= (int)$x['attended'] ?></td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary btn-icon" href="summary.php?export=1&amp;event_id=<?= (int)$x['id'] ?>" title="Download participants (CSV)" aria-label="Download participants (CSV)"><i class="bi bi-download"></i></a>
                <a class="btn btn-sm btn-outline-primary btn-icon" href="reports.php" title="Open event reports" aria-label="Open event reports"><i class="bi bi-file-earmark-spreadsheet"></i></a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <?php if ($events): ?>
          <tfoot class="sum-total"><tr>
            <td>Total (<?= $t['events'] ?> event<?= $t['events'] === 1 ? '' : 's' ?>)</td><td></td><td></td>
            <td><?= $t['regs'] ?> / <?= $t['cap'] ?></td><td><?= $t['paid'] ?></td><td><?= $t['att'] ?></td><td></td>
          </tr></tfoot>
          <?php endif; ?>
        </table></div>
      </div>
    </main>
    <?php render_footer(); ?>
  </div>
</body></html>
