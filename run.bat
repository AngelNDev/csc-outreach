@echo off
setlocal EnableDelayedExpansion
cd /d "%~dp0"
title CSC Outreach 2

echo ============================================
echo   CSC Outreach 2 - Email Management
echo ============================================
echo.
echo This app stores ALL of its data in the embedded SQLite database data\app.db
echo (professors, settings, university coordinates, scholarships, etc.).
echo.
echo NO MySQL, NO Apache, NO XAMPP required.
echo Any modern PHP 8.x build with the pdo_sqlite extension will run it.
echo.

REM --- Find PHP ---------------------------------------------------
set "PHP="

where php >nul 2>&1
if %errorlevel% equ 0 set "PHP=php"

if not defined PHP if exist "C:\php\php.exe"                set "PHP=C:\php\php.exe"
if not defined PHP if exist "C:\php8\php.exe"               set "PHP=C:\php8\php.exe"
if not defined PHP if exist "C:\xampp\php\php.exe"           set "PHP=C:\xampp\php\php.exe"
if not defined PHP if exist "C:\laragon\bin\php\php.exe"    set "PHP=C:\laragon\bin\php\php.exe"
if not defined PHP if exist "C:\Program Files\PHP\php.exe"  set "PHP=C:\Program Files\PHP\php.exe"

if not defined PHP (
    echo [ERROR] PHP not found on PATH or common install folders.
    echo.
    echo Install PHP 8.x from https://www.php.net/downloads.php
    echo and either add it to PATH, or run this .bat from a folder
    echo where php.exe is available.
    echo.
    echo NOTE: MySQL/XAMPP is NOT a dependency - you do NOT need to install it.
    pause
    exit /b 1
)

echo [OK] Using PHP: %PHP%
%PHP% -v | findstr /r "^PHP"
echo.

echo Checking configuration...
if not exist "php_credential.txt" (
    echo [WARN] php_credential.txt not found - Gmail sending will be disabled until it exists.
)
if not exist "vendor\phpmailer\src\PHPMailer.php" (
    echo [ERROR] PHPMailer not found in vendor/
    pause
    exit /b 1
)
if not exist "src\config.php" (
    echo [ERROR] src\config.php not found
    pause
    exit /b 1
)
if not exist "data\app.db" (
    echo [ERROR] data\app.db not found - the SQLite dataset is missing.
    pause
    exit /b 1
)

echo.
echo Starting server on port 8091...
echo Open http://localhost:8091 in your browser
echo Press Ctrl+C to stop
echo.

REM The embedded dataset has ~470k professor records; the default 512M
REM PHP memory limit is not enough to render the dashboard.
%PHP% -d memory_limit=1024M -S localhost:8091
