# Galleta Café — One-Command Test Runner (APIs + Smoke Tests)
$ErrorActionPreference = 'Stop'
$php = 'C:\xampp\php\php.exe'
$root = Split-Path -Parent $PSScriptRoot

Write-Host "`n>>> Running Live API Call Tests..." -ForegroundColor Magenta
& $php (Join-Path $PSScriptRoot 'test_all_apis.php')
$apiExit = $LASTEXITCODE

Write-Host "`n>>> Running Backend Smoke Tests..." -ForegroundColor Magenta
& $php (Join-Path $root 'tests\smoke.php')
$smokeExit = $LASTEXITCODE

if ($apiExit -eq 0 -and $smokeExit -eq 0) {
  Write-Host "`nALL API TESTS & SMOKE TESTS PASSED — EVERYTHING WORKS!" -ForegroundColor Green
  exit 0
} else {
  Write-Host "`nSome tests failed (apiExit=$apiExit, smokeExit=$smokeExit)." -ForegroundColor Red
  exit 1
}
