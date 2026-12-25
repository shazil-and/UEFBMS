<?php
require __DIR__.'/../service.php';
require __DIR__.'/../account.php';
require __DIR__.'/../recovery.php';
ini_set('display_errors','0');
date_default_timezone_set('UTC');
ini_set('session.use_strict_mode','1');
session_name('UEFBMS_SESSION');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
function go($url,$msg=''){
    $_SESSION['flash']=$msg;
    if(isset($_SERVER['HTTP_X_FORM'])){
        header('X-Next: ?'.$url);exit;
    }
    header("Location: ?$url",true,303);exit;
}
function h($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function icon($name){return '<i aria-hidden="true" data-lucide="'.h($name).'"></i>';}
function url($parts){return '?'.h(http_build_query($parts));}
function token(){global $csrf;echo "<input type=hidden name=csrf value='$csrf'>";}
function badge($s){
    $i=array_search($s,STATES,true);
    $glyph=['send','file-search','hourglass','circle-check-big','circle-x','ban'][$i];
    return '<span class="state s'.$i.'">'.icon($glyph).h($s).'</span>';
}
function denial($code,$message){
    http_response_code($code);
    exit('<meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="app.css"><main><h1>'.h($message).'</h1><a href="?">Return home</a></main>');
}
ob_start();
set_exception_handler(function($e){
    ob_clean();
    if($e instanceof Problem)denial($e->getCode(),$e->getMessage());
    error_log('UEFBMS '.get_class($e).' '.$e->getCode().' at '.$e->getLine());
    denial(503,'Could not verify. Please try again.');
});
$host=getenv('DB_SOCKET')?'unix_socket='.getenv('DB_SOCKET'):'host='.(getenv('DB_HOST')?:'127.0.0.1');
$db=new PDO('mysql:'.$host.';dbname='.(getenv('DB_NAME')?:'uefbms').';charset=utf8mb4',getenv('DB_USER')?:'root',getenv('DB_PASS')?:'',
 [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+00:00'");
$db->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$uid=(int)($_SESSION['uid']??0);
$user=one('SELECT * FROM users WHERE user_id=? AND is_active=1',$uid);
if($user&&($_SESSION['stamp']??null)!==accountStamp($user))$user=false;
$role=$user?array_search($user['role'],ROLES,true):-1;
$page=getv('p')?:($user?'home':'login');
$id=array_key_exists('id',$_GET)?number('id',$_GET):0;
$post=$_SERVER['REQUEST_METHOD']==='POST';
$action=val('action');
$error=$bad='';
if($page==='unread'){
    guard($user&&!$post);
    header('Content-Type: application/json');
    echo json_encode(['count'=>unreadCount(),'uid'=>$uid]);
    exit;
}
$flash=$_SESSION['flash']??'';
if($page!=='lookup')unset($_SESSION['flash']);
$guest=in_array($page,['login','register','verify','forgot','reset'],true);
if(($_SESSION['codes_until']??0)<time())unset($_SESSION['codes'],$_SESSION['codes_until']);
if(!$user){
    unset($_SESSION['uid']);
    if(!$guest||($post&&$action!==$page))go('p=login','Please sign in to continue.');
    if($page==='verify'&&($_SESSION['challenge']['expires']??0)<time())go('p=login','Please sign in again.');
}elseif($guest)go('p=home');
if($user&&isset($_SESSION['setup'])&&$_SESSION['setup']['expires']<time()){
    unset($_SESSION['setup']);
    if($page==='profile')go('p=profile','Setup expired. Enter your password to generate a new QR code.');
}
$nav=['home'=>['Dashboard','layout-dashboard']];
if(in_array($role,[1,2]))$nav['queue']=[$role===1?'Proposal queue':'Facility queue','inbox'];
$nav['list']=[['My requests','Review records','Review records','All requests'][$role]??'Requests','files'];
$nav+=['availability'=>['Availability','calendar-search'],'schedule'=>['Schedule','calendar-days']];
$nav['notifications']=['Notifications','bell'];
$nav['profile']=['Profile & security','user-round'];
if($role===3)$nav+=['users'=>['Users','users'],'facilities'=>['Facilities','building-2']];
guard($guest||isset($nav[$page])||in_array($page,['lookup','detail'])||($role===0&&$page==='form'));
if($page==='lookup'){
    guard(!$post);
    header('Content-Type: application/json');
    try{
        [$day,$a,$b]=intervalData($_GET);
        $room=one('SELECT * FROM facilities WHERE facility_id=?',number('facility_id',$_GET));
        if($id)guard($role===0&&stage(details($id))<3);
        slot($room,['event_date'=>$day,'start_time'=>$a,'end_time'=>$b,'expected_attendance'=>getv('expected_attendance')!==''?number('expected_attendance',$_GET):0],$id);
        echo json_encode(['ok'=>true,'message'=>'Available · '.$room['capacity'].' seats']);
    }catch(Problem $e){echo json_encode(['ok'=>false,'message'=>$e->getMessage(),'field'=>$e->field]);}
    exit;
}
if($post){
    guard(hash_equals($csrf,val('csrf')));
    try{
        if(!$user)guestAction($action);
        if($action==='logout'){session_destroy();go('p=login');}
        if($page==='notifications'){
            guard(in_array($action,['read','open','read_all'],true));
            $history=number('history_id');
            $condition=$action==='read_all'?'history_id<=?':'history_id=?';
            q("UPDATE notifications SET read_at=NOW() WHERE user_id=? AND recipient_role=? AND read_at IS NULL AND $condition",
                $uid,$user['role'],$history);
            if($action==='open'){
                $target=one('SELECT r.request_id FROM notifications n JOIN approval_history h USING(history_id)
                    JOIN event_requests r ON r.request_id=h.request_id WHERE n.user_id=? AND n.recipient_role=? AND n.history_id=? AND '.scope(),
                    $uid,$user['role'],$history);
                if($target)go('p=detail&id='.$target['request_id'].'&back=p%3Dnotifications');
            }
            go('p=notifications&offset='.max(0,(int)getv('offset')));
        }
        if($page==='profile')profileAction($action,$user);
        if(in_array($page,['users','facilities'])&&$action==='manage'){
            $saved=manage($page,$id);
            go("p=$page&saved=$saved",'Changes saved.');
        }
        guard(($page==='form'&&$action==='save')||($page==='detail'&&$id&&$action!=='save'));
        guard($id||in_array(val('version'),['','0'],true));
        $saved=booking($action,$id);
        go('p=detail&id='.$saved.'&back='.rawurlencode(getv('back')),'Request saved.');
    }catch(Problem $e){
        if($e->getCode()===403)throw $e;
        $error=$e->getMessage();$bad=$e->field;
        if($error===STALE)go("p=detail&id=$id",STALE);
    }catch(PDOException $e){
        error_log('UEFBMS write failed '.$e->getCode());
        $error='Could not complete this action. Please try again.';
    }
}
$r=null;
if($page==='detail'||($page==='form'&&$id)){
    try{$r=details($id);}catch(Problem $e){if($flash===STALE)denial(409,STALE);throw $e;}
    if($page==='form')guard(stage($r)<3);
}
$rooms=q('SELECT * FROM facilities ORDER BY facility_name,facility_id')->fetchAll();
if(in_array($page,['list','queue','schedule'],true)){
    $statuses=match($page){
        'schedule'=>[],
        'queue'=>$role===1?array_slice(STATES,0,2):[STATES[2]],
        default=>STATES
    };
    $allowedRooms=array_map('strval',array_column($rooms,'facility_id'));
    foreach(['q','event_date','facility_id','status'] as $key){
        if(!array_key_exists($key,$_GET))continue;
        $value=getv($key);
        $valid=is_string($_GET[$key])&&mb_check_encoding($_GET[$key],'UTF-8')&&($value===''||match($key){
            'q'=>mb_strlen($value)<=160&&!preg_match('/\p{Cc}/u',$value),
            'event_date'=>validDay($value),
            'facility_id'=>in_array($value,$allowedRooms,true),
            'status'=>in_array($value,$statuses,true)
        });
        if(!$valid){
            $error=match($key){
                'q'=>'Enter a title of up to 160 characters.',
                'event_date'=>'Choose a valid event date.',
                'facility_id'=>'Choose a listed facility.',
                'status'=>'Choose an available status.'
            };
            $bad=$key;
            break;
        }
    }
}
$title=$nav[$page][0]??match($page){'forgot'=>'Forgot password','reset'=>'Reset password','register'=>'Create account','verify'=>'Verify sign-in','detail'=>'Request details','form'=>$id?'Edit request':'New request',default=>'Sign in'};
parse_str(substr(getv('back'),0,4096),$back);
$back=array_filter(array_intersect_key($back,array_flip(['p','status','q','event_date','facility_id','offset'])),'is_string');
if(!in_array($back['p']??'',['queue','list','home','notifications'],true)||!isset($nav[$back['p']]))$back=['p'=>'list'];
$backUrl=url($back);
require __DIR__.'/../view.php';
