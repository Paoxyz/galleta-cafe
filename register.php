<?php require 'includes/layout.php';
if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
 $n=trim($_POST['name']); $em=filter_var(trim($_POST['email']),FILTER_VALIDATE_EMAIL); $pw=$_POST['password'];
 if(!$n||!$em||strlen($pw)<6) flash('Enter a name, valid email and a password of 6+ characters.','err');
 else try{ db()->prepare("INSERT INTO users(name,email,phone,password,role) VALUES(?,?,?,?, 'customer')")->execute([$n,$em,trim($_POST['phone']),password_hash($pw,PASSWORD_DEFAULT)]); flash('Account created. Please login.'); go('login.php'); }
 catch(PDOException $x){ flash('That email is already registered.','err'); } }
head('Register'); ?>
<form method="post" data-overlay-title="Baking your account!" data-overlay-sub="Setting up your Galleta Café profile…" data-overlay-mood="signup" data-overlay-delay="750" class="<?=card('max-w-sm mx-auto p-6 sm:p-7 space-y-3.5 text-center')?>">
  <div class="-mt-2"><?=cafe_mascot_svg('signup',112)?></div>
  <div>
    <h1 class="font-display text-2xl font-semibold">Create account</h1>
    <p class="text-xs text-mute mt-1">Join us for easy ordering & order tracking</p>
  </div>
  <?=csrf()?>
  <input class="<?=INP?>" name="name" placeholder="Full name" required>
  <input class="<?=INP?>" name="email" type="email" placeholder="Email" required>
  <input class="<?=INP?>" name="phone" placeholder="Phone (optional)">
  <input class="<?=INP?>" name="password" type="password" minlength="6" placeholder="Password (6+ chars)" required>
  <button class="<?=BTN?> w-full">Create account</button>
  <p class="text-sm text-mute pt-1">Already have one? <a class="underline hover:text-ink" href="login.php">Login</a></p>
</form>
<?php foot();
