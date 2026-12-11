<?php
require __DIR__ . '/includes/auth.php'; require_role(['Administrator']);
if(isset($_GET['export'])){
 $eventId=(int)($_GET['event_id']??0);
 $ev=db_row('SELECT title FROM events WHERE id=?',[$eventId]); if(!$ev){http_response_code(404);exit('Event not found');}
 $rows=db_all('SELECT IF(r.guest_name IS NULL,u.full_name,CONCAT(r.guest_name," · booked by ",u.full_name)) AS full_name,u.email,u.phone,r.ticket_code,r.status,r.payment_status,r.registered_at,a.status AS attendance FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',[$eventId]);
 header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="event_'.$eventId.'_participants.csv"');
 $out=fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF"); fputcsv($out,['Event', $ev['title']]); fputcsv($out,['Participant','Email','Phone','Registration code','Registration status','Payment','Registered at','Attendance']); foreach($rows as $r) fputcsv($out,array_values($r)); fclose($out); exit;
}
$events=db_all('SELECT e.id,e.title,e.event_date,e.capacity,COUNT(r.id) registrations, SUM(r.payment_status="Paid") paid FROM events e LEFT JOIN registrations r ON r.event_id=e.id GROUP BY e.id ORDER BY e.event_date DESC');
render_head('Event Reports'); ?>
<body>
    <?php render_sidebar([['Dashboard','bi-grid','dashboard.php'],
    ['Events','bi-calendar3',  'admin_events.php'],
 ['Participants','bi-people','admin_participants.php'],['Student letters','bi-mortarboard','admin_waivers.php'],
   ['Check-in',         'bi-upc-scan',   'checkin.php'],
  ['Events Summary',    'bi-calendar-event', 'summary.php'],
  ['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php',true],
  ['My Profile',       'bi-person', 'profile.php']],
    $_SESSION['user']); ?>
    <div class="app-main">
        <?php render_topbar('Admin area','Event reports'); ?>
        <main class="content">
            <h1 class="h3 fw-bold">Event Reports</h1><p class="sub">Event-wise participant details.</p><?=flash_render()?>

<?php foreach($events as $ev): $people=db_all('SELECT IF(r.guest_name IS NULL,u.full_name,CONCAT(r.guest_name," · booked by ",u.full_name)) AS full_name,u.email,r.ticket_code,r.status,r.payment_status,a.status attendance FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',[(int)$ev['id']]); ?><div class="cardx mb-3"><div class="d-flex justify-content-between align-items-center gap-2"><div><h2 class="card-title mb-1"><?=e($ev['title'])?></h2><div class="sub"><?=e($ev['event_date'])?> · <?=count($people)?> participants</div></div><a class="btn btn-evenza btn-sm btn-icon" href="reports.php?export=1&amp;event_id=<?=(int)$ev['id']?>" title="Download Excel-compatible CSV" aria-label="Download Excel-compatible CSV"><i class="bi bi-download"></i></a></div><div class="table-responsive mt-3"><table class="table table-sm"><thead><tr><th>Participant</th><th>Email</th><th>Registration code</th><th>Status</th><th>Payment</th><th>Attendance</th></tr></thead><tbody><?php foreach($people as $p):?><tr><td><?=e($p['full_name'])?></td><td><?=e($p['email'])?></td><td><?=e($p['ticket_code'])?></td><td><?=e($p['status'])?></td><td><?=e($p['payment_status'])?></td><td><?=e($p['attendance']??'Not checked in')?></td></tr><?php endforeach?></tbody></table></div></div><?php endforeach?></main><?php render_footer(); ?></div></body></html>
