# Galleta Café — API Testing Folder

This folder contains standalone automated tests that call every Galleta Café API endpoint and verify that everything works end-to-end.

## Quick Run Options

### 1. PowerShell (Runs All 18 API Calls + 23 Smoke Tests)
```powershell
.\testing\run_tests.ps1
```

### 2. PHP CLI (All 18 Live API Calls Only)
```powershell
C:\xampp\php\php.exe testing\test_all_apis.php
```

### 3. Browser
Open in your browser while XAMPP is running:
- `http://localhost/galleta-cafe/testing/test_all_apis.php`
- Or use the visual runner in Admin → **API Checker** (`http://localhost/galleta-cafe/admin/api-checker.php`)

### 4. Postman
Import both files from `postman/`:
- `postman/galleta-cafe.postman_collection.json`
- `postman/galleta-cafe-local.postman_environment.json`
