<?php
const STATES=['Submitted','Under Review','Awaiting Facility Approval','Approved','Rejected','Cancelled'];
const ROLES=['Requester','Event Coordinator','Facility Manager','Administrator'];
const STALE='This request changed. Review the latest details.';
const HOLD="status IN ('Awaiting Facility Approval','Approved')";
const OPEN_REQUESTS="status IN ('Submitted','Under Review','Awaiting Facility Approval','Approved')";
const FIELDS=['title','description','organizer','event_type','event_date','start_time','end_time','expected_attendance','facility_id','contact_email'];
class Problem extends Exception {
    function __construct($msg,public string $field='',int $code=422){parent::__construct($msg,$code);}
}
function guard($ok){if(!$ok)throw new Problem('Access denied.', '',403);}
function check($ok,$msg,$field=''){if(!$ok)throw new Problem($msg,$field);}
function q($sql,...$values){
    global $db;
    $s=$db->prepare($sql);
    $s->execute($values);
    return $s;
}
function one($sql,...$values){return q($sql,...$values)->fetch();}
function val($key,$data=null){
    $v=($data??$_POST)[$key]??'';
    return is_string($v)?preg_replace('/^\s+|\s+$/u','',$v)??'':'';
}
function getv($key){return val($key,$_GET);}
function field($key,$max=160,$optional=false){
    check(is_string($_POST[$key]??'')&&mb_check_encoding($_POST[$key]??'','UTF-8'),'Enter valid text.',$key);
    $v=str_replace(["\r\n","\r"],"\n",val($key));
    $text=in_array($key,['description','comment'],true)?str_replace(["\n","\t"],'',$v):$v;
    check(!preg_match('/\p{Cc}/u',$text),'Remove invalid characters.',$key);
    check($optional||$v!=='','Complete this field.',$key);
    check(mb_strlen($v)<=$max,"Use at most $max characters.",$key);
    if($key==='full_name')check(preg_match("/^[\p{L}\p{M} .’'‐‑-]+$/uD",$v)&&preg_match('/\p{L}/u',$v),'Use letters, spaces, apostrophes, periods or hyphens.',$key);
    if($v!==''&&in_array($key,['department','title','organizer','event_type','facility_name','location','description','comment'],true))
        check(preg_match('/[\p{L}\p{N}]/u',$v),'Include at least one letter or number.',$key);
    return $v;
}
const PASSWORD_RULES=[
    'length'=>'12 or more characters',
    'upper'=>'An uppercase letter (A–Z)',
    'lower'=>'A lowercase letter (a–z)',
    'digit'=>'A number (0–9)',
    'symbol'=>'A symbol such as ! @ # $',
    'bytes'=>'At most 72 bytes'
];
function validatePassword($pw){
    check(is_string($pw)&&mb_check_encoding($pw,'UTF-8')&&!preg_match('/\p{Cc}/u',$pw),'Enter a valid password.','password');
    $checks=['length'=>mb_strlen(trim($pw))>=12,'upper'=>preg_match('/\p{Lu}/u',$pw),
        'lower'=>preg_match('/\p{Ll}/u',$pw),'digit'=>preg_match('/[0-9]/',$pw),
        'symbol'=>preg_match('/[\p{P}\p{S}]/u',$pw),'bytes'=>strlen($pw)<=72];
    foreach($checks as $key=>$ok)check($ok,'Password requirement — '.PASSWORD_RULES[$key].'.','password');
}
function number($key,$data=null){
    $n=val($key,$data);
    check(preg_match('/^[0-9]+$/D',$n)&&$n>0&&$n<=2147483647,'Enter a positive whole number.',$key);
    return (int)$n;
}
function emailField($key){
    $s=field($key,254);
    check(filter_var($s,FILTER_VALIDATE_EMAIL),'Enter a valid email address.',$key);
    return $s;
}
function validDay($day){
    return preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D',$day,$parts)
        &&checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]);
}
// Booking cutoffs use the same clock as the schedule. Historical filters only use validDay.
function pastStart($day,$start){
    return $day.' '.substr($start,0,5)<date('Y-m-d H:i');
}
function checkStart($day,$start){
    if(pastStart($day,$start)){
        if($day<date('Y-m-d'))throw new Problem('Choose today or a future date.','event_date');
        throw new Problem('This start time has passed. Choose a later time (UTC).','start_time');
    }
}
function intervalData($data){
    $day=val('event_date',$data);
    check(validDay($day),'Enter a valid date.','event_date');
    foreach(['start_time','end_time'] as $k)
        check(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',val($k,$data)),'Enter a valid time.',$k);
    $a=val('start_time',$data); $b=val('end_time',$data);
    check($a<$b,'End time must be after start time.','end_time');
    checkStart($day,$a);
    return [$day,$a,$b];
}
function proposal(){
    return array_combine(FIELDS,[field('title'),field('description',4000),field('organizer'),field('event_type',80),
        ...intervalData($_POST),number('expected_attendance'),number('facility_id'),emailField('contact_email')]);
}
function queueScope(){
    global $role,$uid;
    $stage=$role===1?"r.status IN ('Submitted','Under Review')":"r.status='Awaiting Facility Approval'";
    // A reviewer must not decide their own request or sign both stages after a role change.
    $otherReviewer=$role===2?" AND NOT EXISTS (SELECT 1 FROM approval_history h WHERE h.request_id=r.request_id AND h.revision=r.revision AND h.action='Approve proposal' AND h.actor_id=$uid)":'';
    return "($stage AND r.requester_id<>$uid $otherReviewer)";
}
function scope(){
    global $role,$uid;
    return match($role){
        0=>"r.requester_id=$uid",
        1,2=>'('.queueScope().
        " OR EXISTS(SELECT 1 FROM approval_history h WHERE h.request_id=r.request_id AND actor_id=$uid AND actor_role='".ROLES[$role]."' AND action IN ('Approve proposal','Approve allocation','Reject','Automatic rejection')))",
        3=>'1'
    };
}
function details($id){
    $row=one('SELECT r.*,f.facility_name,f.capacity,f.location,f.is_active,u.full_name FROM event_requests r JOIN facilities f USING(facility_id) JOIN users u ON u.user_id=r.requester_id WHERE request_id=? AND '.scope(),$id);
    guard($row);
    return $row;
}
function stage($r){return array_search($r['status'],STATES,true);}
function canCancelBooking($r){
    return $r['status']==='Approved'&&$r['event_date'].' '.$r['start_time']>date('Y-m-d H:i:s');
}
function canWithdraw($r){
    return $r['status']==='Rejected'&&$r['blocked_by']!==null;
}
function slot($room,$d,$exclude=0,$lock=false){
    check($room&&$room['is_active'],'Choose an active facility.','facility_id');
    $n=$d['expected_attendance']??0;
    check($n<=$room['capacity'],"{$room['facility_name']} seats {$room['capacity']}. You entered $n.",'expected_attendance');
    $busy=one('SELECT request_id FROM event_requests WHERE facility_id=? AND event_date=? AND '.HOLD.
        ' AND start_time<? AND end_time>? AND request_id<>? LIMIT 1'.($lock?' FOR UPDATE':''),
        $room['facility_id'],$d['event_date'],$d['end_time'],$d['start_time'],$exclude);
    check(!$busy,'This room is reserved during your selected time. Change the room or time.','facility_id');
}
function transaction($fn){
    global $db;
    for($i=0;$i<2;$i++){
        $db->beginTransaction();
        try{
            global $uid,$user;
            $account=one('SELECT role,is_active FROM users WHERE user_id=? LOCK IN SHARE MODE',$uid);
            guard($account&&$account['is_active']&&$account['role']===$user['role']);
            $result=$fn();
            $db->commit();
            return $result;
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            if($e instanceof PDOException&&in_array($e->errorInfo[1]??0,[1205,1213])){
                if(!$i)continue;
                throw new Problem('Room busy. Please retry.');
            }
            throw $e;
        }
    }
}
// Store delivery and the history entry together, including automatic decisions.
function recordDecision($id,$actor,$revision,$action,$status,$comment){
    global $db;
    q('INSERT INTO approval_history(request_id,actor_id,actor_name,actor_role,revision,action,resulting_status,comment) VALUES(?,?,?,?,?,?,?,?)',
        $id,$actor['user_id'],$actor['full_name'],$actor['role'],$revision,$action,$status,$comment);
    $historyId=$db->lastInsertId();
    if(in_array($action,['Start review','Edit details'],true))return;
    q("INSERT INTO notifications(user_id,history_id,recipient_role)
       SELECT u.user_id,?,u.role FROM users u JOIN event_requests r ON r.request_id=?
       WHERE u.is_active=1 AND (u.role<>'Requester' OR u.user_id=r.requester_id)",$historyId,$id);
}
function unreadCount(){
    global $uid,$user;
    return (int)q('SELECT COUNT(*) FROM notifications WHERE user_id=? AND recipient_role=? AND read_at IS NULL',$uid,$user['role'])->fetchColumn();
}
// The caller holds the facility lock until both the approval and all rejections commit.
function rejectOverlaps($winner,$actor){
    $where="facility_id=? AND event_date=? AND start_time<? AND end_time>?
        AND request_id<>? AND status IN ('Submitted','Under Review')";
    $args=[$winner['facility_id'],$winner['event_date'],$winner['end_time'],$winner['start_time'],$winner['request_id']];
    $reason='Another proposal was approved for this facility during an overlapping time. If the hold is released and the slot becomes available, your request will return to coordinator review.';
    $conflicts=q("SELECT request_id,revision FROM event_requests WHERE $where FOR UPDATE",...$args)->fetchAll();
    $changed=q("UPDATE event_requests SET status='Rejected',blocked_by=?,version=version+1 WHERE $where",$winner['request_id'],...$args);
    check($changed->rowCount()===count($conflicts),STALE);
    foreach($conflicts as $row)recordDecision($row['request_id'],$actor,$row['revision'],'Automatic rejection','Rejected',$reason);
}
// Use the original slot while the transaction still holds the old and new facility locks.
function reopenOverlaps($winner,$actor,$action){
    $reason=match($action){
        'reject'=>'The facility manager declined the competing proposal.',
        'cancel'=>'The competing request was cancelled.',
        'save'=>'The competing request was edited and its previous reservation was released.'
    };
    $rows=q("SELECT request_id,revision,start_time,end_time FROM event_requests
        WHERE blocked_by=? AND status='Rejected' AND facility_id=? AND event_date=?
        AND start_time<? AND end_time>? FOR UPDATE",
        $winner['request_id'],$winner['facility_id'],$winner['event_date'],$winner['end_time'],$winner['start_time'])->fetchAll();
    foreach($rows as $row){
        // A longer proposal may also overlap a second, independent reservation.
        $other=one("SELECT request_id FROM event_requests WHERE facility_id=? AND event_date=?
            AND ".HOLD." AND start_time<? AND end_time>? ORDER BY request_id LIMIT 1 FOR UPDATE",
            $winner['facility_id'],$winner['event_date'],$row['end_time'],$row['start_time']);
        if($other){
            q('UPDATE event_requests SET blocked_by=? WHERE request_id=?',$other['request_id'],$row['request_id']);
            continue;
        }
        q("UPDATE event_requests SET status='Under Review',blocked_by=NULL,version=version+1 WHERE request_id=?",$row['request_id']);
        recordDecision($row['request_id'],$actor,$row['revision'],'Automatic reopening','Under Review',
            $reason.' Your request has returned to the event coordinator for review.');
    }
}
function booking($action,$id){
    global $role,$uid,$user,$db;
    $save=$action==='save';
    guard(match($action){
        'save','cancel','withdraw'=>$role===0,'start','proposal'=>$role===1,'allocate'=>$role===2,
        'reject'=>in_array($role,[1,2]),default=>false
    });
    guard($id||$save);
    $new=$save?proposal():null;
    $note=in_array($action,['proposal','allocate','reject'])?field('comment',4000,$action!=='reject'):'';
    return transaction(function()use($id,$role,$uid,$user,$db,$new,$action,$save,$note){
        $old=$id?one('SELECT facility_id FROM event_requests WHERE request_id=?',$id):null;
        guard(!$id||$old);
        $target=$new['facility_id']??$old['facility_id'];
        $ids=array_unique([$target,$old['facility_id']??$target]);
        sort($ids,SORT_NUMERIC);
        foreach($ids as $key)$rooms[$key]=one('SELECT * FROM facilities WHERE facility_id=? FOR UPDATE',$key);
        $rev=1; $next=0; $label='Submit request';
        if($id){
            $r=one('SELECT * FROM event_requests WHERE request_id=? FOR UPDATE',$id);
            guard($r&&($role!==0||$r['requester_id']==$uid));
            $s=stage($r);
            check($old['facility_id']==$r['facility_id']&&val('version')===(string)$r['version'],STALE);
            check(match($action){
                'withdraw'=>canWithdraw($r),
                'cancel'=>$s<3||canCancelBooking($r),
                default=>$s<3
            },STALE);
            $rev=$r['revision'];
            if($save){
                foreach(['start_time','end_time'] as $k)$r[$k]=substr($r[$k],0,5);
                // Earlier versions saved browser CRLF line endings. Ignore formatting-only changes.
                $r['description']=str_replace(["\r\n","\r"],"\n",$r['description']);
                $changes=array_diff_assoc($new,$r);
                if(!$changes)return $id;
                $rescheduled=array_intersect(['facility_id','event_date','start_time','end_time'],array_keys($changes));
                if($s===2&&!$rescheduled){
                    // Keep the approval on its original revision. The write still advances version.
                    $next=$s;
                    $label='Edit details';
                }else{
                    $rev++;
                    $label='Edit request';
                }
            }elseif($action==='withdraw'){
                $next=5; $label='Withdraw request';
                $note='You withdrew this request. It will stay cancelled if the slot becomes available.';
            }elseif($action==='cancel'){
                $next=5; $label='Cancel request';
            }else{
                guard($r['requester_id']!=$uid&&$s===($action==='start'?0:$role));
                if($role===2){
                    $approval=one("SELECT actor_id FROM approval_history WHERE request_id=? AND revision=? AND action='Approve proposal' ORDER BY history_id DESC LIMIT 1",$id,$rev);
                    guard($approval&&$approval['actor_id']!=$uid);
                }
                $next=$action==='reject'?4:$s+1;
                $label=[1=>'Start review',2=>'Approve proposal',3=>'Approve allocation',4=>'Reject'][$next];
            }
        }
        if($next!==4&&$next!==5){
            $candidate=$new??$r;
            if($action!=='start')slot($rooms[$target],$candidate,$id,true);
            // A writer can wait behind another transaction until the selected slot has passed.
            checkStart($candidate['event_date'],$candidate['start_time']);
        }
        $set=implode('=?,',FIELDS).'=?';
        if(!$id){
            q("INSERT INTO event_requests SET requester_id=?, $set",$uid,...array_values($new));
            $id=(int)$db->lastInsertId();
        }else{
            q('UPDATE event_requests SET '.($save?"$set,":'').'blocked_by=NULL,revision=?,version=version+1,status=? WHERE request_id=?',
                ...[...array_values($new??[]),$rev,STATES[$next],$id]);
        }
        recordDecision($id,$user,$rev,$label,STATES[$next],$note);
        if($action==='proposal')rejectOverlaps($r,$user);
        if($old&&in_array($s,[2,3],true)&&in_array($next,[0,4,5],true))reopenOverlaps($r,$user,$action);
        return $id;
    });
}
function manage($page,$id){
    global $db,$uid,$role;
    guard($role===3);
    return transaction(function()use($db,$uid,$page,$id){
        $active=match($_POST['is_active']??'0'){
            'on','1'=>1,'0'=>0,default=>throw new Problem('Choose a valid active state.','is_active')
        };
        if($page==='users'){
            $name=field('full_name'); $email=emailField('email'); $dept=field('department'); $type=field('role');
            check(in_array($type,ROLES,true),'Select a valid role.','role');
            check($id!==$uid||$active,'You cannot deactivate your own account.','is_active');
            check($id!==$uid||$type===ROLES[3],'You cannot change your own administrator role.','role');
            check(is_string($_POST['password']??''),'Enter a valid password.','password');
            $pw=$_POST['password']??'';
            check($id!==$uid||$pw==='','Change your own password under Profile & security.','password');
            if(!$id||$pw!=='')validatePassword($pw);
            $old=$id?one('SELECT * FROM users WHERE user_id=? FOR UPDATE',$id):null;
            guard(!$id||$old);
            $args=[$name,$email,$dept,$type,$active,$pw===''?$old['password_hash']:password_hash($pw,PASSWORD_DEFAULT)];
            $set='full_name=?,email=?,department=?,role=?,is_active=?,password_hash=?';
            try{
                if($id)q("UPDATE users SET $set WHERE user_id=?",...array_merge($args,[$id]));
                else q("INSERT INTO users SET $set",...$args);
            }catch(PDOException $e){
                if(($e->errorInfo[1]??0)==1062)throw new Problem('Email already in use.','email');
                throw $e;
            }
        }else{
            $name=field('facility_name'); $loc=field('location',160,true); $cap=number('capacity');
            if($id){
                guard(one('SELECT facility_id FROM facilities WHERE facility_id=? FOR UPDATE',$id));
                check(!one('SELECT request_id FROM event_requests WHERE facility_id=? AND '.OPEN_REQUESTS.
                    " AND TIMESTAMP(event_date,end_time)>NOW() AND (?=0 OR expected_attendance>?) LIMIT 1 FOR UPDATE",$id,$active,$cap),
                    'This change would invalidate a reservation.',$active?'capacity':'is_active');
                q('UPDATE facilities SET facility_name=?,location=?,capacity=?,is_active=? WHERE facility_id=?',$name,$loc,$cap,$active,$id);
            }else q('INSERT INTO facilities(facility_name,location,capacity,is_active) VALUES(?,?,?,?)',$name,$loc,$cap,$active);
        }
        return $id?:$db->lastInsertId();
    });
}
