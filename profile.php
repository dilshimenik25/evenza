<?php
require __DIR__ . '/includes/auth.php';
require_role(['Participant','Administrator']);
$uid=(int)$_SESSION['user']['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!csrf_ok()){flash('danger','Session expired. Try again.');redirect('profile.php');}
 $name=trim($_POST['full_name']??''); $phone=trim($_POST['phone']??'');
 if($name===''){flash('danger','Full name is required.');redirect('profile.php');}
 $pic=null;
 if(!empty($_FILES['profile_picture']['name']) && is_uploaded_file($_FILES['profile_picture']['tmp_name'])){
  $info=getimagesize($_FILES['profile_picture']['tmp_name']); $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if($info && isset($allowed[$info['mime']]) && $_FILES['profile_picture']['size']<=2*1024*1024){
   if(!is_dir(__DIR__.'/uploads/profiles')) mkdir(__DIR__.'/uploads/profiles',0755,true);
   $pic='uploads/profiles/user_'.$uid.'_'.bin2hex(random_bytes(4)).'.'.$allowed[$info['mime']];
   move_uploaded_file($_FILES['profile_picture']['tmp_name'],__DIR__.'/'.$pic);
  } else {flash('danger','Use a JPG, PNG or WEBP image up to 2 MB.');redirect('profile.php');}
 }
 if($pic){db_run('UPDATE users SET full_name=?, phone=?, profile_picture=? WHERE id=?',[$name,$phone?:null,$pic,$uid]);} else {db_run('UPDATE users SET full_name=?, phone=? WHERE id=?',[$name,$phone?:null,$uid]);}
 if($pic) $_SESSION['user']['picture']=$pic; $_SESSION['user']['name']=$name; $_SESSION['user']['initials']=initials($name); flash('success','Profile updated.'); redirect('profile.php');
}
$profile=db_row('SELECT full_name,email,phone,profile_picture FROM users WHERE id=?',[$uid]);
render_head('My Profile'); ?><body><?php render_sidebar(($_SESSION['user']['role']==='Participant' ? 
[['Dashboard','bi-grid','participant.php'],
['Browse Events','bi-calendar3','browse_events.php'],
['My Tickets','bi-ticket-perforated','my_tickets.php'],
['Certificates','bi-award','certificates.php'],
['My Profile','bi-person','profile.php',true]] : 
[['Dashboard','bi-grid','dashboard.php'],
['Events','bi-calendar3',  'admin_events.php'],
['Participants','bi-people','admin_participants.php'],['Student letters','bi-mortarboard','admin_waivers.php'],
['Check-in',         'bi-upc-scan',   'checkin.php'],
['Events Summary',    'bi-calendar-event', 'summary.php'],
['Event reports',    'bi-file-earmark-spreadsheet', 'reports.php'],['My Profile','bi-person','profile.php',true]]),$_SESSION['user']); ?><div class="app-main"><?php render_topbar($_SESSION['user']['role']==='Administrator' ? 'Admin area' : 'Participant area','My profile'); ?><main class="content"><h1 class="h3 fw-bold mb-3">My Profile</h1><?=flash_render()?>
<div class="cardx" style="max-width:680px"><form method="post" enctype="multipart/form-data"><?=csrf_field()?>
<div class="mb-3"><label class="form-label">Full name *</label><input class="form-control" name="full_name" required maxlength="100" value="<?=e($profile['full_name'])?>"></div>
<div class="mb-3"><label class="form-label">Email</label><input class="form-control" value="<?=e($profile['email'])?>" disabled></div>
<div class="mb-3"><label class="form-label">Phone (optional)</label><input class="form-control" name="phone" maxlength="30" value="<?=e($profile['phone']??'')?>"></div>
<div class="mb-3"><label class="form-label">Profile picture (optional, JPG/PNG/WEBP, max 2 MB)</label><?php if($profile['profile_picture']):?><div class="mb-2"><img src="<?=e($profile['profile_picture'])?>" alt="Profile picture" style="width:80px;height:80px;object-fit:cover;border-radius:50%"></div><?php endif?><input class="form-control" type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp"></div>
<button class="btn btn-evenza" type="submit">Save profile</button></form></div></main><?php render_footer(); ?></div></body></html>
