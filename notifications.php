<?php
// The recipient may have lost access to the request since delivery.
$latest=(int)q('SELECT MAX(history_id) FROM notifications WHERE user_id=? AND recipient_role=?',$uid,$user['role'])->fetchColumn();
$messages=q('SELECT n.history_id,n.read_at,h.action,h.resulting_status,h.occurred_at,
    CASE WHEN '.scope().' THEN r.title END AS visible_title
    FROM notifications n JOIN approval_history h USING(history_id)
    JOIN event_requests r ON r.request_id=h.request_id
    WHERE n.user_id=? AND n.recipient_role=? ORDER BY n.history_id DESC LIMIT 21 OFFSET '.$offset,
    $uid,$user['role'])->fetchAll();
$labels=[
    'Submit request'=>'Request submitted','Edit request'=>'Request resubmitted',
    'Approve proposal'=>'Proposal approved · Awaiting facility approval',
    'Approve allocation'=>'Booking approved','Reject'=>'Request rejected',
    'Automatic rejection'=>'Automatically rejected · Time conflict',
    'Automatic reopening'=>'Automatically reopened for coordinator review',
    'Cancel request'=>'Request cancelled','Withdraw request'=>'Request withdrawn'
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
<strong><?=$unread?> unread</strong>
<?php if($unread): ?>
<form method=post><?php token() ?><input type=hidden name=history_id value="<?=$latest?>">
<button name=action value=read_all class="btn secondary"><?=icon('check-check')?>Mark all as read</button></form>
<?php endif ?>
</div>
<a id=new-alerts hidden href="?p=notifications">Notifications changed. Refresh inbox</a>
<section class=inbox>
<?php if(!$messages)emptyBox('No notifications yet.');
foreach(array_slice($messages,0,20) as $message):
    $fresh=$message['read_at']===null;
    $visible=$message['visible_title']!==null;
?>
<article class="inbox-item <?=$fresh?'unseen':''?>">
<div class=grow>
<div class=meta><?=$fresh?'<strong>Unread</strong>':''?><?=h(date('j M Y, H:i',strtotime($message['occurred_at'])))?> UTC</div>
<h3><?=h($labels[$message['action']]??$message['resulting_status'])?></h3>
<?php if($visible): ?><div><?=h($message['visible_title'])?></div><?php endif ?>
</div>
<?php if($visible||$fresh): ?>
<form class="d-flex flex-wrap gap-2" method=post><?php token() ?>
<input type=hidden name=history_id value="<?=$message['history_id']?>">
<?php if($visible): ?><button name=action value=open class="btn secondary">View request <?=icon('arrow-right')?></button><?php endif ?>
<?php if($fresh): ?><button class=btn name=action value=read>Mark as read</button><?php endif ?>
</form>
<?php endif ?>
</article>
<?php endforeach ?>
</section>
<?php pager($messages) ?>
