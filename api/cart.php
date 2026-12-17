<?php
require_once __DIR__ . '/_bootstrap.php';
$method = api_require_methods(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);

if ($method === 'DELETE') {
  $pid = (int)($_GET['product_id'] ?? (api_body()['product_id'] ?? 0));
  if ($pid > 0) {
    foreach (array_keys($_SESSION['cart'] ?? []) as $k) {
      if ((int)($_SESSION['cart'][$k]['product_id'] ?? 0) === $pid) {
        unset($_SESSION['cart'][$k]);
      }
    }
  } else {
    unset($_SESSION['cart'], $_SESSION['promo_code']);
  }
  $loaded = cart_load_items(false);
  api_json(['ok' => true, 'count' => cart_count(), 'subtotal' => (float)$loaded['subtotal'], 'items' => $loaded['items']]);
}

if ($method === 'PUT') {
  // Replace entire cart with provided items array
  $body = api_body();
  $items = $body['items'] ?? null;
  if (!is_array($items)) api_error('Field "items" (array of {product_id, qty}) is required for PUT.', 422);

  $newCart = [];
  $stmt = db()->prepare('SELECT id, name, available, has_options, stock_qty FROM products WHERE id = ? LIMIT 1');
  foreach ($items as $row) {
    $pid = (int)($row['product_id'] ?? 0);
    $qty = max(1, (int)($row['qty'] ?? 1));
    if ($pid <= 0) continue;
    $stmt->execute([$pid]);
    $prod = $stmt->fetch();
    if (!$prod || !$prod['available'] || ($prod['stock_qty'] !== null && (int)$prod['stock_qty'] < $qty)) {
      api_error("Product #$pid is unavailable or lacks stock for qty $qty.", 422);
    }
    $opt = ['text' => '', 'extra' => 0.0, 'data' => []];
    if (!empty($prod['has_options']) && !empty($row['options']) && is_array($row['options'])) {
      $opt = parse_drink_options($row['options']);
    }
    $key = cart_line_key($pid, $opt['text']);
    $newCart[$key] = [
      'product_id' => $pid,
      'qty' => $qty,
      'options' => $opt['text'],
      'extra' => $opt['extra'],
      'options_data' => $opt['data'],
    ];
  }
  $_SESSION['cart'] = $newCart;
  $loaded = cart_load_items(false);
  api_json(['ok' => true, 'replaced' => true, 'count' => cart_count(), 'subtotal' => (float)$loaded['subtotal'], 'items' => $loaded['items']]);
}

if ($method === 'PATCH') {
  // Partially update quantity of a specific product already in cart
  $body = api_body();
  $pid = (int)($body['product_id'] ?? 0);
  $qty = isset($body['qty']) ? (int)$body['qty'] : -1;
  if ($pid <= 0 || $qty < 0) api_error('Valid "product_id" and non-negative "qty" are required for PATCH.', 422);

  $foundKey = null;
  foreach (array_keys($_SESSION['cart'] ?? []) as $k) {
    if ((int)($_SESSION['cart'][$k]['product_id'] ?? 0) === $pid) { $foundKey = $k; break; }
  }
  if ($foundKey === null) api_error("Product #$pid is not in your cart.", 404);

  if ($qty === 0) {
    unset($_SESSION['cart'][$foundKey]);
  } else {
    $stmt = db()->prepare('SELECT name, available, stock_qty FROM products WHERE id = ? LIMIT 1');
    $stmt->execute([$pid]);
    $prod = $stmt->fetch();
    if (!$prod || !$prod['available'] || ($prod['stock_qty'] !== null && $qty > (int)$prod['stock_qty'])) {
      api_error("Requested quantity exceeds stock for product #$pid.", 422);
    }
    $_SESSION['cart'][$foundKey]['qty'] = $qty;
  }
  $loaded = cart_load_items(false);
  api_json(['ok' => true, 'updated' => true, 'count' => cart_count(), 'subtotal' => (float)$loaded['subtotal'], 'items' => $loaded['items']]);
}

if ($method === 'POST') {
  $body = api_body();
  $action = strtolower(trim((string)($body['action'] ?? 'add')));

  if ($action === 'clear') {
    unset($_SESSION['cart'], $_SESSION['promo_code']);
    api_json(['ok' => true, 'count' => 0, 'subtotal' => 0.0, 'items' => []]);
  }

  $pid = (int)($body['product_id'] ?? 0);
  if ($pid <= 0) api_error('Valid "product_id" is required.', 422);

  $stmt = db()->prepare('SELECT id, name, available, has_options, stock_qty FROM products WHERE id = ? LIMIT 1');
  $stmt->execute([$pid]);
  $prod = $stmt->fetch();
  if (!$prod || !$prod['available'] || ($prod['stock_qty'] !== null && (int)$prod['stock_qty'] <= 0)) {
    api_error('Product is unavailable or out of stock.', 422);
  }

  $qty = max(1, (int)($body['qty'] ?? 1));
  if ($action === 'dec') {
    foreach (array_reverse(array_keys($_SESSION['cart'] ?? [])) as $k) {
      if ((int)($_SESSION['cart'][$k]['product_id'] ?? 0) === $pid) {
        $_SESSION['cart'][$k]['qty'] -= $qty;
        if ($_SESSION['cart'][$k]['qty'] <= 0) unset($_SESSION['cart'][$k]);
        break;
      }
    }
  } else {
    $current = cart_product_qty($pid);
    if ($prod['stock_qty'] !== null && ($current + $qty) > (int)$prod['stock_qty']) {
      api_error("Only {$prod['stock_qty']} in stock for {$prod['name']}.", 422);
    }
    $opt = ['text' => '', 'extra' => 0.0, 'data' => []];
    if (!empty($prod['has_options']) && !empty($body['options']) && is_array($body['options'])) {
      $opt = parse_drink_options($body['options']);
    }
    $key = cart_line_key($pid, $opt['text']);
    if (isset($_SESSION['cart'][$key])) {
      $_SESSION['cart'][$key]['qty'] += $qty;
    } else {
      $_SESSION['cart'][$key] = [
        'product_id' => $pid,
        'qty' => $qty,
        'options' => $opt['text'],
        'extra' => $opt['extra'],
        'options_data' => $opt['data'],
      ];
    }
  }
}

$loaded = cart_load_items(false);
api_json([
  'ok' => true,
  'count' => cart_count(),
  'subtotal' => (float)$loaded['subtotal'],
  'promo_code' => $_SESSION['promo_code'] ?? null,
  'items' => $loaded['items'],
]);
