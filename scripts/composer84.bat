@echo off
setlocal
set PHP84=C:\php84\php.exe
if not exist "%PHP84%" (
  echo PHP 8.4 not found at %PHP84%
  exit /b 1
)
"%PHP84%" C:\composer\composer.phar %*
endlocal
