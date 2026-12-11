<?php
require __DIR__ . '/includes/auth.php'; require_role(['Administrator']);
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!csrf_ok()){flash('danger','Session expired. Try again.');redirect('admin_events.php');}
 $act=$_POST['action']??''; $id=(int)($_POST['id']??0);
 if($act==='delete'){
  db_run('DELETE FROM events WHERE id=?',[$id]); flash('success','Event deleted. Related registrations are removed too.'); redirect('admin_events.php');
 }
 $title=trim($_POST['title']??'');$desc=trim($_POST['description']??'');$cat=trim($_POST['category']??'');$venue=trim($_POST['venue']??'');$map=trim($_POST['map_url']??'');$date=$_POST['event_date']??'';$time=$_POST['start_time']??'';$cap=(int)($_POST['capacity']??0);
 if(!$title||!$cat||!$venue||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!preg_match('/^\d{2}:\d{2}$/',$time)||$cap<1){flash('danger','Complete all required fields and use a capacity of at least 1.');redirect('admin_events.php'.($id?'?edit='.$id:''));}
 // Map link is optional, but if given it must be a web link (http/https).
 if($map!=='' && (!preg_match('~^https?://~i',$map) || strlen($map)>500)){flash('danger','Map link must start with http:// or https:// (paste the Google Maps share link).');redirect('admin_events.php'.($id?'?edit='.$id:''));}
 $map=$map!==''?$map:null;
 $tickets=parse_tickets($_POST['tickets']??'');
 if($act==='save' && $id){db_run('UPDATE events SET title=?,description=?,category=?,venue=?,map_url=?,event_date=?,start_time=?,capacity=? WHERE id=?',[$title,$desc,$cat,$venue,$map,$date,$time.':00',$cap,$id]);flash('success','Event updated.');}
 else{db_run('INSERT INTO events(title,description,category,venue,map_url,event_date,start_time,capacity,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$title,$desc,$cat,$venue,$map,$date,$time.':00',$cap,$_SESSION['user']['id']]);$id=(int)db()->lastInsertId();flash('success','Event created.');}
 // Ticket types: replace the list (existing registrations keep the ticket name and amount they chose).
 db_run('DELETE FROM event_tickets WHERE event_id=?',[$id]);
 foreach($tickets as $i=>$t) db_run('INSERT INTO event_tickets(event_id,name,price,sort_order) VALUES(?,?,?,?)',[$id,$t[0],$t[1],$i]);
 redirect('admin_events.php');
}
$edit=isset($_GET['edit'])?db_row('SELECT * FROM events WHERE id=?',[(int)$_GET['edit']]):null;
// Sorting (whitelisted, so the column name can never come from the visitor)
$sorts=['date'=>'e.event_date','title'=>'e.title','registrations'=>'registrations','capacity'=>'e.capacity'];
$sort=isset($sorts[$_GET['sort']??''])?$_GET['sort']:'date';
$dir=(($_GET['dir']??'desc')==='asc')?'asc':'desc';
$events=db_all('SELECT e.*,COUNT(r.id) registrations FROM events e LEFT JOIN registrations r ON r.event_id=e.id GROUP BY e.id ORDER BY '.$sorts[$sort].' '.$dir.', e.id DESC');
$th=function(string $key,string $label,string $first='asc') use($sort,$dir){
  $cur=$sort===$key; $next=$cur?($dir==='asc'?'desc':'asc'):$first;
  $icon=$cur?($dir==='asc'?'bi-sort-up':'bi-sort-down'):'bi-arrow-down-up';
  return '<th><a class="th-sort'.($cur?' active':'').'" href="admin_events.php?sort='.$key.'&amp;dir='.$next.'" title="Sort by '.e($label).'">'.e($label).' <i class="bi '.$icon.'"></i></a></th>';
};
// One event in detail (click an event name or the eye icon)
$view=isset($_GET['view'])?db_row('SELECT * FROM events WHERE id=?',[(int)$_GET['view']]):null;
if($view){
  $vTickets=ticket_types((int)$view['id']);
  $vRegs=db_all('SELECT r.user_id,r.ticket_code,r.ticket_name,r.status,r.payment_status,u.full_name,u.email,a.status AS attendance,a.checked_in_at FROM registrations r JOIN users u ON u.id=r.user_id LEFT JOIN attendance a ON a.registration_id=r.id WHERE r.event_id=? ORDER BY u.full_name',[(int)$view['id']]);
  $vPaid=0;$vIn=0; foreach($vRegs as $x){ if($x['payment_status']==='Paid')$vPaid++; if($x['attendance'])$vIn++; }
  $vToday=$view['event_date']===date('Y-m-d'); $vPast=$view['event_date']<date('Y-m-d');
}
render_head('Manage Events'); ?><body>
    <?php render_sidebar([['Dashboard','bi-grid','dashboard.php'],
    ['Events','bi-calendar3',  'admin_events.php',true],
    ['Participants','bi-people','admin_participants.php'],['Student letters','bi-mortarboard','admin_waivers.php'],
   ['Check-in',         'bi-upc-scan',   'checkin.php'],
  ['Events Summary',    'bi-calendar-event', 'summary.php'],
  ['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php'],
  ['My Profile',       'bi-person', 'profile.php'],],$_SESSION['user']); ?><div class="app-main"><?php render_topbar('Admin area','Manage events'); ?><main class="content"><h1 class="h3 fw-bold">Manage Events</h1>
  <?=flash_render()?>
<?php if($view): ?>
  <a href="admin_events.php" class="auth-link d-inline-block mb-3"><i class="bi bi-arrow-left me-1"></i>Back to all events</a>
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <h1 class="h3 fw-bold mb-0"><?=e($view['title'])?></h1>
    <span class="pill"><?=e($view['category'])?></span>
    <span class="pill <?=$vToday?'Ongoing':($vPast?'Completed':'Upcoming')?>"><?=$vToday?'Today':($vPast?'Completed':'Upcoming')?></span>
    <div class="ms-auto d-flex gap-2">
      <a class="btn btn-evenza btn-icon" href="admin_events.php?edit=<?=(int)$view['id']?>" title="Edit event" aria-label="Edit event"><i class="bi bi-pencil"></i></a>
      <a class="btn btn-outline-secondary btn-icon" href="checkin.php?event=<?=(int)$view['id']?>" title="Open check-in for this event" aria-label="Open check-in for this event"><i class="bi bi-upc-scan"></i></a>
      <form method="post" class="m-0" onsubmit="return confirm('Delete this event and its registrations?')"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$view['id']?>"><button class="btn btn-outline-danger btn-icon" title="Delete event" aria-label="Delete event"><i class="bi bi-trash"></i></button></form>
    </div>
  </div>
  <div class="row g-3 mb-3">
    <div class="col-lg-7"><div class="cardx h-auto">
      <h2 class="card-title">Event details</h2>
      <div class="ev-facts">
        <div><span class="k">Date</span><span class="c">:</span><span class="v"><?=e(date('l, j F Y',strtotime($view['event_date'])))?></span></div>
        <div><span class="k">Start time</span><span class="c">:</span><span class="v"><?=e(fmt_time($view['start_time']))?></span></div>
        <div><span class="k">Venue</span><span class="c">:</span><span class="v"><?=e($view['venue'])?></span></div>
        <div><span class="k">Category</span><span class="c">:</span><span class="v"><?=e($view['category'])?></span></div>
        <div><span class="k">Ticket price</span><span class="c">:</span><span class="v"><?=e(price_label($vTickets))?></span></div>
      </div>
      <h3 class="h6 fw-bold mt-4 mb-2">About this event</h3>
      <div class="ev-desc"><?=format_description((string)$view['description'])?></div>
    </div></div>
    <div class="col-lg-5">
      <div class="row g-3">
        <div class="col-6"><div class="cardx h-auto"><div class="sub">Registered</div><div class="sum-num"><?=count($vRegs)?></div><div class="sub">of <?=(int)$view['capacity']?> seats</div></div></div>
        <div class="col-6"><div class="cardx h-auto"><div class="sub">Seats left</div><div class="sum-num"><?=max(0,(int)$view['capacity']-count($vRegs))?></div></div></div>
        <div class="col-6"><div class="cardx h-auto"><div class="sub">Paid</div><div class="sum-num"><?=$vPaid?></div></div></div>
        <div class="col-6"><div class="cardx h-auto"><div class="sub">Checked in</div><div class="sum-num"><?=$vIn?></div></div></div>
      </div>
      <div class="cardx h-auto mt-3"><h2 class="card-title">Ticket types</h2>
        <?php if(!$vTickets):?><div class="sub">No ticket types: this is a free event.</div><?php endif;?>
        <?php foreach($vTickets as $tk):?><div class="row-item"><div class="flex-grow-1 fw-semibold"><?=e($tk['name'])?></div><span class="fw-semibold"><?=e(fmt_lkr($tk['price']))?></span></div><?php endforeach;?>
      </div>
      <div class="cardx h-auto mt-3 text-center"><h2 class="card-title">Event QR code</h2>
        <div id="evQr" class="d-flex justify-content-center mb-2"></div>
        <div class="sub mb-2" style="word-break:break-all"><?=e(event_url((int)$view['id']))?></div>
        <div class="d-flex justify-content-center gap-2">
          <button type="button" class="btn btn-evenza btn-icon" id="evQrDl" title="Download QR image" aria-label="Download QR image"><i class="bi bi-download"></i></button>
          <a class="btn btn-outline-secondary btn-icon" href="event_qr.php?id=<?=(int)$view['id']?>" title="Open big QR to print" aria-label="Open big QR to print"><i class="bi bi-printer"></i></a>
        </div>
      </div>
    </div>
  </div>
  <div class="cardx h-auto"><h2 class="card-title">Registered participants <span class="sub">(<?=count($vRegs)?>)</span></h2>
    <?php if(!$vRegs):?><div class="sub py-3">Nobody has registered for this event yet.</div><?php else:?>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Participant</th><th>Ticket</th><th>Code</th><th>Status</th><th>Payment</th><th>Attendance</th></tr></thead><tbody>
    <?php foreach($vRegs as $x):?><tr>
      <td><a class="link-ev" href="admin_participants.php?view=<?=(int)$x['user_id']?>"><?=e($x['full_name'])?></a><div class="sub"><?=e($x['email'])?></div></td>
      <td><?=e($x['ticket_name']?:'—')?></td>
      <td><code><?=e($x['ticket_code'])?></code></td>
      <td><span class="pill <?=e($x['status'])?>"><?=e($x['status'])?></span></td>
      <td><span class="pill <?=$x['payment_status']==='Paid'?'Approved':($x['payment_status']==='Refunded'?'Completed':'Pending')?>"><?=e($x['payment_status'])?></span></td>
      <td><?=$x['attendance']?'<span class="pill '.e($x['attendance']).'">'.e($x['attendance']).'</span><div class="sub">'.e(date('j M, g:i A',strtotime($x['checked_in_at']))).'</div>':'<span class="sub">Not checked in</span>'?></td>
    </tr><?php endforeach;?></tbody></table></div><?php endif;?>
  </div>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>
    var evBox=document.getElementById('evQr');
    new QRCode(evBox,{text:<?=json_encode(event_url((int)$view['id']))?>,width:200,height:200,colorDark:'#000000',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});
    document.getElementById('evQrDl').addEventListener('click',function(){var c=evBox.querySelector('canvas'),a=document.createElement('a');a.href=c.toDataURL('image/png');a.download='event-<?=(int)$view['id']?>-qr.png';a.click();});
  </script>
<?php else: ?>
<div class="cardx mb-4"><h2 class="card-title"><?=$edit?'Edit event':'Add event'?></h2><form method="post"><?=csrf_field()?>
<input type="hidden" name="action" value="<?=$edit?'save':'create'?>">
<input type="hidden" name="id" value="<?=(int)($edit['id']??0)?>"><div class="row g-3">
    <div class="col-md-6"><label class="form-label">Event title *</label>
    <input class="form-control" name="title" required value="<?=e($edit['title']??'')?>">
</div><div class="col-md-6"><label class="form-label">Category *</label>
<input class="form-control" name="category" required value="<?=e($edit['category']??'')?>"></div>
<div class="col-md-6"><label class="form-label">Venue *</label><input class="form-control" name="venue" required value="<?=e($edit['venue']??'')?>">
</div><div class="col-12"><label class="form-label">Map link <span class="sub">(optional: paste the Google Maps share link so people can find the place. If empty, a map is found from the venue name)</span></label>
<input class="form-control" type="url" name="map_url" maxlength="500" placeholder="https://maps.app.goo.gl/..." value="<?=e($edit['map_url']??'')?>">
</div><div class="col-12"><label class="form-label">Description * <span class="sub">(long text is fine – line breaks are kept)</span>
</label>
<textarea class="form-control" name="description" rows="10" required placeholder="Write the full event details: about, agenda, speakers, what to bring, dress code...">
    <?=e($edit['description']??'')?></textarea></div><div class="col-12">
        <label class="form-label">Ticket types &amp; prices <span class="sub">(one per line as <b>Name | price in LKR</b>. Leave empty for a free event)</span>
    </label><textarea class="form-control" name="tickets" rows="3" placeholder="Early Bird Ticket | 17500&#10;Table of 10 | 170000"><?=e(isset($edit['id'])?tickets_to_text(ticket_types((int)$edit['id'])):'')?></textarea></div>
    <div class="col-md-4"><label class="form-label">Date *</label>
    <input class="form-control" type="date" name="event_date" required value="<?=e($edit['event_date']??'')?>"></div>
    <div class="col-md-4"><label class="form-label">Start time *</label>
    <input class="form-control" type="time" name="start_time" required value="<?=e(isset($edit['start_time'])?substr($edit['start_time'],0,5):'')?>"></div>
    <div class="col-md-4"><label class="form-label">Participant limit *</label>
    <input class="form-control" type="number" min="1" name="capacity" required value="<?=e($edit['capacity']??'100')?>"></div>
</div><button class="btn btn-evenza mt-3">Save event</button> 

<?php if($edit):?><a class="btn btn-outline-secondary mt-3" href="admin_events.php">Cancel Event</a><?php endif?></form></div>
<div class="cardx"><div class="d-flex flex-wrap align-items-center gap-2 mb-2"><h2 class="card-title mb-0 me-auto">Events</h2>
  <form method="get" class="d-flex align-items-center gap-2 m-0"><label class="sub mb-0" for="sortBy"><i class="bi bi-sort-down me-1"></i>Sort by</label>
    <select class="form-select form-select-sm" id="sortBy" name="sort" style="width:auto" onchange="this.form.submit()">
      <?php foreach(['date'=>'Date','title'=>'Event name','registrations'=>'Participants','capacity'=>'Capacity'] as $k=>$l):?><option value="<?=$k?>" <?=$sort===$k?'selected':''?>><?=$l?></option><?php endforeach;?>
    </select>
    <select class="form-select form-select-sm" name="dir" style="width:auto" aria-label="Sort direction" onchange="this.form.submit()">
      <option value="asc" <?=$dir==='asc'?'selected':''?>><?=$sort==='title'?'A → Z':'Low / oldest first'?></option>
      <option value="desc" <?=$dir==='desc'?'selected':''?>><?=$sort==='title'?'Z → A':'High / newest first'?></option>
    </select><noscript><button class="btn btn-sm btn-evenza">Sort</button></noscript></form>
  </div><div class="table-responsive">
    <table class="table align-middle"><thead><tr><?=$th('title','Event')?><?=$th('date','Date','desc')?>
    <?=$th('registrations','Participants','desc')?><?=$th('capacity','Capacity','desc')?><th>Actions</th></tr></thead><tbody>
        <?php if(!$events):?><tr><td colspan="5" class="text-center sub py-4">No events yet.</td></tr><?php endif;?>
        <?php foreach($events as $ev):?><tr><td><a class="link-ev" href="admin_events.php?view=<?=(int)$ev['id']?>" title="View event details"><?=e($ev['title'])?></a><div class="sub"><?=e($ev['category'])?> · <?=e($ev['venue'])?></div></td>
            <td><?=e($ev['event_date'])?></td><td><?=(int)$ev['registrations']?></td>
            <td><?=(int)$ev['capacity']?></td><td class="d-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary btn-icon" href="admin_events.php?view=<?=(int)$ev['id']?>" title="View event" aria-label="View event"><i class="bi bi-eye"></i></a>
                <a class="btn btn-sm btn-outline-secondary btn-icon" href="event_qr.php?id=<?=(int)$ev['id']?>" title="Event QR code" aria-label="Event QR code"><i class="bi bi-qr-code"></i></a>
                <a class="btn btn-sm btn-outline-primary btn-icon" href="admin_events.php?edit=<?=(int)$ev['id']?>" title="Edit event" aria-label="Edit event"><i class="bi bi-pencil"></i></a>
                    <form method="post" onsubmit="return confirm('Delete this event and its registrations?')"><?=csrf_field()?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$ev['id']?>">
                    <button class="btn btn-sm btn-outline-danger btn-icon" title="Delete event" aria-label="Delete event"><i class="bi bi-trash"></i></button></form></td></tr>
                    <?php endforeach?></tbody></table></div></div>
<?php endif; ?></main><?php render_footer(); ?></div></body></html>