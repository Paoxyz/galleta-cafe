<?php require 'includes/layout.php';
$devLink=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL);
  if(!$email){
    flash('Please enter a valid email address.','err');
  } else {
    $d=db();
    $s=$d->prepare('SELECT id,email FROM users WHERE email=? AND active=1 LIMIT 1');
    $s->execute([$email]);
    $u=$s->fetch();
    if($u){
      $rawToken=bin2hex(random_bytes(24));
      $hash=hash('sha256',$rawToken);
      $expires=date('Y-m-d H:i:s',time()+1800);
      $d->prepare('INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(?,?,?)')->execute([$u['id'],$hash,$expires]);
      if(APP_ENV==='local'){
        $devLink=BASE.'/reset-password.php?token='.rawurlencode($rawToken);
      } else {
        $resetUrl=absolute_app_url('/reset-password.php?token='.rawurlencode($rawToken));
        try{
          send_password_reset_email((string)$u['email'],$resetUrl);
        }catch(Throwable $e){
          error_log('Password reset email delivery failed: '.$e->getMessage());
        }
      }
    }
    flash('If an active account exists for that email, password reset instructions will be sent. Check your inbox or contact café support if no email arrives.');
  }
}
head('Forgot Password'); ?>
<div class="<?=card('max-w-md mx-auto p-6 space-y-4')?>">
  <div>
    <h1 class="text-xl font-semibold">Reset your password</h1>
    <p class="text-sm text-mute mt-1">Enter your account email to receive a secure reset link.</p>
  </div>
  <form method="post" class="space-y-3">
    <?=csrf()?>
    <input class="<?=INP?>" name="email" type="email" placeholder="you@example.com" required>
    <button class="<?=BTN?> w-full">Send reset link</button>
  </form>
  <?php if($devLink): ?>
  <div class="rounded-2xl bg-soft p-3 text-xs leading-5">
    <b>Local development reset link</b>:
    <div class="mt-2"><a class="font-semibold text-[#C978A1] underline break-all" href="<?=e($devLink)?>">Open password reset page →</a></div>
  </div>
  <?php endif ?>
  <p class="text-sm text-mute"><a class="underline" href="login.php">← Back to login</a></p>
</div>
<?php foot();
