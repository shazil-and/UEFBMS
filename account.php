<?php
use PragmaRX\Google2FA\Google2FA;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Common\ErrorCorrectionLevel;

spl_autoload_register(function($class){
    foreach([
        'PragmaRX\\Google2FA\\'=>'pragmarx/google2fa',
        'ParagonIE\\ConstantTime\\'=>'paragonie/constant_time_encoding',
        'BaconQrCode\\'=>'bacon/bacon-qr-code',
        'DASPRiD\\Enum\\'=>'dasprid/enum'
    ] as $prefix=>$package){
        if(str_starts_with($class,$prefix)){
            require __DIR__."/vendor/$package/src/".str_replace('\\','/',substr($class,strlen($prefix))).'.php';
            return;
        }
    }
});

function accountStamp($u){
    return hash('sha256',serialize([$u['user_id'],$u['password_hash'],$u['totp_secret'],$u['role']]));
}
function startAccountSession($u,$page='home',$message=''){
    session_regenerate_id(true);
    $_SESSION=['uid'=>$u['user_id'],'stamp'=>accountStamp($u)];
    go("p=$page",$message);
}
function accountKey(){
    $path=getenv('UEFBMS_KEY_FILE')?:dirname(__DIR__,2).'/uefbms.key';
    $key=is_readable($path)?file_get_contents($path):false;
    check(is_string($key)&&strlen($key)===32,'Authenticator key unavailable. Contact the administrator.');
    return $key;
}
function sealSecret($secret,$id){
    $iv=random_bytes(12);
    $data=openssl_encrypt($secret,'aes-256-gcm',accountKey(),OPENSSL_RAW_DATA,$iv,$tag,(string)$id);
    check($data!==false,'Could not save the authenticator.');
    return base64_encode($iv.$tag.$data);
}
function openSecret($u){
    $data=base64_decode($u['totp_secret']);
    $secret=openssl_decrypt(substr($data,28),'aes-256-gcm',accountKey(),OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16),(string)$u['user_id']);
    check($secret!==false,'Authenticator unavailable. Contact the administrator.');
    return $secret;
}
function qrImage($email,$secret){
    $uri=(new Google2FA)->getQRCodeUrl('UEFBMS',$email,$secret);
    $matrix=Encoder::encode($uri,ErrorCorrectionLevel::M())->getMatrix();
    $n=$matrix->getWidth();
    $size=$n+8;
    $path='';
    for($y=0;$y<$n;$y++)for($x=0;$x<$n;$x++){
        if($matrix->get($x,$y))$path.="M$x $y".'h1v1h-1z';
    }
    return '<svg class="setup-qr" role="img" aria-label="Authenticator setup QR code" viewBox="-4 -4 '.$size.' '.$size.'" shape-rendering="crispEdges"><path fill="black" d="'.$path.'"/></svg>';
}
function matchesPassword($u,$field){
    $pw=$_POST[$field]??null;
    return is_string($pw)&&strlen($pw)<=72&&!str_contains($pw,"\0")&&password_verify($pw,$u['password_hash']);
}
function newPassword(){
    $pw=$_POST['password']??'';
    validatePassword($pw);
    check($pw===($_POST['confirm_password']??null),'Passwords do not match.','confirm_password');
    return password_hash($pw,PASSWORD_DEFAULT);
}
function saveIdentity($u=null){
    $args=[field('full_name'),emailField('email'),field('department')];
    try{
        if($u){
            q('UPDATE users SET full_name=?,email=?,department=? WHERE user_id=? AND password_hash=? AND is_active=1',...array_merge($args,[$u['user_id'],$u['password_hash']]));
        }else{
            $args[]=newPassword();
            q("INSERT INTO users(full_name,email,department,password_hash,role) VALUES(?,?,?,?,'Requester')",...$args);
        }
    }catch(PDOException $e){
        if(($e->errorInfo[1]??0)==1062)throw new Problem('Email already in use.','email');
        throw $e;
    }
}

// Consume a step atomically, even if two sessions present the same code.
function verifyAuthenticator($u,$secret=null){
    $id=$u['user_id'];
    check($u['totp_retry']<=time(),'Too many attempts. Try again in one minute.','code');
    $code=val('code');
    if($secret===null&&strlen($code)>6&&consumeBackup($u,$code))return true;
    $step=preg_match('/^[0-9]{6}$/D',$code)
        ?(new Google2FA)->verifyKeyNewer($secret??openSecret($u),$code,(int)$u['totp_step'],1):false;
    if(!$step){
        q('UPDATE users SET totp_retry=IF(totp_failures>=4,?,0),totp_failures=MOD(totp_failures+1,5) WHERE user_id=? AND totp_retry<=?',time()+60,$id,time());
        throw new Problem('Invalid or already used code. Please try a fresh code.','code');
    }
    $saved=q('UPDATE users SET totp_step=?,totp_failures=0,totp_retry=0 WHERE user_id=? AND totp_step<? AND totp_retry<=? AND totp_secret<=>? AND password_hash=? AND is_active=1',
        $step,$id,$step,time(),$u['totp_secret'],$u['password_hash']);
    check($saved->rowCount()===1,'Please try the next code from your app.','code');
    return false;
}
function guestAction($action){
    if($action==='forgot')requestReset();
    if($action==='reset')resetPassword();
    if($action==='register'){
        saveIdentity();
        go('p=login','Account created. Sign in to continue.');
    }
    if($action==='verify'){
        $pending=$_SESSION['challenge'];
        $u=one('SELECT * FROM users WHERE user_id=? AND is_active=1',$pending['id']);
        if(!$u||accountStamp($u)!==$pending['stamp'])go('p=login','Please sign in again.');
        if(verifyAuthenticator($u))startAccountSession($u,'profile','Backup code used. Check how many codes you have left.');
        startAccountSession($u);
    }
    guard($action==='login');
    unset($_SESSION['challenge']);
    $u=one('SELECT * FROM users WHERE email=? AND is_active=1',val('email'));
    check($u&&matchesPassword($u,'password'),'Email or password is incorrect.','email');
    if($u['totp_secret']){
        session_regenerate_id(true);
        $_SESSION=['challenge'=>['id'=>$u['user_id'],'stamp'=>accountStamp($u),'expires'=>time()+300]];
        go('p=verify');
    }
    startAccountSession($u);
}

function profileAction($action,$u){
    $id=$u['user_id'];
    if($action==='cancel_setup'){
        unset($_SESSION['setup']);
        go('p=profile');
    }
    if($action==='enable'){
        guard(!$u['totp_secret']&&isset($_SESSION['setup']));
        $secret=$_SESSION['setup']['secret'];
        $encrypted=sealSecret($secret,$id);
        verifyAuthenticator($u,$secret);
        $u['totp_secret']=$encrypted;
        issueBackupCodes($u,true);
    }
    $field=match($action){
        'profile'=>'profile_password','password'=>'current_password',
        'setup','disable','regenerate'=>'security_password',default=>throw new Problem('Access denied.','',403)
    };
    check(matchesPassword($u,$field),'Current password is incorrect.',$field);
    if($action==='profile'){
        saveIdentity($u);
        go('p=profile','Profile updated.');
    }
    if($action==='password'){
        $hash=newPassword();
        check(!matchesPassword($u,'password'),'Choose a different password.','password');
        guard(q('UPDATE users SET password_hash=? WHERE user_id=? AND password_hash=?',$hash,$id,$u['password_hash'])->rowCount()===1);
        $u['password_hash']=$hash;
        startAccountSession($u,'profile','Password changed.');
    }
    if($action==='setup'){
        guard(!$u['totp_secret']);
        accountKey();
        $_SESSION['setup']=['secret'=>(new Google2FA)->generateSecretKey(32),'expires'=>time()+600];
        go('p=profile&setup=1#authenticator');
    }
    guard((bool)$u['totp_secret']);
    verifyAuthenticator($u);
    if($action==='regenerate')issueBackupCodes($u);
    guard(q('UPDATE users SET totp_secret=NULL,totp_step=0,backup_hashes=NULL WHERE user_id=? AND totp_secret=? AND password_hash=?',$id,$u['totp_secret'],$u['password_hash'])->rowCount()===1);
    $u['totp_secret']=null;
    startAccountSession($u,'profile','Two-factor authentication disabled.');
}
