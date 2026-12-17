<?php
require_once __DIR__ . '/_bootstrap.php';
api_require_methods(['GET']);

$d = db();
$q = trim((string)($_GET['q'] ?? ''));
$catId = (int)($_GET['category_id'] ?? 0);
$featuredOnly = !empty($_GET['featured']);
$availableOnly = !isset($_GET['available']) || (string)$_GET['available'] !== '0';

$where = [];
$params = [];
if ($availableOnly) {
  $where[] = 'p.available = 1 AND (p.stock_qty IS NULL OR p.stock_qty > 0)';
}
if ($catId > 0) {
  $where[] = 'p.category_id = ?';
  $params[] = $catId;
}
if ($featuredOnly) {
  $where[] = 'p.featured = 1';
}
if ($q !== '') {
  $where[] = '(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ?)';
  $params[] = "%$q%";
  $params[] = "%$q%";
  $params[] = "%$q%";
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$stmt = $d->prepare("SELECT p.id, p.category_id, c.name AS category, p.name, p.description, p.price, p.available, p.featured, p.best_seller, p.has_options, p.stock_qty FROM products p JOIN categories c ON c.id = p.category_id $whereSql ORDER BY c.sort_order, p.featured DESC, p.name");
$stmt->execute($params);
$products = $stmt->fetchAll();

foreach ($products as &$p) {
  $p['id'] = (int)$p['id'];
  $p['category_id'] = (int)$p['category_id'];
  $p['price'] = (float)$p['price'];
  $p['available'] = (bool)$p['available'];
  $p['featured'] = (bool)$p['featured'];
  $p['best_seller'] = (bool)$p['best_seller'];
  $p['has_options'] = (bool)$p['has_options'];
  $p['stock_qty'] = $p['stock_qty'] === null ? null : (int)$p['stock_qty'];
}
unset($p);

$categories = $d->query('SELECT id, name, sort_order FROM categories ORDER BY sort_order, name')->fetchAll();

api_json([
  'ok' => true,
  'currency' => setting('currency', 'PHP'),
  'currency_symbol' => currency_symbol(),
  'count' => count($products),
  'categories' => $categories,
  'products' => $products,
  'drink_options' => drink_option_catalog(),
]);
