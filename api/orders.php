<?php
require_once __DIR__ . '/_bootstrap.php';
$method = api_require_methods(['GET', 'PATCH']);
$d = db();

if ($method === 'GET') {
  $orderNo = trim((string)($_GET['order_no'] ?? ''));
  $token = trim((string)($_GET['token'] ?? ''));
  $u = user();

  if ($orderNo !== '') {
    $st = $d->prepare('SELECT o.*, u.name AS customer_name FROM orders o LEFT JOIN users u ON u.id = o.customer_id WHERE o.order_no = ? LIMIT 1');
    $st->execute([$orderNo]);
    $ord = $st->fetch();
    if (!$ord) api_error('Order not found.', 404);

    $allowed = ($u && in_array($u['role'], ['admin', 'server'], true))
      || ($u && (int)$ord['customer_id'] === (int)$u['id'])
      || ($token !== '' && !empty($ord['lookup_token']) && hash_equals((string)$ord['lookup_token'], $token));
    if (!$allowed) api_error('Valid order token or authorized account required.', 403);

    $it = $d->prepare('SELECT id, product_id, product_name, options_text, price, qty FROM order_items WHERE order_id = ?');
    $it->execute([$ord['id']]);
    unset($ord['lookup_token']);
    api_json(['ok' => true, 'order' => $ord, 'items' => $it->fetchAll()]);
  }

  $u = api_require_auth();
  $limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));
  if (in_array($u['role'], ['admin', 'server'], true)) {
    $rows = $d->query("SELECT id, order_no, customer_id, guest_name, order_type, table_no, status, payment_status, payment_method, subtotal, promo_code, discount, total, created_at FROM orders ORDER BY id DESC LIMIT $limit")->fetchAll();
  } else {
    $st = $d->prepare("SELECT id, order_no, order_type, table_no, status, payment_status, payment_method, subtotal, promo_code, discount, total, created_at FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT $limit");
    $st->execute([(int)$u['id']]);
    $rows = $st->fetchAll();
  }
  api_json(['ok' => true, 'count' => count($rows), 'orders' => $rows]);
}

// PATCH: Staff status update
$u = api_require_auth(['admin', 'server']);
$body = api_body();
$orderId = (int)($body['order_id'] ?? 0);
$newStatus = trim((string)($body['status'] ?? ''));
$validStatuses = ['pending', 'confirmed', 'preparing', 'ready', 'out_for_delivery', 'completed', 'cancelled'];
if ($orderId <= 0 || !in_array($newStatus, $validStatuses, true)) {
  api_error('Valid "order_id" and "status" are required.', 422);
}

$d->beginTransaction();
try {
  $st = $d->prepare('SELECT id, order_no, status FROM orders WHERE id = ? FOR UPDATE');
  $st->execute([$orderId]);
  $ord = $st->fetch();
  if (!$ord) {
    $d->rollBack();
    api_error('Order not found.', 404);
  }
  if ($newStatus === 'cancelled' && $ord['status'] !== 'cancelled') {
    restore_order_stock($d, $orderId);
  }
  $d->prepare('UPDATE orders SET status = ?, server_id = ? WHERE id = ?')->execute([$newStatus, (int)$u['id'], $orderId]);
  if ($newStatus === 'completed') {
    record_order_paid($d, $orderId, (int)$u['id']);
  }
  $d->commit();
  log_act("api order {$ord['order_no']} -> $newStatus");
  api_json(['ok' => true, 'order_id' => $orderId, 'order_no' => $ord['order_no'], 'status' => $newStatus]);
} catch (Throwable $e) {
  if ($d->inTransaction()) $d->rollBack();
  api_error('Could not update order status.', 500);
}
