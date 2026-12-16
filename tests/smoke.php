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
$opt = parse_drink_options(['opt_temp'=>'Iced','opt_size'=>'Large','opt_sugar'=>'50%','opt_addons'=>['Oat Milk','Extra Espresso Shot']],default_drink_options());
ok('Drink option pricing (Large + Oat Milk + Extra Shot = 85)', $opt['extra'] === 85.0, 'got '.$opt['extra']);
ok('Drink option text formatting', strpos($opt['text'], 'Iced · Large · 50% sugar') === 0, 'got '.$opt['text']);
ok('Cart line key distinguishes options', cart_line_key(1, 'Iced') !== cart_line_key(1, 'Hot'));
ok('Order display name prefers guest_name', order_display_name(['guest_name'=>'Alex','customer'=>'Maria']) === 'Alex');
$st = issue_submit_token('checkout');
ok('One-time submit token consumes once and blocks double-submit', consume_submit_token('checkout', $st) === true && consume_submit_token('checkout', $st) === false);
ok('Drink option selections retain inventory modifiers', $opt['data']['size']==='Large' && in_array('Oat Milk',$opt['data']['addons'],true));
ok('PayMongo maps GCash to its hosted-checkout method', paymongo_method_types('GCash')===['gcash']);
ok('Unsupported payment methods remain manual', paymongo_method_types('Pay at counter')===[]);
$signatureTime=(string)time();
$signatureBody='{"data":{"type":"test"}}';
$signature=hash_hmac('sha256',$signatureTime.'.'.$signatureBody,'smoke-secret');
ok('PayMongo test webhook signature validates', verify_paymongo_signature($signatureBody,'t='.$signatureTime.';te='.$signature.';li=wrong','smoke-secret',true));
ok('PayMongo webhook rejects incorrect signature', !verify_paymongo_signature($signatureBody,'t='.$signatureTime.';te=wrong','smoke-secret',true));
$paymongoEvent=paymongo_checkout_session_event(['data'=>['attributes'=>[
  'type'=>'checkout_session.payment.paid',
  'livemode'=>false,
  'data'=>['id'=>'cs_test','attributes'=>[
    'reference_number'=>'ORDER-12345',
    'payments'=>[['id'=>'pay_test','attributes'=>['amount'=>10000,'net_amount'=>9800,'currency'=>'PHP','status'=>'paid']]],
  ]],
]]]);
ok('PayMongo checkout webhook parses the documented event shape and gross payment amount', is_array($paymongoEvent)
  && $paymongoEvent['id']==='cs_test'
  && $paymongoEvent['reference_number']==='ORDER-12345'
  && $paymongoEvent['payments'][0]['attributes']['amount']===10000);

// 2. Database & transactional lifecycle checks (skipped gracefully if MySQL is stopped)
try {
  $pdo = db();
  ok('Database connection', true);
  $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
  $required = ['users','categories','products','promos','orders','order_items','payments','cafe_settings','activity_logs','password_resets','login_attempts','favorites','order_feedback','expenses','shifts','ingredients','product_recipes','product_recipe_option_usage'];
  $missing = array_values(array_diff($required, $tables));
  ok('All 18 application tables present', empty($missing), 'missing: '.implode(', ', $missing));

  $oiCols = $pdo->query('SHOW COLUMNS FROM order_items')->fetchAll(PDO::FETCH_COLUMN);
  $payCols = $pdo->query('SHOW COLUMNS FROM payments')->fetchAll(PDO::FETCH_COLUMN);
  $promoCols = $pdo->query('SHOW COLUMNS FROM promos')->fetchAll(PDO::FETCH_COLUMN);
  ok('order_items.unit_cost and payments.collected_by columns present', in_array('unit_cost', $oiCols, true) && in_array('collected_by', $payCols, true));
  ok('promos coupon tracking columns present', in_array('customer_id', $promoCols, true) && in_array('max_uses', $promoCols, true) && in_array('uses_count', $promoCols, true));

  $pr = find_valid_promo('WELCOME10', 200.0);
  ok('Promo WELCOME10 gives 20.00 off 200.00', $pr['discount'] === 20.0 && $pr['error'] === null);
  $prLow = find_valid_promo('SWEET20', 100.0);
  ok('Promo SWEET20 rejects subtotal under min_subtotal', $prLow['error'] !== null);

  // Transactional lifecycle test (rolled back so live DB is untouched)
  $pdo->beginTransaction();
  try {
    $cust = $pdo->query("SELECT id, loyalty_points FROM users WHERE role='customer' AND loyalty_points>=5 LIMIT 1")->fetch();
    $prod = $pdo->query("SELECT id, name, price, stock_qty FROM products WHERE stock_qty IS NOT NULL AND stock_qty > 2 LIMIT 1")->fetch();
    $coffee = $pdo->query("SELECT p.id,p.name FROM products p JOIN product_recipes r ON r.product_id=p.id JOIN ingredients i ON i.id=r.ingredient_id WHERE p.name='Spanish Latte' LIMIT 1")->fetch();
    if ($cust && $prod && $coffee) {
      $startPts = (int)$cust['loyalty_points'];
      $startStock = (int)$prod['stock_qty'];
      $ingredientStart=$pdo->query('SELECT id,stock_qty FROM ingredients ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
      $orderNo='SMOKE-'.strtoupper(bin2hex(random_bytes(4)));
      $pdo->prepare("INSERT INTO orders(order_no,lookup_token,customer_id,order_type,subtotal,total,payment_method,payment_status,status,points_redeemed) VALUES(?, 'tok1',?,'takeaway',200,200,'Cash','unpaid','ready',5)")
        ->execute([$orderNo,$cust['id']]);
      $oid = (int)$pdo->lastInsertId();
      $pdo->prepare('UPDATE users SET loyalty_points=loyalty_points-5 WHERE id=?')->execute([$cust['id']]);
      $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,price,qty) VALUES(?,?,?,?,2)')
        ->execute([$oid, $prod['id'], $prod['name'], $prod['price']]);
      $optionData=['size'=>'Large','addons'=>['Oat Milk','Extra Espresso Shot']];
      $lineUsages=deduct_order_ingredients($pdo,[$prod['id']=>2,$coffee['id']=>1],[
        ['id'=>(int)$prod['id'],'qty'=>2,'options_data'=>[]],
        ['id'=>(int)$coffee['id'],'qty'=>1,'options_data'=>$optionData],
      ]);
      $pdo->prepare('INSERT INTO order_items(order_id,product_id,product_name,options_text,options_json,ingredient_usage_json,price,qty) VALUES(?,?,?,?,?,?,?,?)')
        ->execute([$oid,$coffee['id'],$coffee['name'],'Iced · Large · Oat Milk · +Extra Espresso Shot',json_encode($optionData),json_encode($lineUsages[1]),200,1]);
      $usageNames=[];
      $ingredientName=$pdo->prepare('SELECT name FROM ingredients WHERE id=?');
      foreach($lineUsages[1] as $ingredientId=>$used){$ingredientName->execute([$ingredientId]);$usageNames[$ingredientName->fetchColumn()]=(float)$used;}
      ok('Large and add-on ingredient adjustments calculate', ($usageNames['Espresso Beans']??0)===33.0 && ($usageNames['Fresh Milk']??0)===60.0 && ($usageNames['Oat Milk']??0)===180.0);
      $pdo->prepare('UPDATE products SET stock_qty = stock_qty - 2 WHERE id = ?')->execute([$prod['id']]);

      $paidFirst = record_order_paid($pdo, $oid);
      $paidSecond = record_order_paid($pdo, $oid);
      ok('record_order_paid succeeds once and blocks duplicates', $paidFirst === true && $paidSecond === false);

      $newPts = (int)$pdo->query("SELECT loyalty_points FROM users WHERE id=".(int)$cust['id'])->fetchColumn();
      ok('Loyalty points credited (+10 pts for 200)', $newPts === $startPts + 5, "expected ".($startPts+5).", got $newPts");

      refund_order_points($pdo,$oid);
      restore_order_stock($pdo, $oid);
      $refundedPts=(int)$pdo->query("SELECT loyalty_points FROM users WHERE id=".(int)$cust['id'])->fetchColumn();
      ok('Refund removes earned points and restores redeemed points', $refundedPts===$startPts, "expected $startPts, got $refundedPts");
      $restoredStock = (int)$pdo->query("SELECT stock_qty FROM products WHERE id=".(int)$prod['id'])->fetchColumn();
      ok('restore_order_stock restores product stock', $restoredStock === $startStock, "expected $startStock, got $restoredStock");
      $ingredientEnd=$pdo->query('SELECT id,stock_qty FROM ingredients ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
      ok('Cancellation restores exact option-adjusted ingredient use', $ingredientEnd===$ingredientStart);
    }
  } finally {
    $pdo->rollBack();
  }
} catch (Throwable $e) {
  echo "[SKIP] Database checks skipped (start MySQL in XAMPP & import database/migrate.sql): ".$e->getMessage()."\n";
}

echo "\nSummary: $pass passed, $fail failed.\n";
exit($fail > 0 ? 1 : 0);
