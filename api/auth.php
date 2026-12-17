<?php
require_once __DIR__ . '/_bootstrap.php';
$method = api_require_methods(['GET', 'POST']);

if ($method === 'GET') {
  $u = user();
  if (!$u) {
    api_json(['ok' => true, 'authenticated' => false, 'user' => null]);
  }
  $pts = user_points((int)$u['id']);
  api_json([
    'ok' => true,
    'authenticated' => true,
    'user' => [
      'id' => (int)$u['id'],
      'name' => $u['name'],
      'role' => $u['role'],
      'loyalty_points' => $pts,
    ],
  ]);
}

$body = api_body();
$action = strtolower(trim((string)($body['action'] ?? 'login')));

if ($action === 'logout') {
  if (user()) log_act('api logout');
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
  }
  session_destroy();
  api_json(['ok' => true, 'authenticated' => false, 'message' => 'Signed out.']);
}

$email = trim((string)($body['email'] ?? ''));
$password = (string)($body['password'] ?? '');
if ($email === '' || $password === '') {
  api_error('Email and password are required.', 422);
}
if (is_login_rate_limited($email)) {
  api_error('Too many failed login attempts. Please try again in 5 minutes.', 429);
}

$stmt = db()->prepare('SELECT id, name, email, role, password, loyalty_points, active FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$u = $stmt->fetch();

if (!$u || !$u['active'] || !password_verify($password, $u['password'])) {
  record_login_failure($email);
  api_error('Invalid credentials or inactive account.', 401);
}

clear_login_failures($email);
session_regenerate_id(true);
$_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role']];
log_act('api login');

api_json([
  'ok' => true,
  'authenticated' => true,
  'user' => [
    'id' => (int)$u['id'],
    'name' => $u['name'],
    'email' => $u['email'],
    'role' => $u['role'],
    'loyalty_points' => (int)$u['loyalty_points'],
  ],
]);
