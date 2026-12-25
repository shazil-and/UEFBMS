<?php
if(!$post||$action!=='profile')$values=$user;
$enabled=(bool)$user['totp_secret'];
$setup=$_SESSION['setup']??null;
?>
<div class="settings row g-4">
<?php if($enabled&&isset($_SESSION['codes'])&&getv('codes')==='1'): ?>
<div class=col-12><section class=panel>
<h2><?=icon('key-round')?>Save your backup codes</h2>
<p>Copy these codes to a secure place now. Each works once in place of your authenticator. You won’t see this list again.</p>
<div class=backup-list>
<?php foreach($_SESSION['codes'] as $code): ?><code><?=h($code)?></code><?php endforeach ?>
</div>
<a href="?p=profile" class="btn primary">I’ve saved my codes</a>
</section></div>
<?php unset($_SESSION['codes'],$_SESSION['codes_until']);endif ?>
<div class="col-xl-6">
<form method=post class=panel>
<h2><?=icon('user-round')?>Edit profile</h2>
<?php token();
input('full_name','Full name');
input('email','University email','email');
input('department','Department');
input('profile_password','Current password','password'); ?>
<button name=action value=profile class="btn primary">Save profile</button>
</form>
</div>
<div class="col-xl-6">
<form method=post class=panel>
<h2><?=icon('lock-keyhole')?>Change password</h2>
<?php token();
input('current_password','Current password','password');
input('password','New password (12+ characters)','password');
input('confirm_password','Confirm new password','password'); ?>
<p>Changing your password signs you out on other devices.</p>
<button name=action value=password class="btn primary">Change password</button>
</form>
</div>
<div class=col-12>
<section class=panel id=authenticator>
<h2><?=icon('shield-check')?>Two-factor authentication</h2>
<div class="row g-4">
<div class=col-md-6>
<?php if($setup): ?>
<p>Scan this QR code with Google Authenticator, Microsoft Authenticator or another authenticator app. Complete setup within 10 minutes.</p>
<?=qrImage($user['email'],$setup['secret'])?>
<details><summary>Can’t scan? Enter the setup key</summary><code><?=h($setup['secret'])?></code></details>
<?php elseif($enabled): ?>
<p><strong>Enabled.</strong> You have <?=count(backupHashes($user))?> unused backup codes.</p>
<p class=mt-3>Enter your password and a fresh code to generate ten backup codes or turn off 2FA. Generating a new set immediately invalidates all previous backup codes.</p>
<?php else: ?>
<p><strong>Off.</strong> Add a six-digit code to sign-in. Enter your current password to generate a QR code for your authenticator app.</p>
<?php endif ?>
</div>
<div class=col-md-6>
<form method=post><?php token() ?>
<?php if(!$setup)input('security_password','Current password','password');
if($enabled||$setup)input('code',$enabled?'Authenticator or backup code':'Six-digit authenticator code'); ?>
<?php if($enabled): ?><button class="btn primary" name=action value=regenerate>Generate backup codes</button><?php endif ?>
<button class="btn <?=$enabled?'secondary':'primary'?>" name=action value="<?=$setup?'enable':($enabled?'disable':'setup')?>"><?=$setup?'Verify and enable 2FA':($enabled?'Disable 2FA':'Generate QR code')?></button>
</form>
<?php if($setup): ?><form method=post class=mt-2><?php token() ?><button class=btn name=action value=cancel_setup>Cancel setup</button></form><?php endif ?>
</div></div></section>
</div></div>
