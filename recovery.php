<?php
function recoveryCode($bytes){
    return implode('-',str_split(strtoupper(bin2hex(random_bytes($bytes))),4));
}
function recoveryDigest($code){
    return hash('sha256',strtoupper(str_replace(['-',' '],'',$code)));
}
function resetDigest($u,$code){
    return hash('sha256',$u['password_hash']."\0".$u['email']."\0".recoveryDigest($code));
}
function localResetOutbox(){
    return !getenv('UEFBMS_MAIL_FROM')&&
        in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)&&
        strcasecmp(str_replace('\\','/',__DIR__),'D:/xampp/htdocs/UEFBMS')===0;
}
function sendReset($u,$code){
    $body="Your UEFBMS password reset code is\r\n\r\n$code\r\n\r\n".
        "Enter it on the Reset password page within 15 minutes. If you did not request this, ignore this message.";
    $from=getenv('UEFBMS_MAIL_FROM');
    if($from&&filter_var($from,FILTER_VALIDATE_EMAIL)){
        return mail($u['email'],'UEFBMS password reset',$body,['From'=>$from]);
    }
    // Local XAMPP development only. Never expose messages via a web route.
    if(!localResetOutbox())return false;
    $dir='D:/xampp/uefbms-outbox';
    if(!is_dir($dir)&&!mkdir($dir,0700))return false;
    return file_put_contents($dir.'/reset-'.$u['user_id'].'.txt',"To: ".$u['email']."\r\n".$body,LOCK_EX)!==false;
}
function requestReset(){
    $email=emailField('email');
    $u=one('SELECT * FROM users WHERE email=? AND is_active=1',$email);
    if($u){
        $code=recoveryCode(16);
        $hash=resetDigest($u,$code);
        $saved=q('UPDATE users SET reset_hash=?,reset_expires=? WHERE user_id=? AND password_hash=? AND email=? AND reset_expires<=?',
            $hash,time()+900,$u['user_id'],$u['password_hash'],$u['email'],time()+840);
        if($saved->rowCount()===1&&!sendReset($u,$code)){
            q('UPDATE users SET reset_hash=NULL,reset_expires=0 WHERE user_id=? AND reset_hash=?',$u['user_id'],$hash);
            error_log('UEFBMS password reset delivery failed. Check mail configuration.');
        }
    }
    $_SESSION['reset_email']=$email;
    go('p=reset',localResetOutbox()
        ?'Local testing only. Check D:/xampp/uefbms-outbox for the reset code. Allow a minute before requesting another.'
        :'If your account is active, check your email for a reset code. Allow a minute before requesting another.');
}
function resetPassword(){
    $u=one('SELECT * FROM users WHERE email=? AND is_active=1',emailField('email'));
    $message='Invalid or expired reset code. Request a new code.';
    check($u&&$u['reset_expires']>time()&&$u['reset_hash']&&hash_equals($u['reset_hash'],resetDigest($u,field('reset_code',64))),$message,'reset_code');
    $hash=newPassword();
    check(!matchesPassword($u,'password'),'Choose a different password.','password');
    $saved=q('UPDATE users SET password_hash=?,reset_hash=NULL,reset_expires=0 WHERE user_id=? AND reset_hash=? AND reset_expires>? AND password_hash=? AND email=? AND is_active=1',
        $hash,$u['user_id'],$u['reset_hash'],time(),$u['password_hash'],$u['email']);
    check($saved->rowCount()===1,$message,'reset_code');
    session_regenerate_id(true);
    $_SESSION=[];
    go('p=login','Password reset. Sign in with your new password.');
}
function issueBackupCodes($u,$enrolling=false){
    $codes=[];
    for($i=0;$i<10;$i++)$codes[]=recoveryCode(10);
    $hashes=json_encode(array_map('recoveryDigest',$codes));
    $result=q('UPDATE users SET totp_secret=?,backup_hashes=? WHERE user_id=? AND password_hash=? AND totp_secret<=>? AND is_active=1',
        $u['totp_secret'],$hashes,$u['user_id'],$u['password_hash'],$enrolling?null:$u['totp_secret']);
    guard($result->rowCount()===1);
    session_regenerate_id(true);
    $_SESSION=['uid'=>$u['user_id'],'stamp'=>accountStamp($u),'codes'=>$codes,'codes_until'=>time()+120];
    go('p=profile&codes=1',$enrolling?'Two-factor authentication enabled.':'Backup codes replaced.');
}
function backupHashes($u){
    return json_decode($u['backup_hashes']??'[]',true,512,JSON_THROW_ON_ERROR);
}
function consumeBackup($u,$code){
    $hashes=backupHashes($u);
    $index=array_search(recoveryDigest($code),$hashes,true);
    if($index===false)return false;
    unset($hashes[$index]);
    $result=q('UPDATE users SET backup_hashes=?,totp_failures=0,totp_retry=0 WHERE user_id=? AND backup_hashes=? AND totp_secret=? AND password_hash=? AND is_active=1 AND totp_retry<=?',
        json_encode(array_values($hashes)),$u['user_id'],$u['backup_hashes'],$u['totp_secret'],$u['password_hash'],time());
    return $result->rowCount()===1;
}
