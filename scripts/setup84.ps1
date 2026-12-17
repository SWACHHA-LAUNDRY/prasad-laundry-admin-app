# Setup / refresh Swachha Admin on PHP 8.4
$ErrorActionPreference = "Stop"
$Root = Split-Path -Parent $PSScriptRoot
Set-Location $Root

. "$PSScriptRoot\use-php84.ps1"

if (-not (Test-Path ".\.env")) {
    Copy-Item ".\.env.example" ".\.env" -ErrorAction SilentlyContinue
}

Write-Host "composer install..."
& C:\php84\php.exe C:\composer\composer.phar install --no-interaction

Write-Host "Generating app key if missing..."
& C:\php84\php.exe .\artisan key:generate --force

Write-Host "Migrate + seed..."
& C:\php84\php.exe .\artisan migrate --force
& C:\php84\php.exe .\artisan db:seed --force

Write-Host "storage:link..."
& C:\php84\php.exe .\artisan storage:link

Write-Host "Done. Admin: /admin/login  |  API: /api/v1"
& C:\php84\php.exe .\artisan --version
