<?php require 'includes/layout.php';
require_role(['customer','server','admin']);
$u=user();
$d=db();
$s=$d->prepare('SELECT id,name,email,phone,role,password,created_at FROM users WHERE id=? LIMIT 1');
$s->execute([$u['id']]);
$me=$s->fetch();
if(!$me) go('login.php');

if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $act=$_POST['act']??'profile';
  if($act==='profile'){
    $name=trim((string)($_POST['name']??''));
    $phone=trim((string)($_POST['phone']??''));
    if(!$name){
      flash('Name is required.','err');
    } else {
      $d->prepare('UPDATE users SET name=?, phone=? WHERE id=?')->execute([$name,$phone,$me['id']]);
      $_SESSION['user']['name']=$name;
      log_act('profile updated');
      flash('Profile updated.');
    }
    go('profile.php');
  }
  if($act==='password'){
    $cur=(string)($_POST['current_password']??'');
    $new=(string)($_POST['new_password']??'');
    $conf=(string)($_POST['confirm_password']??'');
    if(!password_verify($cur,$me['password'])){
      flash('Current password is incorrect.','err');
    } elseif(strlen($new)<6){
      flash('New password must be at least 6 characters.','err');
    } elseif($new!==$conf){
      flash('New passwords do not match.','err');
    } else {
      $d->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$me['id']]);
      log_act('password changed');
      flash('Password updated.');
    }
    go('profile.php');
  }
}

head('My Profile'); ?>
<div class="mx-auto max-w-2xl space-y-5">
  <div>
    <p class="text-xs font-semibold uppercase tracking-[.2em] text-mute">Account settings</p>
    <h1 class="text-2xl font-semibold mt-1">My profile</h1>
    <p class="text-sm text-mute mt-1"><?=e($me['email'])?> · <?=ucfirst(e($me['role']))?></p>
  </div>

  <form method="post" class="<?=card('p-5 space-y-3')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="profile">
    <h2 class="font-semibold">Personal details</h2>
    <label class="block text-sm">Full name<input class="<?=INP?> mt-1" name="name" value="<?=e($me['name'])?>" required></label>
    <label class="block text-sm">Phone<input class="<?=INP?> mt-1" name="phone" value="<?=e($me['phone']??'')?>" placeholder="09xx xxx xxxx"></label>
    <button class="<?=BTN?>">Save changes</button>
  </form>

  <form method="post" class="<?=card('p-5 space-y-3')?>">
    <?=csrf()?>
    <input type="hidden" name="act" value="password">
    <h2 class="font-semibold">Change password</h2>
    <label class="block text-sm">Current password<input class="<?=INP?> mt-1" type="password" name="current_password" required></label>
    <label class="block text-sm">New password <span class="text-mute">(6+ characters)</span><input class="<?=INP?> mt-1" type="password" name="new_password" minlength="6" required></label>
    <label class="block text-sm">Confirm new password<input class="<?=INP?> mt-1" type="password" name="confirm_password" minlength="6" required></label>
    <button class="<?=BTN?>">Update password</button>
  </form>
</div>
<?php foot();
