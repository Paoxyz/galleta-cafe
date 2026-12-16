<?php
// Galleta Café – core config & helpers
date_default_timezone_set('Asia/Manila');

$__env = is_file(__DIR__.'/env.php') ? (array)require __DIR__.'/env.php' : [];
function env_cfg(string $key, $default = '') {
  global $__env;
  return $__env[$key] ?? $default;
}
define('BASE', (string)env_cfg('base', '/galleta-cafe'));
define('DB_HOST', (string)env_cfg('db_host', 'localhost'));
define('DB_NAME', (string)env_cfg('db_name', 'pink_cafe_db'));
define('DB_USER', (string)env_cfg('db_user', 'root'));
define('DB_PASS', (string)env_cfg('db_pass', ''));
define('APP_ENV', (string)env_cfg('env', 'local'));

if (session_status() === PHP_SESSION_NONE) {
  $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443);
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}

// Capture QR table parameter if provided in URL (e.g. menu.php?table=Table+5)
if (isset($_GET['table']) && trim((string)$_GET['table']) !== '') {
  $_SESSION['table_no'] = substr(trim((string)$_GET['table']), 0, 20);
}

// Clean fallback error page for web requests if DB/runtime crashes unexpectedly
if (PHP_SAPI !== 'cli') {
  set_exception_handler(function (Throwable $e): void {
    error_log('Galleta Cafe uncaught exception: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
    if (!headers_sent()) {
      http_response_code(500);
      header('Content-Type: text/html; charset=utf-8');
    }
    $detail = APP_ENV === 'local' ? '<p style="margin-top:12px;font-size:12px;color:#991B1B;background:#FEF2F2;padding:10px;border-radius:12px;word-break:break-word;">'.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8').'</p>' : '';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Service Unavailable · Galleta Café</title></head>'
      .'<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#FFF8FB;font-family:system-ui,-apple-system,sans-serif;color:#352B32;padding:24px;">'
      .'<div style="max-width:440px;width:100%;background:#fff;border:1px solid #F2D5E3;border-radius:24px;padding:32px;text-align:center;box-shadow:0 12px 32px rgba(110,62,87,.08);">'
      .'<div style="font-size:44px;margin-bottom:8px;">☕</div>'
      .'<h1 style="margin:0;font-size:22px;">We’ll be right back</h1>'
      .'<p style="margin:10px 0 0;font-size:14px;color:#82747D;line-height:1.6;">Our café system hit a temporary hiccup (the database may be restarting). Please refresh in a moment.</p>'
      .$detail
      .'<p style="margin:20px 0 0;"><a href="'.htmlspecialchars(BASE.'/index.php', ENT_QUOTES, 'UTF-8').'" style="display:inline-block;background:#EFA1C4;color:#352B32;text-decoration:none;font-weight:600;padding:10px 22px;border-radius:999px;">Try again</a></p>'
      .'</div></body></html>';
    exit;
  });
}

function db(): PDO {
  static $p;
  return $p ??= new PDO(
    'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
  );
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function currency_symbol(): string {
  $code = strtoupper(trim((string)setting('currency', 'PHP')));
  $map = ['PHP' => '₱', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'KRW' => '₩'];
  return $map[$code] ?? ($code ? $code.' ' : '₱');
}

function money($n): string { return currency_symbol().number_format((float)$n, 2); }

function go($p): void { header('Location: '.BASE.'/'.$p); exit; }

function csrf_token(): string {
  $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
  return $_SESSION['csrf'];
}

function csrf(): string { return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">'; }

function check_csrf(): void {
  $sent = (string)($_POST['csrf'] ?? '');
  $expected = (string)($_SESSION['csrf'] ?? '');
  if (!$expected || !hash_equals($expected, $sent)) {
    http_response_code(403);
    $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
      || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    if ($isAjax) {
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh and try again.']);
    } else {
      header('Content-Type: text/html; charset=utf-8');
      echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Session Expired · Galleta Café</title></head>'
        .'<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#FFF8FB;font-family:system-ui,-apple-system,sans-serif;color:#352B32;padding:24px;">'
        .'<div style="max-width:420px;width:100%;background:#fff;border:1px solid #F2D5E3;border-radius:24px;padding:28px;text-align:center;">'
        .'<div style="font-size:40px;margin-bottom:8px;">🔒</div>'
        .'<h1 style="margin:0;font-size:20px;">Session token expired</h1>'
        .'<p style="margin:10px 0 0;font-size:14px;color:#82747D;">Your form session expired or was invalid. Please go back, refresh the page, and try again.</p>'
        .'<p style="margin:18px 0 0;"><a href="javascript:history.back()" style="display:inline-block;background:#EFA1C4;color:#352B32;text-decoration:none;font-weight:600;padding:9px 20px;border-radius:999px;">Go back</a></p>'
        .'</div></body></html>';
    }
    exit;
  }
}

// One-time submission token to prevent double-submit duplicate orders on slow networks
function issue_submit_token(string $scope): string {
  $_SESSION['submit_tokens'][$scope] ??= [];
  $tok = bin2hex(random_bytes(16));
  $_SESSION['submit_tokens'][$scope][$tok] = time();
  if (count($_SESSION['submit_tokens'][$scope]) > 10) {
    array_shift($_SESSION['submit_tokens'][$scope]);
  }
  return $tok;
}

function consume_submit_token(string $scope, string $token): bool {
  if ($token === '' || empty($_SESSION['submit_tokens'][$scope][$token])) return false;
  unset($_SESSION['submit_tokens'][$scope][$token]);
  return true;
}

function user(): ?array { return $_SESSION['user'] ?? null; }

function require_role(array $roles): void {
  $u = user();
  if (!$u) go('login.php');
  if (!in_array($u['role'], $roles, true)) {
    http_response_code(403);
    die('Access denied.');
  }
}

function flash($m = null, $t = 'ok') {
  if ($m !== null) { $_SESSION['flash'] = [$m, $t]; return; }
  $f = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);
  return $f;
}

function setting($k, $d = '') {
  static $s;
  if ($s === null) {
    $s = db()->query('SELECT k,v FROM cafe_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
  }
  return $s[$k] ?? $d;
}

function log_act($a): void {
  $u = user();
  db()->prepare('INSERT INTO activity_logs(user_id,action) VALUES(?,?)')->execute([$u['id'] ?? null, substr((string)$a, 0, 255)]);
}

function cafe_photo($name): string {
  $photos = [
    'Spanish Latte' => 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=900&q=85',
    'Caramel Macchiato' => 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=900&q=85',
    'Iced Americano' => 'https://images.unsplash.com/photo-1517701604599-bb29b565090c?auto=format&fit=crop&w=900&q=85',
    'Cafe Latte' => 'https://images.unsplash.com/photo-1541167760496-1628856ab772?auto=format&fit=crop&w=900&q=85',
    'Vanilla Latte' => 'https://images.unsplash.com/photo-1570968915860-54d5c301fa9f?auto=format&fit=crop&w=900&q=85',
    'Cappuccino' => 'https://images.unsplash.com/photo-1572442388796-11668a67e53d?auto=format&fit=crop&w=900&q=85',
    'Matcha Latte' => 'https://images.unsplash.com/photo-1536256263959-770b48d82b0a?auto=format&fit=crop&w=900&q=85',
    'Strawberry Milk' => 'https://images.unsplash.com/photo-1553787499-6f9133860278?auto=format&fit=crop&w=900&q=85',
    'Chocolate Milk' => 'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=900&q=85',
    'Blueberry Soda' => 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=900&q=85',
    'Classic Milk Tea' => 'https://images.unsplash.com/photo-1558857563-b371033873b8?auto=format&fit=crop&w=900&q=85',
    'Wintermelon Milk Tea' => 'https://images.unsplash.com/photo-1525385133512-2f3bdd039054?auto=format&fit=crop&w=900&q=85',
    'Okinawa Milk Tea' => 'https://images.unsplash.com/photo-1558857563-b371033873b8?auto=format&fit=crop&w=900&q=85',
    'Brown Sugar Milk Tea' => 'https://images.unsplash.com/photo-1558857563-b371033873b8?auto=format&fit=crop&w=900&q=85',
    'Java Chip Frappe' => 'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=900&q=85',
    'Strawberry Frappe' => 'https://images.unsplash.com/photo-1551024709-8f23befc6f87?auto=format&fit=crop&w=900&q=85',
    'Cookies and Cream Frappe' => 'https://images.unsplash.com/photo-1579954115545-a95591f28bfc?auto=format&fit=crop&w=900&q=85',
    'Butter Croissant' => 'https://images.unsplash.com/photo-1555507036-ab1f4038808a?auto=format&fit=crop&w=900&q=85',
    'Chocolate Croissant' => 'https://images.unsplash.com/photo-1623334044303-241021148842?auto=format&fit=crop&w=900&q=85',
    'Cinnamon Roll' => 'https://images.unsplash.com/photo-1509365465985-25d11c17e812?auto=format&fit=crop&w=900&q=85',
    'Strawberry Cheesecake' => 'https://images.unsplash.com/photo-1565958011703-44f9829ba187?auto=format&fit=crop&w=900&q=85',
    'Chocolate Cake' => 'https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=900&q=85',
    'Blueberry Cheesecake' => 'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=900&q=85',
    'Chicken Alfredo' => 'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=900&q=85',
    'Carbonara' => 'https://images.unsplash.com/photo-1555949258-eb67b1ef0ceb?auto=format&fit=crop&w=900&q=85',
    'Chicken Sandwich' => 'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?auto=format&fit=crop&w=900&q=85',
    'French Fries' => 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=900&q=85',
    'Nachos' => 'https://images.unsplash.com/photo-1513456852971-30c0b8199d4d?auto=format&fit=crop&w=900&q=85',
    'Mozzarella Sticks' => 'https://images.unsplash.com/photo-1548340748-6d2b7d7da280?auto=format&fit=crop&w=900&q=85',
  ];
  return $photos[$name] ?? (BASE.'/assets/images/hero/hero-coffee.jpg');
}

function img(array $p, $class = 'w-full h-40 object-cover'): string {
  $name = (string)($p['name'] ?? $p['product_name'] ?? 'Café item');
  $localFallback = BASE.'/assets/images/hero/hero-coffee.jpg';
  if (!empty($p['image']) && is_file(__DIR__.'/../assets/uploads/'.$p['image'])) {
    return '<img src="'.BASE.'/assets/uploads/'.e($p['image']).'" onerror="this.onerror=null;this.src=\''.e($localFallback).'\';" class="'.e($class).'" alt="'.e($name).'" loading="lazy">';
  }
  $photo = cafe_photo($name);
  return '<img src="'.e($photo).'" onerror="this.onerror=null;this.src=\''.e($localFallback).'\';" class="'.e($class).'" alt="'.e($name).'" loading="lazy">';
}

// --- Drink customization options & dynamic table list ---
function default_drink_options(): array {
  return [
    'temp' => ['Iced' => 0, 'Hot' => 0],
    'size' => ['Regular' => 0, 'Large' => 20],
    'sugar' => ['100%' => 0, '75%' => 0, '50%' => 0, '25%' => 0, '0%' => 0],
    'addons' => [
      'Extra Espresso Shot' => 30,
      'Oat Milk' => 35,
      'Whipped Cream' => 20,
      'Boba Pearls' => 20,
      'Caramel Drizzle' => 15,
    ],
  ];
}

function drink_option_catalog(): array {
  $defaults = default_drink_options();
  $raw = (string)setting('drink_options_json', '');
  if ($raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
      foreach (['temp', 'size', 'sugar', 'addons'] as $group) {
        if (isset($decoded[$group]) && is_array($decoded[$group]) && $decoded[$group]) {
          $clean = [];
          foreach ($decoded[$group] as $k => $v) {
            $label = trim((string)$k);
            if ($label !== '') $clean[$label] = max(0.0, (float)$v);
          }
          if ($clean) $defaults[$group] = $clean;
        }
      }
    }
  }
  return $defaults;
}

function cafe_tables(): array {
  $count = max(1, min(50, (int)setting('table_count', 12)));
  $out = [];
  for ($i = 1; $i <= $count; $i++) $out[] = 'Table '.$i;
  return $out;
}

function parse_drink_options(array $src, ?array $cat = null): array {
  $cat = $cat ?? drink_option_catalog();
  $parts = [];
  $extra = 0.0;
  $temp = (string)($src['opt_temp'] ?? '');
  if ($temp && isset($cat['temp'][$temp])) {
    $parts[] = $temp;
    $extra += $cat['temp'][$temp];
  }
  $size = (string)($src['opt_size'] ?? '');
  if ($size && isset($cat['size'][$size])) {
    $parts[] = $size;
    $extra += $cat['size'][$size];
  }
  $sugar = (string)($src['opt_sugar'] ?? '');
  if ($sugar && isset($cat['sugar'][$sugar])) {
    $parts[] = $sugar.' sugar';
    $extra += $cat['sugar'][$sugar];
  }
  $addons = is_array($src['opt_addons'] ?? null) ? $src['opt_addons'] : [];
  $pickedAddons = [];
  foreach ($addons as $a) {
    $a = (string)$a;
    if (isset($cat['addons'][$a])) {
      $pickedAddons[] = $a;
      $extra += $cat['addons'][$a];
    }
  }
  sort($pickedAddons);
  foreach ($pickedAddons as $a) $parts[] = '+'.$a;
  return [
    'text' => implode(' · ', $parts),
    'extra' => round($extra, 2),
    'data' => ['temp'=>isset($cat['temp'][$temp]) ? $temp : '', 'size'=>isset($cat['size'][$size]) ? $size : '', 'sugar'=>isset($cat['sugar'][$sugar]) ? $sugar : '', 'addons'=>$pickedAddons],
  ];
}

// --- Cart helpers (supports legacy int format & line-item array format) ---
function cart_raw(): array {
  $_SESSION['cart'] ??= [];
  $normalized = [];
  foreach ($_SESSION['cart'] as $k => $v) {
    if (is_int($v) || is_numeric($v)) {
      $pid = (int)$k;
      $qty = (int)$v;
      if ($pid > 0 && $qty > 0) {
        $normalized[(string)$pid] = ['product_id' => $pid, 'qty' => $qty, 'options' => '', 'extra' => 0.0, 'options_data'=>[]];
      }
    } elseif (is_array($v) && !empty($v['product_id']) && !empty($v['qty'])) {
      $normalized[(string)$k] = [
        'product_id' => (int)$v['product_id'],
        'qty' => max(1, (int)$v['qty']),
        'options' => (string)($v['options'] ?? ''),
        'extra' => (float)($v['extra'] ?? 0),
        'options_data' => is_array($v['options_data']??null) ? $v['options_data'] : [],
      ];
    }
  }
  $_SESSION['cart'] = $normalized;
  return $normalized;
}

function cart_line_key(int $productId, string $optionsText = ''): string {
  return $optionsText === '' ? (string)$productId : $productId.'|'.substr(md5($optionsText), 0, 10);
}

function cart_count(): int {
  $sum = 0;
  foreach (cart_raw() as $line) $sum += $line['qty'];
  return $sum;
}

function cart_product_qty(int $productId): int {
  $sum = 0;
  foreach (cart_raw() as $line) {
    if ($line['product_id'] === $productId) $sum += $line['qty'];
  }
  return $sum;
}

function cart_load_items(bool $availableOnly = false): array {
  $raw = cart_raw();
  if (!$raw) return ['items' => [], 'subtotal' => 0.0, 'removed' => []];
  $ids = array_values(array_unique(array_map(fn($l) => $l['product_id'], $raw)));
  $in = implode(',', array_fill(0, count($ids), '?'));
  $sql = "SELECT * FROM products WHERE id IN ($in)";
  $s = db()->prepare($sql);
  $s->execute($ids);
  $byId = [];
  foreach ($s->fetchAll() as $p) $byId[(int)$p['id']] = $p;

  $items = [];
  $removed = [];
  $sub = 0.0;
  foreach ($raw as $key => $line) {
    $p = $byId[$line['product_id']] ?? null;
    if (!$p) {
      unset($_SESSION['cart'][$key]);
      continue;
    }
    $outOfStock = ($p['stock_qty'] !== null && (int)$p['stock_qty'] <= 0);
    if ($availableOnly && (!$p['available'] || $outOfStock)) {
      $removed[] = $p['name'];
      continue;
    }
    $qty = $line['qty'];
    if ($p['stock_qty'] !== null && $qty > (int)$p['stock_qty'] && (int)$p['stock_qty'] > 0) {
      $qty = (int)$p['stock_qty'];
      $_SESSION['cart'][$key]['qty'] = $qty;
    }
    $unitPrice = round((float)$p['price'] + (float)$line['extra'], 2);
    $lineTotal = round($unitPrice * $qty, 2);
    $sub += $lineTotal;
    $items[] = [
      'key' => $key,
      'id' => (int)$p['id'],
      'name' => $p['name'],
      'image' => $p['image'],
      'base_price' => (float)$p['price'],
      'cost_price' => (float)($p['cost_price'] ?? 0),
      'extra' => (float)$line['extra'],
      'unit_price' => $unitPrice,
      'qty' => $qty,
      'line_total' => $lineTotal,
      'options' => $line['options'],
      'options_data' => $line['options_data'],
      'available' => (int)$p['available'],
      'stock_qty' => $p['stock_qty'],
    ];
  }
  return ['items' => $items, 'subtotal' => round($sub, 2), 'removed' => $removed];
}

// --- Promo helpers ---
function find_valid_promo(string $code, float $subtotal, ?int $customerId = null): array {
  $code = strtoupper(trim($code));
  if ($code === '') return ['promo' => null, 'discount' => 0.0, 'error' => null];
  $s = db()->prepare('SELECT * FROM promos WHERE code = ? LIMIT 1');
  $s->execute([$code]);
  $p = $s->fetch();
  if (!$p || !$p['active']) return ['promo' => null, 'discount' => 0.0, 'error' => 'Promo code is invalid or inactive.'];
  if (!empty($p['expires_at']) && $p['expires_at'] < date('Y-m-d')) {
    return ['promo' => null, 'discount' => 0.0, 'error' => 'That promo code has expired.'];
  }
  $uid = $customerId;
  if ($uid === null) {
    $u = user();
    if ($u && ($u['role'] ?? '') === 'customer') $uid = (int)$u['id'];
  }
  if (!empty($p['customer_id'])) {
    if ($uid === null || (int)$p['customer_id'] !== (int)$uid) {
      return ['promo' => null, 'discount' => 0.0, 'error' => 'This coupon is assigned to a specific customer account.'];
    }
  }
  if ($p['max_uses'] !== null && (int)($p['uses_count'] ?? 0) >= (int)$p['max_uses']) {
    return ['promo' => null, 'discount' => 0.0, 'error' => 'This coupon has reached its usage limit.'];
  }
  // Daily coupon abuse limit: max 2 coupon-discounted orders per customer per day
  if ($uid !== null) {
    $daily = db()->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND promo_code IS NOT NULL AND promo_code <> '' AND status <> 'cancelled' AND DATE(created_at) = CURDATE()");
    $daily->execute([$uid]);
    if ((int)$daily->fetchColumn() >= 2) {
      return ['promo' => null, 'discount' => 0.0, 'error' => 'Daily coupon limit reached (max 2 discounted orders per day).'];
    }
  }
  if ($subtotal < (float)$p['min_subtotal']) {
    return ['promo' => null, 'discount' => 0.0, 'error' => 'Minimum order of '.money($p['min_subtotal']).' required for '.$code.'.'];
  }
  $disc = $p['type'] === 'percent'
    ? round($subtotal * ((float)$p['value'] / 100), 2)
    : round((float)$p['value'], 2);
  $disc = min($subtotal, max(0.0, $disc));

  // Tiered discount cap: max 10% on orders under ₱200, max 20% on orders ₱200 and above
  if ($subtotal > 0) {
    $highTierMin = 200.0;
    $maxPct = $subtotal < $highTierMin ? 10 : 20;
    $maxAllowed = round($subtotal * ($maxPct / 100), 2);
    if ($disc > $maxAllowed + 0.001) {
      if ($subtotal < $highTierMin) {
        $need = round($highTierMin - $subtotal, 2);
        return ['promo' => null, 'discount' => 0.0, 'error' => 'Orders under '.money($highTierMin).' are limited to a 10% max coupon discount. Add '.money($need).' more to unlock up to 20% off.'];
      }
      return ['promo' => null, 'discount' => 0.0, 'error' => 'Coupon discount exceeds the 20% maximum allowed for this order (max '.money($maxAllowed).' off).'];
    }
  }

  return ['promo' => $p, 'discount' => $disc, 'error' => null];
}

// --- Order & stock helpers ---
function order_display_name(array $o): string {
  if (!empty($o['guest_name'])) return (string)$o['guest_name'];
  if (preg_match('/^Customer nickname:\s*(.+)$/m', (string)($o['notes'] ?? ''), $m)) return trim($m[1]);
  return (string)($o['customer'] ?? $o['cust'] ?? 'Guest');
}

function order_clean_notes(array $o): string {
  return trim((string)preg_replace('/^Customer nickname:.+\r?\n?/', '', (string)($o['notes'] ?? '')));
}

function user_points(int $userId): int {
  $s = db()->prepare('SELECT loyalty_points FROM users WHERE id = ? LIMIT 1');
  $s->execute([$userId]);
  return (int)$s->fetchColumn();
}

function recipe_ingredient_usage(PDO $pdo, int $productId, int $qty, array $optionsData = []): array {
  if ($productId < 1 || $qty < 1) return [];
  $usage=[];
  $rec=$pdo->prepare('SELECT ingredient_id,qty_needed FROM product_recipes WHERE product_id=?');
  $rec->execute([$productId]);
  foreach($rec->fetchAll() as $row) $usage[(int)$row['ingredient_id']]=(float)$row['qty_needed']*$qty;

  $selected=[];
  if(!empty($optionsData['size'])) $selected[]=['size',(string)$optionsData['size']];
  foreach((array)($optionsData['addons']??[]) as $addon) $selected[]=['addons',(string)$addon];
  $mod=$pdo->prepare('SELECT ingredient_id,qty_delta FROM product_recipe_option_usage WHERE product_id=? AND option_type=? AND option_name=?');
  foreach($selected as [$type,$name]){
    $mod->execute([$productId,$type,$name]);
    foreach($mod->fetchAll() as $row){
      $ingredientId=(int)$row['ingredient_id'];
      $usage[$ingredientId]=($usage[$ingredientId]??0)+(float)$row['qty_delta']*$qty;
    }
  }
  foreach($usage as $ingredientId=>$amount){
    $usage[$ingredientId]=round(max(0,$amount),2);
    if($usage[$ingredientId]<=0) unset($usage[$ingredientId]);
  }
  return $usage;
}

function deduct_order_ingredients(PDO $pdo, array $qtyByProductId, array $optionLines = []): array {
  if(!$qtyByProductId) return [];
  if(!$optionLines){
    foreach($qtyByProductId as $pid=>$qty) $optionLines[]=['id'=>(int)$pid,'qty'=>(int)$qty,'options_data'=>[]];
  }
  $lineUsages=[]; $totalUsage=[];
  foreach($optionLines as $line){
    $usage=recipe_ingredient_usage($pdo,(int)$line['id'],(int)$line['qty'],(array)($line['options_data']??[]));
    $lineUsages[]=$usage;
    foreach($usage as $ingredientId=>$amount) $totalUsage[$ingredientId]=($totalUsage[$ingredientId]??0)+$amount;
  }
  ksort($totalUsage, SORT_NUMERIC);
  $upd=$pdo->prepare('UPDATE ingredients SET stock_qty=GREATEST(0,stock_qty-?) WHERE id=?');
  foreach($totalUsage as $ingredientId=>$amount) if($amount>0) $upd->execute([round($amount,2),(int)$ingredientId]);
  return $lineUsages;
}

function expire_abandoned_online_orders(PDO $pdo, int $minutes = 30): int {
  $minutes = max(5, $minutes);
  $expired = 0;
  try {
    $ids = $pdo->query("SELECT id FROM orders WHERE gateway_session_id IS NOT NULL AND payment_status='unpaid' AND status='pending' AND created_at < NOW() - INTERVAL $minutes MINUTE LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $oid) {
      $pdo->beginTransaction();
      try {
        $sel = $pdo->prepare("SELECT id, order_no, status, payment_status FROM orders WHERE id=? FOR UPDATE");
        $sel->execute([(int)$oid]);
        $ord = $sel->fetch();
        if ($ord && $ord['status'] === 'pending' && $ord['payment_status'] === 'unpaid') {
          $pdo->prepare("UPDATE orders SET status='cancelled', reject_reason=? WHERE id=?")
            ->execute(["Online payment expired (unpaid after {$minutes} mins)", (int)$oid]);
          restore_order_stock($pdo, (int)$oid);
          $pdo->commit();
          log_act("order {$ord['order_no']}: auto-expired unpaid online checkout");
          $expired++;
        } else {
          $pdo->rollBack();
        }
      } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
      }
    }
  } catch (Throwable $e) {
    // Non-fatal background cleanup
  }
  return $expired;
}

function restore_order_stock(PDO $pdo, int $orderId): void {
  $items = $pdo->prepare('SELECT product_id, qty, options_json, ingredient_usage_json FROM order_items WHERE order_id = ?');
  $items->execute([$orderId]);
  $rows = $items->fetchAll();
  $upd = $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ?, available = IF(stock_qty + ? > 0, 1, available) WHERE id = ? AND stock_qty IS NOT NULL');
  $ingUpd = $pdo->prepare('UPDATE ingredients SET stock_qty = stock_qty + ? WHERE id = ?');
  foreach ($rows as $it) {
    $upd->execute([(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
    $snapshot=json_decode((string)($it['ingredient_usage_json']??''),true);
    if(!is_array($snapshot)){
      $optionData=json_decode((string)($it['options_json']??''),true);
      $snapshot=recipe_ingredient_usage($pdo,(int)$it['product_id'],(int)$it['qty'],is_array($optionData)?$optionData:[]);
    }
    foreach($snapshot as $ingredientId=>$addBack){
      if((float)$addBack>0) $ingUpd->execute([(float)$addBack,(int)$ingredientId]);
    }
  }
  $ord = $pdo->prepare('SELECT customer_id, points_redeemed, promo_code FROM orders WHERE id = ? LIMIT 1');
  $ord->execute([$orderId]);
  $row = $ord->fetch();
  if ($row && !empty($row['customer_id']) && (int)$row['points_redeemed'] > 0) {
    $pdo->prepare('UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?')->execute([(int)$row['points_redeemed'], (int)$row['customer_id']]);
    $pdo->prepare('UPDATE orders SET points_redeemed = 0 WHERE id = ?')->execute([$orderId]);
  }
  if ($row && !empty($row['promo_code'])) {
    $pdo->prepare('UPDATE promos SET uses_count = GREATEST(0, uses_count - 1) WHERE code = ?')->execute([$row['promo_code']]);
  }
}

function refund_order_points(PDO $pdo, int $orderId): void {
  $ord = $pdo->prepare('SELECT customer_id, points_earned FROM orders WHERE id = ? LIMIT 1');
  $ord->execute([$orderId]);
  $row = $ord->fetch();
  if ($row && !empty($row['customer_id']) && (int)$row['points_earned'] > 0) {
    $pdo->prepare('UPDATE users SET loyalty_points = GREATEST(0, loyalty_points - ?) WHERE id = ?')->execute([(int)$row['points_earned'], (int)$row['customer_id']]);
    $pdo->prepare('UPDATE orders SET points_earned = 0 WHERE id = ?')->execute([$orderId]);
  }
}

function record_order_paid(PDO $pdo, int $orderId, ?string $ref = null): bool {
  $sel = $pdo->prepare('SELECT id, customer_id, payment_method, payment_ref, payment_status, total, points_earned FROM orders WHERE id = ? FOR UPDATE');
  $sel->execute([$orderId]);
  $o = $sel->fetch();
  if (!$o || $o['payment_status'] === 'paid') return false;
  $finalRef = $ref !== null && trim($ref) !== '' ? substr(trim($ref), 0, 80) : ($o['payment_ref'] ?? null);
  $earned = (!empty($o['customer_id']) && (int)$o['points_earned'] === 0) ? max(0, (int)floor((float)$o['total'] / 20)) : (int)$o['points_earned'];
  $pdo->prepare("UPDATE orders SET payment_status='paid', payment_ref=COALESCE(?, payment_ref), points_earned=? WHERE id=?")->execute([$finalRef, $earned, $orderId]);
  $u = user();
  $collectedBy = ($u && in_array($u['role'] ?? '', ['server', 'admin'], true)) ? (int)$u['id'] : null;
  $pdo->prepare('INSERT INTO payments(order_id, method, reference_no, amount, collected_by) VALUES(?,?,?,?,?)')
    ->execute([$orderId, $o['payment_method'], $finalRef, $o['total'], $collectedBy]);
  if (!empty($o['customer_id']) && $earned > 0 && (int)$o['points_earned'] === 0) {
    $pdo->prepare('UPDATE users SET loyalty_points = loyalty_points + ? WHERE id = ?')->execute([$earned, (int)$o['customer_id']]);
  }
  return true;
}

// --- Login rate limiting ---
function client_ip(): string {
  return substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
}

function is_login_rate_limited(string $email): bool {
  $ip = client_ip();
  $byEmail = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at >= NOW() - INTERVAL 5 MINUTE');
  $byEmail->execute([strtolower($email)]);
  if ((int)$byEmail->fetchColumn() >= 5) return true;

  // Separate higher IP ceiling so shared café Wi-Fi NAT doesn't lock out staff when one guest mistypes a password
  $byIp = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= NOW() - INTERVAL 5 MINUTE');
  $byIp->execute([$ip]);
  return (int)$byIp->fetchColumn() >= 30;
}

function record_login_failure(string $email): void {
  db()->prepare('INSERT INTO login_attempts(email, ip) VALUES(?, ?)')->execute([strtolower($email), client_ip()]);
}

function clear_login_failures(string $email): void {
  db()->prepare('DELETE FROM login_attempts WHERE email = ? OR attempted_at < NOW() - INTERVAL 1 DAY')->execute([strtolower($email)]);
}

require_once __DIR__.'/integrations.php';
