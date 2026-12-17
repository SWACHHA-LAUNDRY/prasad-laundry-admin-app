@echo off
REM Serve Swachha Admin/API on PHP 8.4 (use this locally — XAMPP Apache is still PHP 8.1 ZTS)
setlocal
set PHP84=C:\php84\php.exe
if not exist "%PHP84%" (
  echo PHP 8.4 not found at %PHP84%
  exit /b 1
)
cd /d "%~dp0.."
echo Starting Laravel API on http://127.0.0.1:8000  (PHP 8.4)
echo Unified SPA (Next.js): http://127.0.0.1:3000/login/
echo VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1
"%PHP84%" artisan serve --host=127.0.0.1 --port=8000
endlocal
