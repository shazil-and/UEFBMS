<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../service.php';
require __DIR__.'/../account.php';

foreach([-60,0,3600] as $offset){
    $start=time()+$offset;
    $booking=['status'=>'Approved','event_date'=>date('Y-m-d',$start),'start_time'=>date('H:i:s',$start)];
    if(canCancelBooking($booking)!==($offset>0))throw new RuntimeException('Incorrect cancellation cutoff');
}
foreach([['Rejected',42,true],['Rejected',null,false],['Cancelled',42,false],['Approved',null,false]] as [$status,$blocker,$allowed]){
    if(canWithdraw(['status'=>$status,'blocked_by'=>$blocker])!==$allowed)throw new RuntimeException('Incorrect withdrawal eligibility');
}

function rejects($key,$fn){
    try{$fn();}
    catch(Problem $e){
        if($e->field===$key)return;
        throw $e;
    }
    throw new RuntimeException("Invalid $key accepted");
}

foreach(['Short1!','missingupper1!','MISSINGLOWER1!','MissingNumber!','MissingSymbol1',
    'Pass1!'.str_repeat('é',34),"Invalid1!word\0",[]] as $pw)
    rejects('password',fn()=>validatePassword($pw));
validatePassword('Pass1!'.str_repeat('é',33));
$_POST=['password'=>'ExamplePass1!','confirm_password'=>'other'];
rejects('confirm_password',fn()=>newPassword());

$valid=['title'=>'Community day','description'=>"First line\nSecond line",'organizer'=>'Arts Club',
    'event_type'=>'Festival','event_date'=>'2096-02-29','start_time'=>'09:00','end_time'=>'10:00',
    'expected_attendance'=>'20','facility_id'=>'2','contact_email'=>'events@example.org'];
$_POST=$valid;
proposal();
foreach(array_keys($valid) as $key){
    $_POST=[$key=>'   ']+$valid;
    rejects($key,fn()=>proposal());
}
foreach(['title'=>str_repeat('x',161),'description'=>str_repeat('x',4001),'organizer'=>'!!!',
    'event_type'=>str_repeat('x',81),'event_date'=>'2095-02-29','start_time'=>'25:00','end_time'=>'08:59',
    'expected_attendance'=>'2e3','facility_id'=>'-1','contact_email'=>'missing@'] as $key=>$bad){
    $_POST=[$key=>$bad]+$valid;
    rejects($key,fn()=>proposal());
}
foreach(['department','facility_name','comment','location','full_name'] as $key){
    $_POST=[$key=>'###'];
    rejects($key,fn()=>field($key));
}
$_POST=['full_name'=>"Zoë O’Connor",'email'=>'no-domain','department'=>[]];
field('full_name');
rejects('email',fn()=>emailField('email'));
rejects('department',fn()=>field('department'));
foreach(['-1','0','3.14','2147483648','2e2'] as $bad)
    rejects('capacity',fn()=>number('capacity',['capacity'=>$bad]));
echo "Password, account, event, facility and review validation passed.\n";
