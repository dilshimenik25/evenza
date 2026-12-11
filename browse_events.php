<?php
require __DIR__ . '/includes/auth.php'; require_role(['Participant']);
$user=$_SESSION['user']; $uid=(int)$user['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!csrf_ok()){flash('danger','Session expired. Please try again.');redirect('browse_events.php');}
 $eventId=(int)($_POST['event_id']??0);
 try {
  if(($_POST['action']??'')==='register'){
   $school=(($_POST['pay_method']??'pay')==='school');   // school student asking for a free seat (needs a recommendation letter)
   $qty=$school?1:max(1,min(MAX_SEATS_PER_BOOKING,(int)($_POST['quantity']??1)));
   $pdo=db(); $pdo->beginTransaction();
   $ev=db_row('SELECT id,title,capacity,event_date FROM events WHERE id=? FOR UPDATE',[$eventId]);   // row lock: two people cannot grab the same last seats
   if(!$ev||$ev['event_date']<date('Y-m-d')){$pdo->rollBack();flash('danger','This event is not open for registration.');}
   else {
    $mine=(int)db_val('SELECT COUNT(*) FROM registrations WHERE event_id=? AND user_id=?',[$eventId,$uid]);
    $left=(int)$ev['capacity']-(int)db_val('SELECT COUNT(*) FROM registrations WHERE event_id=?',[$eventId]);
    if($mine+$qty>MAX_SEATS_PER_BOOKING){$pdo->rollBack();flash('warning','You can hold at most '.MAX_SEATS_PER_BOOKING.' seats for one event (you already have '.$mine.').');redirect('event.php?id='.$eventId);}
    elseif($left<=0){$pdo->rollBack();flash('warning','Sorry, this event is fully booked.');}
    elseif($qty>$left){$pdo->rollBack();flash('warning','Only '.$left.' seat(s) are left. Please choose fewer seats.');redirect('event.php?id='.$eventId);}
    else { $tk=ticket_types($eventId); $pick=null; foreach($tk as $t){ if((int)$t['id']===(int)($_POST['ticket_id']??0)) $pick=$t; } if(!$pick && count($tk)===1) $pick=$tk[0];
     if($tk && !$pick){ $pdo->rollBack(); flash('warning','Please choose a ticket type.'); redirect('event.php?id='.$eventId); }
     if($school && (!$pick || (float)$pick['price']<=0)){ $pdo->rollBack(); flash('warning','The school-student option is only for paid tickets.'); redirect('event.php?id='.$eventId); }
     if($school && $mine>0){ $pdo->rollBack(); flash('warning','The school-student option is only for your first booking of this event.'); redirect('event.php?id='.$eventId); }
     $letterPath=null;
     if($school){ [$letterPath,$lerr]=store_letter($_FILES['letter']??null,$uid); if($lerr){ $pdo->rollBack(); flash('warning',$lerr); redirect('event.php?id='.$eventId); } }
     // One row per seat: every seat gets its own QR ticket; all seats of this purchase share one booking_ref (paid together).
     $ref=new_ticket_code(); $codes=[];
     for($i=1;$i<=$qty;$i++){
      $code=new_ticket_code(); $codes[]=$code; $g=$i>1?'Seat '.$i.' of '.$qty:null;
      db_run('INSERT INTO registrations (event_id,user_id,status,ticket_code,booking_ref,guest_name,ticket_name,amount_due,waiver_status,waiver_file) VALUES (?, ?, "Pending", ?, ?, ?, ?, ?, ?, ?)',[$eventId,$uid,$code,$ref,$g,$pick['name']??null,$pick['price']??0,$school?'Pending':'None',$letterPath]);
     }
     $pdo->commit();
     $person=db_row('SELECT full_name,email FROM users WHERE id=?',[$uid]);
     if($school){
      @mail($person['email'],'Evenza school-student request received: '.$ev['title'],"Hi {$person['full_name']},\n\nWe received your recommendation letter for {$ev['title']}. An admin will review it. If it is approved, your ticket is free and your QR will appear in My Tickets.\n\nEvenza","From: no-reply@evenza.local\r\n");
      flash('success','Request sent. An admin will check your recommendation letter. If approved, your ticket is free.');
     } else {
      @mail($person['email'],'Evenza registration received: '.$ev['title'],"Hi {$person['full_name']},\n\nYour registration for {$qty} seat(s) was received. Complete the simulated payment from My Tickets.\nEvent: {$ev['title']}\nTicket codes: ".implode(', ',$codes)."\n\nEvenza","From: no-reply@evenza.local\r\n");
      flash('success',$qty.' seat(s) reserved. Continue to My Tickets to complete the simulated payment.');
     }
     redirect('my_tickets.php'); }
   }
  }
 }catch(PDOException $ex){if(db()->inTransaction())db()->rollBack();if(!empty($letterPath))@unlink(__DIR__.'/'.$letterPath);error_log($ex->getMessage());flash('danger','Could not complete registration. Please check the database structure.');}
 redirect('browse_events.php');
}
$events=db_all('SELECT e.*,COUNT(r.id) AS taken, (SELECT COUNT(*) FROM event_tickets t WHERE t.event_id=e.id) AS tcount, (SELECT COUNT(*) FROM registrations m WHERE m.event_id=e.id AND m.user_id=?) AS my_seats FROM events e LEFT JOIN registrations r ON r.event_id=e.id WHERE e.event_date>=CURDATE() GROUP BY e.id ORDER BY e.event_date,e.start_time',[$uid]);
render_head('Browse Events'); ?>
<body><?php render_sidebar([['Dashboard','bi-grid','participant.php'],['Browse Events','bi-calendar3','browse_events.php',true],['My Tickets','bi-ticket-perforated','my_tickets.php'],['Certificates','bi-award','certificates.php'],['My Profile','bi-person','profile.php']],$user); ?><div class="app-main"><header class="topbar"><div><div class="sub">Participant area</div><div class="fw-semibold">Discover your next event</div></div><div class="d-flex align-items-center gap-3"><a class="btn-mini" href="my_tickets.php"><i class="bi bi-ticket-perforated me-1"></i>My Tickets</a><?=topbar_user($user)?></div></header><main class="content"><?=flash_render()?>
<div class="mb-4"><h1 class="h3 fw-bold mb-1">Browse Events</h1><div class="sub">Explore upcoming events and register. Your registration will appear on the My Tickets page.</div></div>
<div class="row g-3"><?php if(!$events):?><div class="col-12"><div class="cardx text-center py-5"><i class="bi bi-calendar-x fs-1"></i><h2 class="h5 mt-3">No upcoming events</h2><div class="sub">Please check back later.</div></div></div><?php endif; foreach($events as $ev):$left=max(0,(int)$ev['capacity']-(int)$ev['taken']);$ts=strtotime($ev['event_date']);?><div class="col-md-6 col-xl-4"><div class="cardx h-100 d-flex flex-column"><div class="d-flex align-items-start gap-3 mb-3"><div class="datebox"><small><?=strtoupper(date('M',$ts))?></small><span><?=date('d',$ts)?></span></div><div class="flex-grow-1"><span class="pill mb-2"><?=e($ev['category'])?></span><h2 class="h5 fw-bold mb-1"><?=e($ev['title'])?></h2><div class="sub"><i class="bi bi-geo-alt"></i> <?=e($ev['venue'])?></div></div></div><p class="sub flex-grow-1"><?=e(trim((string)($ev['description']??''))!==''?$ev['description']:'Join this event and connect with other participants.')?></p><div class="small mb-3"><div><i class="bi bi-calendar3 me-2"></i><?=date('F j, Y',$ts)?></div><div><i class="bi bi-clock me-2"></i><?=e(fmt_time($ev['start_time']))?></div><div><i class="bi bi-people me-2"></i><?=$left?> seat(s) remaining</div></div>
<?php if($ev['my_seats']>=MAX_SEATS_PER_BOOKING):?><a class="btn btn-outline-secondary w-100" href="my_tickets.php">You hold <?=(int)$ev['my_seats']?> seats · View tickets</a><?php elseif($left===0):?><button class="btn btn-secondary w-100" disabled>Fully booked</button><?php elseif((int)$ev['tcount']>0 || $ev['my_seats']>0 || $left>1):?><a class="btn btn-evenza w-100 mt-auto" href="event.php?id=<?=(int)$ev['id']?>"><?=$ev['my_seats']>0?'You hold '.(int)$ev['my_seats'].' seat(s) · Manage / book more':'Choose seats &amp; register'?></a><?php else:?><form method="post" class="mt-auto"><?=csrf_field()?><input type="hidden" name="action" value="register"><input type="hidden" name="quantity" value="1"><input type="hidden" name="event_id" value="<?=(int)$ev['id']?>"><button class="btn btn-evenza w-100">Register for event</button></form><?php endif;?></div></div><?php endforeach;?></div>
</main><?php render_footer(); ?></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
