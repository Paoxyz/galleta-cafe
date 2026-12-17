<?php
// Galleta Café — Shared JSON REST API Bootstrap
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

set_exception_handler(function (Throwable $e): void {
  error_log('Galleta API error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
  http_response_code(500);
  echo json_encode([
    'ok' => false,
    'error' => APP_ENV === 'local' ? $e->getMessage() : 'Internal server error.',
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
});

function api_json(array $payload, int $status = 200): void {
  http_response_code($status);
  if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
    exit;
  }
  echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function api_error(string $message, int $status = 400, array $extra = []): void {
  api_json(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function api_body(): array {
  $raw = file_get_contents('php://input');
  if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) return $decoded;
  }
  return $_POST ?: [];
}

function api_require_methods(array $allowed): string {
  $m = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
  $expanded = $allowed;
  if (in_array('GET', $allowed, true) && !in_array('HEAD', $expanded, true)) {
    $expanded[] = 'HEAD';
  }
  if (!in_array('OPTIONS', $expanded, true)) {
    $expanded[] = 'OPTIONS';
  }
  $allowHeader = implode(', ', $expanded);
  header('Allow: ' . $allowHeader);
  header('Access-Control-Allow-Methods: ' . $allowHeader);
  header('Access-Control-Allow-Headers: Content-Type, Accept');

  if ($m === 'OPTIONS') {
    http_response_code(204);
    exit;
  }
  if (!in_array($m, $expanded, true)) {
    api_error('Method not allowed. Allowed: ' . $allowHeader, 405);
  }
  return $m === 'HEAD' ? 'GET' : $m;
}

function api_require_auth(?array $roles = null): array {
  $u = user();
  if (!$u) {
    api_error('Authentication required. Call POST /api/auth.php to sign in.', 401);
  }
  if ($roles !== null && !in_array($u['role'], $roles, true)) {
    api_error('Forbidden: insufficient role permissions.', 403);
  }
  return $u;
}
