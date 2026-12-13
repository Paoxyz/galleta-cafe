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
<form id="login-form" method="post" data-overlay-title="Welcome back!" data-overlay-sub="Brewing your café session…" data-overlay-mood="happy" data-overlay-delay="650" class="<?=card('max-w-sm mx-auto p-6 sm:p-7 space-y-3.5 text-center')?>">
  <div class="-mt-2"><?=cafe_mascot_svg('login',112,'login-mascot')?></div>
  <div>
    <h1 class="font-display text-2xl font-semibold">Welcome back</h1>
    <p class="text-xs text-mute mt-1">Sign in for your next favorite cup</p>
  </div>
  <?=csrf()?>
  <input id="login-email" class="<?=INP?>" name="email" type="email" maxlength="254" value="<?=e($_POST['email']??'')?>" placeholder="Email" autocomplete="username" required>
  <div id="recent-accounts" class="hidden text-left">
    <div class="mb-2 flex items-center justify-between gap-2 text-xs text-mute">
      <span>Recent usernames on this device</span>
      <button id="clear-recent-accounts" type="button" class="underline hover:text-ink">Clear</button>
    </div>
    <div id="recent-account-buttons" class="flex flex-wrap gap-2"></div>
    <p class="mt-2 text-[11px] text-mute">Passwords are never saved here.</p>
  </div>
  <input id="login-password" class="<?=INP?>" name="password" type="password" placeholder="Password" required>
  <button class="<?=BTN?> w-full">Login</button>
  <div class="flex items-center justify-between text-sm text-mute pt-1">
    <a class="underline hover:text-ink" href="forgot-password.php">Forgot password?</a>
    <a class="underline hover:text-ink" href="register.php">Create account</a>
  </div>
</form>
<script>
(function(){
  var form=document.getElementById('login-form');
  var email=document.getElementById('login-email');
  var recentPanel=document.getElementById('recent-accounts');
  var recentButtons=document.getElementById('recent-account-buttons');
  var storageKey='galleta_recent_usernames';
  function readRecent(){
    try {
      var value=JSON.parse(localStorage.getItem(storageKey)||'[]');
      return Array.isArray(value)?value.filter(function(item){return typeof item==='string'&&item.trim()!=='';}).slice(0,5):[];
    } catch(e) {
      return [];
    }
  }
  function renderRecent(){
    if(!recentPanel||!recentButtons) return;
    var accounts=readRecent();
    recentButtons.textContent='';
    accounts.forEach(function(account){
      var button=document.createElement('button');
      button.type='button';
      button.className='max-w-full truncate rounded-full border border-line bg-white px-3 py-1.5 text-xs font-medium text-ink transition hover:border-brand hover:bg-soft';
      button.textContent=account;
      button.addEventListener('click',function(){
        email.value=account;
        document.getElementById('login-password').focus();
      });
      recentButtons.appendChild(button);
    });
    recentPanel.classList.toggle('hidden',accounts.length===0);
  }
  if(form&&email){
    form.addEventListener('submit',function(){
      var username=email.value.trim();
      if(!username) return;
      var accounts=readRecent().filter(function(account){return account.toLowerCase()!==username.toLowerCase();});
      accounts.unshift(username);
      try { localStorage.setItem(storageKey,JSON.stringify(accounts.slice(0,5))); } catch(e) {}
    });
  }
  var clearRecent=document.getElementById('clear-recent-accounts');
  if(clearRecent){
    clearRecent.addEventListener('click',function(){
      try { localStorage.removeItem(storageKey); } catch(e) {}
      renderRecent();
    });
  }
  renderRecent();
  var pw=document.getElementById('login-password'), mascot=document.getElementById('login-mascot');
  if(pw && mascot){
    pw.addEventListener('focus',function(){ mascot.classList.add('is-hiding-eyes'); });
    pw.addEventListener('blur',function(){ mascot.classList.remove('is-hiding-eyes'); });
  }
})();
</script>
<?php foot();
