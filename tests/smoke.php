<?php
// Galleta Café — Automated Smoke Test Suite (run via CLI: php tests/smoke.php)
if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit('CLI only.');
}

require __DIR__.'/../config/app.php';

$pass = 0; $fail = 0;
function ok(string $label, bool $cond, string $detail = ''): void {
  global $pass, $fail;
  if ($cond) { $pass++; echo "[PASS] $label\n"; }
  else { $fail++; echo "[FAIL] $label".($detail ? " — $detail" : '')."\n"; }
}

echo "=== Galleta Café Smoke Tests ===\n";

// 1. Pure helper checks
$opt = parse_drink_options(['opt_temp'=>'Iced','opt_size'=>'Large','opt_sugar'=>'50%','opt_addons'=>['Oat Milk','Extra Espresso Shot']]);
ok('Drink option pricing (Large + Oat Milk + Extra Shot = 85)', $opt['extra'] === 85.0, 'got '.$opt['extra']);
ok('Drink option text formatting', strpos($opt['text'], 'Iced · Large · 50% sugar') === 0, 'got '.$opt['text']);
ok('Cart line key distinguishes options', cart_line_key(1, 'Iced') !== cart_line_key(1, 'Hot'));
ok('Order display name prefers guest_name', order_display_name(['guest_name'=>'Alex','customer'=>'Maria']) === 'Alex');

// 2. Database & transactional lifecycle checks (skipped gracefully if MySQL is stopped)
try {
  $pdo = db();
  ok('Database connection', true);
  $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  $required = ['users','categories','products','promos','orders','order_items','payments','cafe_settings','activity_logs','password_resets','login_attempts','favorites','order_feedback','expenses','shifts'];
  $missing = array_values(array_diff($required, $tables));
  ok('All 15 tables present', empty($missing), 'missing: '.implode(', ', $missing));

  $pr = find_valid_promo('WELCOME10', 200.0);
  ok('Promo WELCOME10 gives 20.00 off 200.00', $pr['discount'] === 20.0 && $pr['error'] === null);
  $prLow = find_valid_promo('SWEET20', 100.0);
  ok('Promo SWEET20 rejects subtotal under min_subtotal', $prLow['error'] !== null);

  // Transactional lifecycle test (rolled back so live DB is untouched)
  $pdo->beginTransaction();
  try {
    $cust = $pdo->query("SELECT id, loyalty_points FROM users WHERE role='customer' LIMIT 1")->fetch();
    $prod = $pdo->query("SELECT id, name, price, stock_qty FROM products WHERE stock_qty IS NOT NULL AND stock_qty > 2 LIMIT 1")->fetch();
    if ($cust && $prod) {
      $startPts = (int)$cust['loyalty_points'];
      $startStock = (int)$prod['stock_qty'];
      $pdo->prepare("INSERT INTO orders(order_no,lookup_token,customer_id,order_type,subtotal,total,payment_method,payment_status,status) VALUES('SMOKE-TEST-1','tok1',?,'takeaway',200,200,'Cash','unpaid','ready')")
        ->execute([$cust['id']]);
      $oid = (int)$pdo->lastInsertId();
      $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,price,qty) VALUES(?,?,?,?,2)')
        ->execute([$oid, $prod['id'], $prod['name'], $prod['price']]);
      $pdo->prepare('UPDATE products SET stock_qty = stock_qty - 2 WHERE id = ?')->execute([$prod['id']]);

      $paidFirst = record_order_paid($pdo, $oid);
      $paidSecond = record_order_paid($pdo, $oid);
      ok('record_order_paid succeeds once and blocks duplicates', $paidFirst === true && $paidSecond === false);

      $newPts = (int)$pdo->query("SELECT loyalty_points FROM users WHERE id={$cust['id']}")->fetchColumn();
      ok('Loyalty points credited (+10 pts for 200)', $newPts === $startPts + 10, "expected ".($startPts+10).", got $newPts");

      restore_order_stock($pdo, $oid);
      $restoredStock = (int)$pdo->query("SELECT stock_qty FROM products WHERE id={$prod['id']}")->fetchColumn();
      ok('restore_order_stock restores product stock', $restoredStock === $startStock, "expected $startStock, got $restoredStock");
    }
  } finally {
    $pdo->rollBack();
  }
} catch (Throwable $e) {
  echo "[SKIP] Database checks skipped (start MySQL in XAMPP & import database/migrate.sql): ".$e->getMessage()."\n";
}

echo "\nSummary: $pass passed, $fail failed.\n";
exit($fail > 0 ? 1 : 0);
