<?php
/**
 * Galleta Café — Standalone API Test Suite
 * Calls every REST API endpoint against the live local server and verifies
 * HTTP status codes, JSON responses, auth guards, and business rules.
 *
 * Run via CLI:     C:\xampp\php\php.exe testing\test_all_apis.php
 * Run via Browser: http://localhost/galleta-cafe/testing/test_all_apis.php
 */

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
  header('Content-Type: text/plain; charset=utf-8');
}

$baseUrl = rtrim($argv[1] ?? getenv('GALLETA_BASE_URL') ?: 'http://localhost/galleta-cafe', '/');
$cookieFile = tempnam(sys_get_temp_dir(), 'galleta_api_test_');

$passed = 0;
$failed = 0;
$totalMs = 0.0;

function api_call(string $method, string $url, ?array $body, string $cookieFile): array {
  $ch = curl_init($url);
  $headers = ['Accept: application/json'];
  $opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => $method,
    CURLOPT_COOKIEJAR => $cookieFile,
    CURLOPT_COOKIEFILE => $cookieFile,
    CURLOPT_TIMEOUT => 10,
  ];
  if ($method === 'HEAD') {
    $opts[CURLOPT_NOBODY] = true;
  }
  if ($body !== null) {
    $headers[] = 'Content-Type: application/json';
    $opts[CURLOPT_POSTFIELDS] = json_encode($body);
  }
  $opts[CURLOPT_HTTPHEADER] = $headers;
  curl_setopt_array($ch, $opts);

  $t0 = microtime(true);
  $raw = curl_exec($ch);
  $ms = round((microtime(true) - $t0) * 1000, 1);
  $err = curl_error($ch);
  $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  $json = is_string($raw) ? json_decode($raw, true) : null;
  return [
    'status' => $status,
    'ms' => $ms,
    'raw' => $raw,
    'json' => is_array($json) ? $json : null,
    'curl_error' => $err,
  ];
}

function run_test(string $name, string $method, string $path, ?array $body, int $expectStatus, callable $assert): void {
  global $baseUrl, $cookieFile, $passed, $failed, $totalMs;
  $res = api_call($method, $baseUrl . $path, $body, $cookieFile);
  $totalMs += $res['ms'];

  $ok = ($res['curl_error'] === '')
    && ($res['status'] === $expectStatus)
    && ($res['json'] !== null)
    && ($assert($res['json']) === true);

  if ($ok) {
    $passed++;
    echo sprintf("[PASS] %-54s | %-6s | HTTP %d | %5.1f ms\n", $name, $method, $res['status'], $res['ms']);
  } else {
    $failed++;
    $detail = $res['curl_error'] ?: ("expected HTTP $expectStatus, got HTTP {$res['status']} | body=" . substr((string)$res['raw'], 0, 140));
    echo sprintf("[FAIL] %-54s | %-6s | %s\n", $name, $method, $detail);
  }
}

echo "====================================================================================\n";
echo "  Galleta Café — Full API Call Verification Suite\n";
echo "  Target: $baseUrl\n";
echo "====================================================================================\n\n";

// 1. Public & Health APIs
run_test(
  '01. Health Check & Database Connection',
  'GET', '/api/health.php', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['status'] ?? '') === 'healthy' && ($d['database']['connected'] ?? false) === true
);

run_test(
  '02. Menu — List All Products & Categories',
  'GET', '/api/menu.php', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && !empty($d['products']) && !empty($d['categories'])
);

run_test(
  '03. Menu — Partial Search (?q=spa -> Spanish Latte)',
  'GET', '/api/menu.php?q=spa', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && count(array_filter($d['products'], fn($p) => stripos($p['name'], 'spanish') !== false)) > 0
);

run_test(
  '04. Promos — List Active Promos & Tiered Rules',
  'GET', '/api/promos.php', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['rules']['low_tier_max_percent'] ?? 0) === 10 && ($d['rules']['high_tier_max_percent'] ?? 0) === 20
);

run_test(
  '05. Promos — WELCOME10 on ₱120 (Pass 10% Low Tier)',
  'POST', '/api/promos.php', ['code' => 'WELCOME10', 'subtotal' => 120], 200,
  fn($d) => ($d['valid'] ?? false) === true && (float)($d['discount'] ?? 0) === 12.0
);

run_test(
  '06. Promos — Block QA15 (>10%) on ₱150 (Tier Guard)',
  'POST', '/api/promos.php', ['code' => 'QA15', 'subtotal' => 150], 422,
  fn($d) => ($d['valid'] ?? true) === false && stripos((string)($d['error'] ?? ''), '10%') !== false
);

run_test(
  '07. Promos — Allow QA15 (15%) on ₱200 (High Tier)',
  'POST', '/api/promos.php', ['code' => 'QA15', 'subtotal' => 200], 200,
  fn($d) => ($d['valid'] ?? false) === true && (float)($d['discount'] ?? 0) === 30.0
);

// 2. Unauthenticated Guards
run_test(
  '08. Orders — Block Unauthenticated Access (401)',
  'GET', '/api/orders.php', null, 401,
  fn($d) => ($d['ok'] ?? true) === false
);

run_test(
  '09. Stats — Block Unauthenticated Access (401)',
  'GET', '/api/stats.php', null, 401,
  fn($d) => ($d['ok'] ?? true) === false
);

// 3. Authentication & Session
run_test(
  '10. Auth — Reject Invalid Password (401)',
  'POST', '/api/auth.php', ['action' => 'login', 'email' => 'admin@galleta.cafe', 'password' => 'wrongpass'], 401,
  fn($d) => ($d['ok'] ?? true) === false
);

run_test(
  '11. Auth — Login as Admin (200)',
  'POST', '/api/auth.php', ['action' => 'login', 'email' => 'admin@galleta.cafe', 'password' => 'password123'], 200,
  fn($d) => ($d['authenticated'] ?? false) === true && ($d['user']['role'] ?? '') === 'admin'
);

run_test(
  '12. Auth — Verify Active Session (200)',
  'GET', '/api/auth.php', null, 200,
  fn($d) => ($d['authenticated'] ?? false) === true && ($d['user']['role'] ?? '') === 'admin'
);

// 4. Cart API Lifecycle (POST, GET, PUT, PATCH, DELETE, HEAD, OPTIONS)
run_test(
  '13. Cart — Add Product #1 via POST (200)',
  'POST', '/api/cart.php', ['action' => 'add', 'product_id' => 1, 'qty' => 2], 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['count'] ?? 0) >= 2 && ($d['subtotal'] ?? 0) > 0
);

run_test(
  '14. Cart — Replace Cart via PUT (200)',
  'PUT', '/api/cart.php', ['items' => [['product_id' => 1, 'qty' => 1], ['product_id' => 2, 'qty' => 1]]], 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['replaced'] ?? false) === true && ($d['count'] ?? 0) === 2
);

run_test(
  '15. Cart — Update Qty via PATCH (200)',
  'PATCH', '/api/cart.php', ['product_id' => 1, 'qty' => 3], 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['updated'] ?? false) === true && ($d['count'] ?? 0) === 4
);

run_test(
  '16. Cart — Clear Cart via DELETE (200)',
  'DELETE', '/api/cart.php', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['count'] ?? -1) === 0
);

// Verify HEAD & OPTIONS HTTP methods
$headRes = api_call('HEAD', $baseUrl . '/api/health.php', null, $cookieFile);
$totalMs += $headRes['ms'];
if ($headRes['status'] === 200 && $headRes['raw'] === '') {
  $passed++;
  echo sprintf("[PASS] %-54s | %-6s | HTTP %d | %5.1f ms\n", '17. Health — Check Headers Only via HEAD (200)', 'HEAD', $headRes['status'], $headRes['ms']);
} else {
  $failed++;
  echo sprintf("[FAIL] %-54s | %-6s | HTTP %d\n", '17. Health — Check Headers Only via HEAD (200)', 'HEAD', $headRes['status']);
}

$optRes = api_call('OPTIONS', $baseUrl . '/api/cart.php', null, $cookieFile);
$totalMs += $optRes['ms'];
if ($optRes['status'] === 204) {
  $passed++;
  echo sprintf("[PASS] %-54s | %-6s | HTTP %d | %5.1f ms\n", '18. Cart — Discover Allowed Methods via OPTIONS (204)', 'OPTIONS', $optRes['status'], $optRes['ms']);
} else {
  $failed++;
  echo sprintf("[FAIL] %-54s | %-6s | HTTP %d\n", '18. Cart — Discover Allowed Methods via OPTIONS (204)', 'OPTIONS', $optRes['status']);
}

// 5. Authenticated Staff/Admin APIs
run_test(
  '19. Orders — List Recent Orders as Admin (200)',
  'GET', '/api/orders.php?limit=5', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && is_array($d['orders'] ?? null)
);

run_test(
  '20. Stats — Live Dashboard KPIs as Admin (200)',
  'GET', '/api/stats.php', null, 200,
  fn($d) => ($d['ok'] ?? false) === true && isset($d['metrics']['paid_sales_today'], $d['metrics']['orders_today'])
);

// 6. Clean Logout
run_test(
  '21. Auth — Logout & Destroy Session (200)',
  'POST', '/api/auth.php', ['action' => 'logout'], 200,
  fn($d) => ($d['ok'] ?? false) === true && ($d['authenticated'] ?? true) === false
);

@unlink($cookieFile);

$total = $passed + $failed;
echo "\n====================================================================================\n";
echo sprintf("  SUMMARY: %d/%d PASSED | %d FAILED | Total Time: %.1f ms\n", $passed, $total, $failed, $totalMs);
if ($failed === 0) {
  echo "  VERDICT: ALL API CALLS WORK!\n";
} else {
  echo "  VERDICT: $failed API CALL(S) FAILED — SEE ABOVE.\n";
}
echo "====================================================================================\n";

exit($failed === 0 ? 0 : 1);
