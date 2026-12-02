<?php require 'includes/layout.php';
$token=trim((string)($_GET['token']??$_POST['token']??''));
$d=db();
$reset=null;
if($token!==''){
  $s=$d->prepare('SELECT pr.*, u.email FROM password_resets pr JOIN users u ON u.id=pr.user_id WHERE pr.token_hash=? AND pr.used_at IS NULL AND pr.expires_at>=NOW() LIMIT 1');
  $s->execute([hash('sha256',$token)]);
  $reset=$s->fetch();
}

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $pw=(string)($_POST['password']??'');
  $conf=(string)($_POST['confirm_password']??'');
  if(!$reset){
    flash('That reset link is invalid or has expired.','err');
    go('forgot-password.php');
  } elseif(strlen($pw)<6){
    flash('Password must be at least 6 characters.','err');
  } elseif($pw!==$conf){
    flash('Passwords do not match.','err');
  } else {
    $d->beginTransaction();
    $d->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($pw,PASSWORD_DEFAULT),$reset['user_id']]);
    $d->prepare('UPDATE password_resets SET used_at=NOW() WHERE id=?')->execute([$reset['id']]);
    $d->commit();
    clear_login_failures($reset['email']);
    flash('Password has been reset. You can now log in.');
    go('login.php');
  }
}

head('Set New Password'); ?>
<div class="<?=card('max-w-md mx-auto p-6 space-y-4')?>">
  <h1 class="text-xl font-semibold">Choose a new password</h1>
  <?php if(!$reset): ?>
  <p class="text-sm text-red-700">This reset link is invalid or has expired.</p>
  <a class="<?=BTN?> inline-block" href="forgot-password.php">Request a new link</a>
  <?php else: ?>
  <form method="post" class="space-y-3">
    <?=csrf()?>
    <input type="hidden" name="token" value="<?=e($token)?>">
    <input class="<?=INP?>" name="password" type="password" minlength="6" placeholder="New password (6+ characters)" required>
    <input class="<?=INP?>" name="confirm_password" type="password" minlength="6" placeholder="Confirm new password" required>
    <button class="<?=BTN?> w-full">Save new password</button>
  </form>
  <?php endif ?>
</div>
<?php foot();
