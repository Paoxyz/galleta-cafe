<?php
require 'config/app.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){
  go('index.php');
}
check_csrf();
if(user()) log_act('logout');
$_SESSION=[];
if(ini_get('session.use_cookies')){
  $p=session_get_cookie_params();
  setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']);
}
session_destroy();
header('Location: '.BASE.'/login.php');
exit;
