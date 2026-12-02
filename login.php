<?php require 'includes/layout.php';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $email=trim((string)($_POST['email']??''));
  $pw=(string)($_POST['password']??'');
  if(is_login_rate_limited($email)){
    flash('Too many failed login attempts. Please wait 5 minutes and try again.','err');
  } else {
    $s=db()->prepare('SELECT * FROM users WHERE email=? LIMIT 1');
    $s->execute([$email]);
    $u=$s->fetch();
    if($u && $u['active'] && password_verify($pw,$u['password'])){
      clear_login_failures($email);
      session_regenerate_id(true);
      $_SESSION['user']=['id'=>$u['id'],'name'=>$u['name'],'role'=>$u['role']];
      log_act('login');
      go($u['role']==='admin'?'admin/dashboard.php':($u['role']==='server'?'server/board.php':'menu.php'));
    }
    record_login_failure($email);
    flash('Invalid credentials or inactive account.','err');
  }
}
head('Login'); ?>
<form method="post" data-overlay-title="Welcome back!" data-overlay-sub="Brewing your café session…" data-overlay-mood="happy" data-overlay-delay="650" class="<?=card('max-w-sm mx-auto p-6 sm:p-7 space-y-3.5 text-center')?>">
  <div class="-mt-2"><?=cafe_mascot_svg('login',112,'login-mascot')?></div>
  <div>
    <h1 class="font-display text-2xl font-semibold">Welcome back</h1>
    <p class="text-xs text-mute mt-1">Sign in for your next favorite cup</p>
  </div>
  <?=csrf()?>
  <input class="<?=INP?>" name="email" type="email" value="<?=e($_POST['email']??'')?>" placeholder="Email" required>
  <input id="login-password" class="<?=INP?>" name="password" type="password" placeholder="Password" required>
  <button class="<?=BTN?> w-full">Login</button>
  <div class="flex items-center justify-between text-sm text-mute pt-1">
    <a class="underline hover:text-ink" href="forgot-password.php">Forgot password?</a>
    <a class="underline hover:text-ink" href="register.php">Create account</a>
  </div>
</form>
<script>
(function(){
  var pw=document.getElementById('login-password'), mascot=document.getElementById('login-mascot');
  if(pw && mascot){
    pw.addEventListener('focus',function(){ mascot.classList.add('is-hiding-eyes'); });
    pw.addEventListener('blur',function(){ mascot.classList.remove('is-hiding-eyes'); });
  }
})();
</script>
<?php foot();
