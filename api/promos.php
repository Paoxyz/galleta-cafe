<?php
require_once __DIR__ . '/_bootstrap.php';
$method = api_require_methods(['GET', 'POST']);
$d = db();
$u = user();

if ($method === 'GET') {
  $sql = 'SELECT id, code, label, type, value, min_subtotal, customer_id, max_uses, uses_count, expires_at FROM promos WHERE active = 1 AND (expires_at IS NULL OR expires_at >= CURDATE()) AND (max_uses IS NULL OR uses_count < max_uses) AND (customer_id IS NULL' . ($u ? ' OR customer_id = ?' : '') . ') ORDER BY (customer_id IS NOT NULL) DESC, id DESC';
  $stmt = $d->prepare($sql);
  $stmt->execute($u ? [(int)$u['id']] : []);
  $promos = $stmt->fetchAll();
  api_json([
    'ok' => true,
    'count' => count($promos),
    'rules' => [
      'low_tier_max_percent' => 10,
      'high_tier_min_subtotal' => 200.0,
      'high_tier_max_percent' => 20,
      'daily_limit_per_customer' => 2,
    ],
    'promos' => $promos,
  ]);
}

// POST: validate a promo code against a given subtotal
$body = api_body();
$code = strtoupper(trim((string)($body['code'] ?? '')));
$subtotal = max(0.0, (float)($body['subtotal'] ?? 0));
$customerId = isset($body['customer_id']) ? (int)$body['customer_id'] : ($u && $u['role'] === 'customer' ? (int)$u['id'] : null);

if ($code === '') {
  api_error('Field "code" is required.', 422);
}

$res = find_valid_promo($code, $subtotal, $customerId);
$valid = $res['promo'] !== null && empty($res['error']);

api_json([
  'ok' => true,
  'valid' => $valid,
  'code' => $code,
  'subtotal' => round($subtotal, 2),
  'discount' => (float)$res['discount'],
  'final_subtotal' => max(0.0, round($subtotal - (float)$res['discount'], 2)),
  'error' => $res['error'],
  'promo' => $res['promo'] ? [
    'code' => $res['promo']['code'],
    'label' => $res['promo']['label'],
    'type' => $res['promo']['type'],
    'value' => (float)$res['promo']['value'],
    'min_subtotal' => (float)$res['promo']['min_subtotal'],
    'personal' => !empty($res['promo']['customer_id']),
  ] : null,
], $valid ? 200 : 422);
