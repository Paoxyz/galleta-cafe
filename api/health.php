<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_methods(['GET']);

$start = microtime(true);
$d = db();
$tables = $d->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$usersCount = (int)$d->query('SELECT COUNT(*) FROM users')->fetchColumn();
$productsCount = (int)$d->query('SELECT COUNT(*) FROM products')->fetchColumn();
$ordersCount = (int)$d->query('SELECT COUNT(*) FROM orders')->fetchColumn();

api_json([
  'ok' => true,
  'status' => 'healthy',
  'app' => setting('cafe_name', 'Galleta Café'),
  'env' => APP_ENV,
  'php_version' => PHP_VERSION,
  'timestamp' => date('c'),
  'latency_ms' => round((microtime(true) - $start) * 1000, 2),
  'database' => [
    'connected' => true,
    'name' => DB_NAME,
    'tables_count' => count($tables),
    'users' => $usersCount,
    'products' => $productsCount,
    'orders' => $ordersCount,
  ],
]);
