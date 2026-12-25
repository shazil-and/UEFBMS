<?php
function input($key,$label,$type='text',$options=null,$optional=false,$class=''){
    global $values,$bad,$error;
    $v=$type==='password'?'':($values[$key]??'');
    if(!is_scalar($v))$v='';
    if($type==='time')$v=substr($v,0,5);
    $len=['description'=>4000,'comment'=>4000,'event_type'=>80,'contact_email'=>254,'email'=>254][$key]??160;
    global $page;
    $newPassword=$key==='password'&&$page!=='login';
    $attr="name='$key' id='$key' ".($optional?'':'required ').($bad===$key?'aria-invalid=true ':'');
    $description=trim(($bad===$key?'error ':'').($newPassword?'password-rules':($key==='confirm_password'?'password-match':'')));
    if($description!=='')$attr.=" aria-describedby='$description'";
    if($newPassword)$attr.=' data-new-password minlength=12';
    if($key==='event_date')$attr.=' max=9999-12-31';
    if($key==='event_date'&&in_array($page,['form','availability'],true))$attr.=' min="'.date('Y-m-d').'"';
    if($type==='password')$attr.=' autocomplete='.($page==='login'||in_array($key,['profile_password','current_password','security_password'])?'current-password':'new-password');
    if($key==='code'&&isset($_SESSION['setup'])){
        $v='';$len=6;
        $attr.=" inputmode=numeric autocomplete=one-time-code pattern='[0-9]{6}'";
    }elseif(in_array($key,['code','reset_code'],true)){
        $v='';$len=64;
        $attr.=" autocomplete=one-time-code spellcheck=false";
    }
    if($key==='email')$attr.=' autocomplete=username';
    echo "<div class='control $class'><label for='$key'>".h($label).'</label>';
    $glyph=['email'=>'mail','password'=>'lock-keyhole','q'=>'search','full_name'=>'user-round','department'=>'landmark','location'=>'map-pin','capacity'=>'armchair','facility_name'=>'building-2','contact_email'=>'at-sign','organizer'=>'users','event_type'=>'tag','expected_attendance'=>'users-round'][$key]??null;
    if($glyph)echo '<div class=with-icon>'.icon($glyph);
    if($options!==null){
        echo "<select class=form-select $attr><option value=''>".($optional?'All':'Select…').'</option>';
        foreach($options as $k=>$t)echo '<option value="'.h($k).'" '.((string)$v===(string)$k?'selected':'').'>'.h($t).'</option>';
        echo '</select>';
    }elseif($type==='textarea')echo "<textarea class=form-control $attr rows=4 maxlength=$len>".h($v).'</textarea>';
    else echo "<input class=form-control $attr type=$type ".($type==='number'?'min=1 step=1 max=2147483647':($type==='password'?'':"maxlength=$len")).' value="'.h($v).'">';
    if($glyph)echo '</div>';
    if($newPassword){
        echo '<ul class=password-rules id=password-rules>';
        foreach(PASSWORD_RULES as $name=>$rule)echo "<li data-rule='$name'><span aria-hidden=true>○</span>".h($rule).'</li>';
        echo '</ul>';
    }
    if($key==='confirm_password')echo '<div id=password-match role=status></div>';
    echo '</div>';
}
function roomOptions($active=true){
    global $rooms;$out=[];
    foreach($rooms as $f)if(!$active||$f['is_active'])$out[$f['facility_id']]=$f['facility_name'].($active?' · '.$f['capacity'].' seats':'');
    return $out;
}
function datestr($date){return date('D, j M Y',strtotime($date));}
function times($row){return substr($row['start_time'],0,5).' – '.substr($row['end_time'],0,5);}
function eventRow($row,$shared=false){
    global $page,$role;
    $date=strtotime($row['event_date']);
    $tag=$shared?'div':'a';
    $href=$shared?'':'href="'.url(['p'=>'detail','id'=>$row['request_id'],'back'=>http_build_query($_GET?:['p'=>'home'])]).'"';
    echo "<$tag class=event $href>";
    if($page!=='schedule')echo '<div class=day>'.date('M',$date).'<strong>'.date('d',$date).'</strong><time datetime="'.h($row['event_date']).'">'.date('Y',$date).'</time></div>';
    echo '<div class=grow><h3>'.h($row['title']).'</h3><div class=meta>'.'<span>'.icon('clock-3').times($row).'</span><span>'.icon('map-pin').h($row['facility_name']).'</span></div>';
    if($page==='queue'&&pastStart($row['event_date'],$row['start_time']))echo '<div>Start time passed</div>';
    if($page==='queue'&&$role===2)echo h($row['expected_attendance'].' / '.$row['capacity'].' seats');
    if(!empty($row['rejection_reason']))echo '<div class="mt-2 fw-normal">Reason: '.h($row['rejection_reason']).'</div>';
    echo '</div>'.($shared?'':badge($row['status']).icon('chevron-right'))."</$tag>";
}
function emptyBox($msg){echo '<div class=empty>'.icon('calendar-off').'<div>'.h($msg).'</div></div>';}
$offset=max(0,min(10000000,(int)getv('offset')));
function pager($records){
    global $offset;
    echo '<div class=actions>';
    if($offset)echo '<a href="'.url(['offset'=>max(0,$offset-20)]+$_GET).'">Previous</a>';
    if(count($records)>20)echo '<a href="'.url(['offset'=>$offset+20]+$_GET).'">Next</a>';
    echo '</div>';
}
$brand='<img src="mark.svg" alt="" width="38" height="38">UEFBMS';
$values=$post?$_POST:$_GET;
?>
<!doctype html><html lang=en><head><meta charset=utf-8><meta name=viewport content="width=device-width, initial-scale=1">
<title><?=h($title)?> · UEFBMS</title><link rel=icon href="mark.svg">
<link rel=stylesheet href=bootstrap.min.css><link rel=stylesheet href="app.css?v=8">
<script defer src=bootstrap.bundle.min.js></script><script defer src=lucide.min.js></script><script defer src="app.js?v=10"></script></head>
<body data-page="<?=h($page)?>" class="<?= $user?'signed':'login' ?>">
<?php if($user):
$unread=unreadCount();
$counter='<span class=unread data-uid="'.$uid.'" '.($unread?'':'hidden').'>'.$unread.'</span>';
?>
<header><b class=brand><?=$brand?></b><a class="bell ms-auto" href="?p=notifications" aria-label="Notifications, <?=$unread?> unread"><?=icon('bell').$counter?></a><button class=btn data-bs-toggle=offcanvas data-bs-target="#menu"><?=icon('menu')?> Menu</button></header>
<aside class="offcanvas-lg offcanvas-start" id=menu tabindex=-1 aria-label="Main menu">
<div class=brand><?=$brand?><button class="btn d-lg-none ms-auto close-menu" data-bs-dismiss=offcanvas data-bs-target="#menu" aria-label="Close"><?=icon('x')?></button></div>
<nav>
<?php foreach($nav as $key=>[$name,$ico]): if($key==='users')echo '<small>Administration</small>'; ?>
<a href="?p=<?=$key?>" <?=($page===$key||($key==='list'&&in_array($page,['form','detail'])))?'aria-current=page':''?> <?=$key==='notifications'?'class=bell aria-label="Notifications, '.$unread.' unread"':''?>><?=icon($ico).h($name).($key==='notifications'?$counter:'')?></a>
<?php endforeach ?></nav>
<div class=account><div class=avatar><?=h(mb_substr($user['full_name'],0,1))?></div><div><?=h($user['full_name'])?><div><?=h($user['role'])?></div></div></div>
<form method=post><?php token()?><button class=btn name=action value=logout><?=icon('log-out')?> Sign out</button></form></aside>
<?php endif ?>
<main>
<?php if($flash): ?><div class=notice role=status><?=icon($flash===STALE?'refresh-cw':'circle-check')?><?=h($flash.($r?' '.$r['status']:''))?></div><?php endif ?>
<div id=error role=alert tabindex=-1><?=h($error)?></div>
<?php if(!$user): ?>
<section class=signin>
<div class=identity><div class=brand><?=$brand?></div></div>
<div class=art aria-hidden=true></div>
<form method=post><?php token()?>
<h1><?=h($title)?><span class=accent>.</span></h1>
<?php if($page==='forgot'): ?>
<p>Enter the email you used to create your account. Your reset code will expire in 15 minutes.</p>
<?php input('email','University email','email') ?>
<button class="btn primary" name=action value=forgot>Send reset code <?=icon('mail')?></button>
<div class=switcher><a href="?p=reset">I have a reset code</a> · <a href="?p=login">Sign in</a></div>
<?php elseif($page==='reset'): ?>
<?php if(!$post)$values['email']=$_SESSION['reset_email']??'';
input('email','University email','email');
input('reset_code',localResetOutbox()?'Reset code from the local outbox':'Reset code from your email');
input('password','New password (12+ characters)','password');
input('confirm_password','Confirm new password','password'); ?>
<button class="btn primary" name=action value=reset>Reset password <?=icon('arrow-right')?></button>
<div class=switcher><a href="?p=forgot">Request another code</a> · <a href="?p=login">Sign in</a></div>
<?php elseif($page==='register'): ?>
<?php input('full_name','Full name');input('email','University email','email');input('department','Department');
input('password','Password (12+ characters)','password');input('confirm_password','Confirm password','password'); ?>
<button class="btn primary" name=action value=register>Create account <?=icon('arrow-right')?></button>
<div class=switcher>Already have an account? <a href="?p=login">Sign in</a></div>
<a class=forgot-link href="?p=forgot">Forgot password?</a>
<?php elseif($page==='verify'): ?>
<p>Enter the six-digit code from your authenticator app or use a single-use backup code.</p>
<?php input('code','Authenticator or backup code') ?>
<button class="btn primary" name=action value=verify>Verify and sign in <?=icon('arrow-right')?></button>
<div class=switcher><a href="?p=login">Back to sign in</a></div>
<?php else: ?>
<?php input('email','University email','email');input('password','Password','password'); ?>
<a class=forgot-link href="?p=forgot">Forgot password?</a>
<button class="btn primary" name=action value=login>Sign in <?=icon('arrow-right')?></button>
<div class=switcher>Don’t have an account? <a href="?p=register">Create an account</a></div>
<?php endif ?></form>
<div class=wordmark>University Event &amp; Facility Booking</div>
</section>
<?php else: ?>
<div class=heading><h1><?=h($title)?></h1>
<?php if($page==='home'): ?><span class=meta><?=icon('calendar-days').date('l, j F Y')?></span>
<?php elseif($page==='list'&&$role===0): ?><a class="btn primary" href="?p=form"><?=icon('plus')?>New request</a>
<?php elseif($page==='detail'): ?><a href="<?=$backUrl?>">← Back</a>
<?php endif ?></div>
<?php
$join=' FROM event_requests r JOIN facilities f USING(facility_id) ';
$sort=' ORDER BY event_date,start_time,facility_name,request_id';
$shared="r.status='Approved' AND TIMESTAMP(event_date,end_time)>NOW()";
$public='SELECT request_id,title,event_date,start_time,end_time,facility_name';
$queue=queueScope();
if($page==='notifications'):
    require __DIR__.'/notifications.php';
elseif($page==='profile'):
    require __DIR__.'/profile.php';
elseif($page==='home'):
$counts=q('SELECT r.status,COUNT(*) FROM event_requests r WHERE '.scope().' GROUP BY r.status')->fetchAll(PDO::FETCH_KEY_PAIR);
$next=in_array($role,[1,2])?one("SELECT request_id,title FROM event_requests r WHERE $queue AND TIMESTAMP(event_date,start_time)>=DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:00') ORDER BY created_at,request_id LIMIT 1"):null;
?>
<section class=hero><div class=welcome><h2>Welcome, <?=h(explode(' ',$user['full_name'])[0])?><span class=accent>.</span></h2><div class=hero-actions>
<?php if($role===0): ?><a class="btn primary" href="?p=form"><?=icon('plus')?>New request</a><a class="btn secondary" href="?p=availability"><?=icon('calendar-search')?>Check availability</a>
<?php elseif($role===3): ?><a class="btn primary" href="?p=list"><?=icon('files')?>All requests · <?=array_sum($counts)?></a><a class="btn secondary" href="?p=users"><?=icon('users')?><?=q('SELECT COUNT(*) FROM users')->fetchColumn()?> users</a><a class="btn secondary" href="?p=facilities"><?=icon('building-2')?><?=count($rooms)?> facilities</a>
<?php else: ?><a class="btn primary" href="<?=$next?'?p=detail&amp;id='.$next['request_id'].'&amp;back=p%3Dqueue':'?p=queue'?>"><?=h($next?'Review next · '.$next['title']:'View queue')?> <?=icon('arrow-right')?></a><?php endif ?></div></div><div class=skyline aria-hidden=true></div></section>
<div class=heading><h2><?=$role===3?'System totals':'Request overview'?></h2><a href="?p=list">View requests <?=icon('arrow-up-right')?></a></div>
<div class=metrics aria-live=polite>
<?php foreach(STATES as $i=>$s): ?>
<a class=metric href="<?=url(['p'=>'list','status'=>$s])?>"><span class="symbol s<?=$i?>"><?=icon(['send','file-search','hourglass','circle-check-big','circle-x','ban'][$i])?></span><div><span><?=$s?></span><strong><?=$counts[$s]??0?></strong></div><?=icon('chevron-right')?></a>
<?php endforeach ?></div>
<div class=heading><h2>Upcoming events</h2><a href="?p=schedule">Full schedule <?=icon('arrow-up-right')?></a></div>
<section id=upcoming><?php $events=q("$public $join WHERE $shared $sort LIMIT 5")->fetchAll();foreach($events as $ev)eventRow($ev,true);if(!$events)emptyBox('No upcoming approved events.');?></section>
<?php elseif(in_array($page,['list','queue','schedule'])):
$isSchedule=$page==='schedule';
$where=$isSchedule?(getv('event_date')!==''?"r.status='Approved'":$shared):($page==='queue'?$queue:scope());$args=[];
if($page==='queue')$sort=' ORDER BY created_at,request_id';
?>
<form class="panel filters" method=get autocomplete=off><input type=hidden name=p value="<?=$page?>">
<?php input('q','Search title','search',null,true);input('event_date','Event date','date',null,true);input('facility_id','Facility','text',roomOptions(false),true);
if($statuses)input('status','Status','text',array_combine($statuses,$statuses),true); ?>
<div class=actions><button class="btn primary"><?=icon('search')?> Filter</button><a href="?p=<?=$page?>">Clear</a></div></form>
<?php
if($error!=='')$where.=' AND 0';
else foreach(['event_date','facility_id','status'] as $key){
    if(($isSchedule&&$key==='status')||getv($key)==='')continue;
    $where.=" AND r.$key=?"; $args[]=getv($key);
}
if(!$error&&getv('q')!==''):
    $where.=' AND LOCATE(?,r.title)>0';$args[]=getv('q');
endif;
$offset=$offset>=20?$offset-$offset%20:0;
$count=q("SELECT COUNT(*) $join WHERE $where",...$args)->fetchColumn();
if($offset>=$count)$offset=0;
$select=$isSchedule?$public:'SELECT r.*,facility_name,capacity';
if(!$isSchedule&&$role===0)$select.=",CASE WHEN r.status='Rejected' THEN
    (SELECT h.comment FROM approval_history h WHERE h.request_id=r.request_id AND h.revision=r.revision
     AND h.resulting_status='Rejected' ORDER BY h.history_id DESC LIMIT 1) END AS rejection_reason";
$rows=q("$select $join WHERE $where $sort LIMIT 21 OFFSET $offset",...$args)->fetchAll();
?>
<div id=results><p role=status><?=$count?> <?= ($isSchedule?'approved event':'request').((int)$count===1?'':'s') ?><?=$isSchedule&&!getv('event_date')?' · Ongoing and upcoming':''?><?=!$error&&getv('status')!==''?' · '.h(getv('status')):''?></p><section>
<?php $prev='';foreach(array_slice($rows,0,20) as $row){
 if($isSchedule&&$prev!==$row['event_date'])echo '<h2 class=group>'.datestr($prev=$row['event_date']).'</h2>';
 eventRow($row,$isSchedule);
}
if(!$rows)emptyBox($error?'Check the filters above.':($isSchedule?'No matching approved events.':'No matching requests.'));
?></section><?php pager($rows)?></div>
<?php elseif($page==='form'||$page==='availability'):
$form=$page==='form';
$editHint=$r&&stage($r)===2
    ?'Changing the date, time or facility releases the reservation and restarts approval. Other edits keep your reservation and coordinator approval.'
    :'Saving changes restarts approval.';
if(!$post)$values=$r?:array_intersect_key($_GET,array_flip(['facility_id','event_date','start_time','end_time']))+['organizer'=>$user['full_name'],'contact_email'=>$user['email']];
?>
<form class=booking method="<?=$form?'post':'get'?>" data-id="<?=$id?>" data-now="<?=time()?>">
<?php if($form): token(); ?>
<input type=hidden name=version value="<?=h($post?val('version'):($r['version']??0))?>">
<section class=event-info><h2><?=icon('file-text')?>Event details</h2><div class=pair>
<?php input('title','Event title','text',null,false,'wide');input('organizer','Organizer');input('event_type','Event type');input('description','Description','textarea',null,false,'wide'); ?></div></section>
<?php else: ?><input type=hidden name=p value=availability><?php endif ?>
<section class=place><h2><?=icon('map-pin')?>Place and time</h2><div class=pair>
<?php input('facility_id','Facility','text',roomOptions());input('event_date','Event date','date');input('start_time','Start time (UTC)','time');input('end_time','End time (UTC)','time');if($form)input('expected_attendance','Expected attendance','number'); ?>
</div><div id=feedback aria-live=polite></div>
<p class="mt-2 mb-0">Multiple requests can share a time slot until the event coordinator approves one proposal.</p>
<?php if(!$form&&$role===0): ?><a class="btn primary" hidden id=prefill>New request <?=icon('arrow-right')?></a><?php endif ?></section>
<?php if($form): ?><section class=contact><h2><?=icon('mail')?>Contact</h2><?php input('contact_email','Contact email','email');?></section>
<?php if($id): ?><p class=restart><?=icon('rotate-ccw').h($editHint)?></p><?php endif; endif ?>
<div class=actions><a href="<?=$id?url(['p'=>'detail','id'=>$id,'back'=>getv('back')]):'?p=home'?>"><?=icon('arrow-left')?>Back</a>
<?php if($form): ?><button class="btn primary" name=action value=save <?=$id?'data-confirm="'.h($editHint).'"':''?>><?=icon($id?'check':'send')?><?=$id?'Save changes':'Submit request'?></button><?php else: ?><button class="btn primary"><?=icon('calendar-check')?>Check availability</button><?php endif ?></div></form>
<?php elseif($page==='detail'):
$s=stage($r);$expired=$s<3&&pastStart($r['event_date'],$r['start_time']);$owner=$role===0&&$s<3;$review=in_array($role,[1,2],true)&&(!$expired||$s!==0)&&one("SELECT request_id FROM event_requests r WHERE request_id=? AND $queue",$id); ?>
<div class="row g-4"><div class=col-lg-8>
<section><?=badge($r['status'])?> <span class=reference>#<?=$id?> · Rev <?=$r['revision']?></span>
<h2 class=mt-3><?=h($r['title'])?></h2><p><?=nl2br(h($r['description']))?></p>
<dl class=pair><?php foreach(['Event date'=>datestr($r['event_date']),'Time'=>times($r),'Facility'=>$r['facility_name'].' '.$r['location'],'Attendance'=>$r['expected_attendance'].' / '.$r['capacity'].' seats','Organizer'=>$r['organizer'],'Event type'=>$r['event_type'],'Contact'=>$r['contact_email'],'Requested by'=>$r['full_name']] as $k=>$v)echo "<div><dt>$k</dt><dd>".h($v).'</dd></div>';?></dl></section>
<section class=history><h2><?=icon('history')?>Approval history</h2>
<?php foreach(q('SELECT * FROM approval_history WHERE request_id=? ORDER BY occurred_at,history_id',$id) as $item): ?>
<article><span class=pin><?=icon(['send','file-search','hourglass','check','x','ban'][array_search($item['resulting_status'],STATES)])?></span><small>Revision <?=$item['revision']?> · <?=$item['occurred_at']?> UTC</small><h3><?=h($item['action'])?> <?=badge($item['resulting_status'])?></h3>
<?=($item['action']==='Automatic reopening'&&$item['actor_role']==='Requester'&&$role!==3)?'Automatic update':h($item['actor_name'].' · '.$item['actor_role'])?>
<div><?=nl2br(h($item['comment']!==''?$item['comment']:(str_starts_with($item['action'],'Approve')?'No note added':'')))?></div></article>
<?php endforeach ?></section></div>
<div class=col-lg-4><section class=reservation><h2><?=icon('calendar-check')?>Reservation</h2>
<?php $blocked=false;
if($expired){
    echo $owner?'<p>Start time passed. Reschedule or cancel this request.</p>':'<p>Start time passed. Approval is unavailable.</p>';
}elseif($s===3&&$r['event_date'].' '.$r['end_time']<=date('Y-m-d H:i:s')){
    echo '<p>Event ended</p>';
}elseif($s<4){
    try{
        slot($r,$r,$id);
        echo '<p>'.['Waiting for the event coordinator. This slot is still open.','Under coordinator review. This slot is still open.','Reserved pending facility manager approval.','Booking confirmed.'][$s].'</p>';
        echo '<p>'.($r['capacity']-$r['expected_attendance']).' spare seats</p>';
    }catch(Problem $e){
        $blocked=true;
        echo '<p role=alert>'.h($e->getMessage()).'</p>';
    }
}else echo '<p>This request holds no reservation.</p>'; ?>
<?php $confirmed=$role===0&&canCancelBooking($r);$withdraw=$role===0&&canWithdraw($r); ?>
<?php if($owner||$review||$confirmed||$withdraw): ?>
<form method=post class=decision data-title="<?=h($r['title'])?>"><?php token()?><input type=hidden name=version value="<?=h($post?val('version'):$r['version'])?>">
<?php if($withdraw): ?>
<p>If the slot opens, this request can return to review automatically. Withdraw it if you no longer want the booking.</p>
<button class="btn danger" name=action value=withdraw data-confirm="This request will stay cancelled even if the slot opens."><?=icon('ban')?>Withdraw request</button>
<?php elseif($confirmed): ?>
<p>You can cancel this booking before the event starts.</p>
<button class="btn danger" name=action value=cancel data-confirm="Cancelling removes this event from the schedule and returns eligible competing requests to coordinator review."><?=icon('ban')?>Cancel booking</button>
<?php elseif($owner): ?><a class="btn primary" href="<?=url(['p'=>'form','id'=>$id,'back'=>getv('back')])?>"><?=icon('pencil')?>Edit request</a>
<button class="btn danger" name=action value=cancel data-confirm="<?=$s===2?'Cancelling releases this slot and returns eligible competing requests to coordinator review.':''?>"><?=icon('ban')?>Cancel request</button>
<?php elseif(!$s): ?><button class="btn primary" name=action value=start data-confirm><?=icon('file-search')?>Start review</button>
<?php else: input('comment','Note (required for rejection)','textarea',null,true); ?>
<?php if(!$expired&&!$blocked): ?><button class="btn primary" name=action value="<?=$s===1?'proposal':'allocate'?>" data-confirm="<?=$s===1?'Approving this proposal automatically rejects all other pending requests that overlap at this facility.':''?>"><?=icon('check')?><?=$s===1?'Approve proposal':'Approve allocation'?></button><?php endif ?>
<button class="btn danger" name=action value=reject data-confirm="<?=$s===2?'Automatically rejected requests will return to coordinator review if the slot becomes available.':''?>"><?=icon('x')?>Reject</button><?php endif ?></form>
<?php endif ?></section></div></div>
<?php elseif(in_array($page,['users','facilities'])):
$users=$page==='users'; $key=$users?'user_id':'facility_id';$label=$users?'user':'facility';
$edit=$id?one("SELECT * FROM $page WHERE $key=?",$id):null;guard(!$id||$edit);
if(!$post)$values=$edit?:['is_active'=>1];
$saved=(int)getv('saved');
if($saved)$offset=intdiv(q("SELECT COUNT(*) FROM $page WHERE $key<?",$saved)->fetchColumn(),20)*20;
$records=q("SELECT * FROM $page ORDER BY $key LIMIT 21 OFFSET $offset")->fetchAll();
?>
<div class="row g-4"><div class=col-lg-5>
<form class=panel method=post><?php token()?><h2><?=icon($users?'user-round':'building-2')?><?=($id?'Edit ':'Add ').$label?></h2>
<?php if($users){
input('full_name','Full name');input('email','Email','email');input('department','Department');input('role','Role','text',array_combine(ROLES,ROLES));if($id!==$uid)input('password',$id?'Password (leave blank to keep)':'Password','password',null,(bool)$id);
}else{input('facility_name','Facility name');input('location','Location (optional)','text',null,true);input('capacity','Capacity','number');} ?>
<label class=check><input type=checkbox name=is_active id=is_active <?=$bad==="is_active"?"aria-invalid=true aria-describedby=error":""?> <?=isset($values['is_active'])&&$values['is_active']?'checked':''?>> Active</label>
<div class=actions><button name=action value=manage class="btn primary"><?=icon($id?'check':'plus')?><?=$id?'Save changes':'Add '.$label?></button><a href="<?=$id?'?p='.$page:'?p=home'?>"><?=icon('arrow-left')?>Back</a></div></form></div>
<div class=col-lg-7><section class=records>
<?php foreach(array_slice($records,0,20) as $v): ?>
<div class="event <?=$saved===$v[$key]?'saved':''?>"><span class=record-icon><?=icon($users?'user-round':'building-2')?></span><div class=grow><h3><?=h($users?$v['full_name']:$v['facility_name'])?></h3>
<?=h($users?$v['email'].' · '.$v['role'].' · '.$v['department']:$v['capacity'].' seats '.($v['location']??''))?>
<div class=active-label><?=icon($v['is_active']?'circle-check':'circle-minus')?><?=$v['is_active']?'Active':'Inactive'?></div></div><a class="btn secondary" href="?p=<?=$page?>&amp;id=<?=$v[$key]?>"><?=icon('pencil')?>Edit</a></div>
<?php endforeach ?></section><?php unset($_GET['saved']);pager($records)?></div></div>
<?php endif;endif ?>
</main>
<dialog aria-labelledby=ask><h2 id=ask></h2><p></p><div class=actions><button class="btn secondary" type=button>Back</button><button class="btn primary" type=button><?=icon('check')?>Confirm</button></div></dialog>
</body></html>
