<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_methods(['GET']);
api_require_auth(['admin', 'server']);

$d = db();
$one = fn(string $q) => $d->query($q)->fetchColumn();

api_json([
  'ok' => true,
  'date' => date('Y-m-d'),
  'metrics' => [
    'paid_sales_today' => (float)$one("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at)=CURDATE() AND status<>'cancelled' AND payment_status='paid'"),
    'orders_today' => (int)$one('SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()'),
    'pending_now' => (int)$one("SELECT COUNT(*) FROM orders WHERE status='pending'"),
    'unpaid_active' => (int)$one("SELECT COUNT(*) FROM orders WHERE status<>'cancelled' AND payment_status='unpaid'"),
    'customers_total' => (int)$one("SELECT COUNT(*) FROM users WHERE role='customer'"),
    'products_total' => (int)$one('SELECT COUNT(*) FROM products'),
    'low_stock_products' => (int)$one('SELECT COUNT(*) FROM products WHERE stock_qty IS NOT NULL AND stock_qty<=low_stock_threshold'),
    'low_stock_ingredients' => (int)$one('SELECT COUNT(*) FROM ingredients WHERE stock_qty<=low_stock_threshold'),
  ],
]);
