# Prefer PHP 8.4 for Swachha Laravel (falls back to PATH php)
$Php84 = "C:\php84\php.exe"
if (Test-Path $Php84) {
    $parts = $env:Path -split ';' | Where-Object { $_ -and ($_ -notmatch '(?i)xampp\\php$') -and ($_ -notmatch '(?i)xampp\\php\\') }
    $env:Path = (@("C:\php84", "C:\composer") + $parts) -join ';'
    Write-Host "Using PHP 8.4:" (& $Php84 -v | Select-Object -First 1)
} else {
    Write-Warning "C:\php84\php.exe not found. Using current PATH php."
    php -v | Select-Object -First 1
}
