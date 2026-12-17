@echo off
setlocal EnableDelayedExpansion
cd /d "%~dp0"
title CSC Outreach Desktop

echo ============================================
echo   CSC Outreach - Desktop (Electron)
echo ============================================
echo.

where node >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] Node.js not found on PATH.
    echo Install Node.js 18+ from https://nodejs.org/ and try again.
    echo.
    pause
    exit /b 1
)

where npm >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] npm not found on PATH.
    echo Reinstall Node.js from https://nodejs.org/ and try again.
    echo.
    pause
    exit /b 1
)

echo [OK] Node:
node -v
echo [OK] npm:
npm -v
echo.

if not exist "node_modules\electron\package.json" (
    echo Installing desktop dependencies (first run)...
    call npm install
    if %errorlevel% neq 0 (
        echo.
        echo [ERROR] npm install failed.
        pause
        exit /b 1
    )
    echo.
)

echo Starting CSC Outreach Desktop...
echo (The app will start a local PHP backend using the existing SQLite database.)
echo.

call npm start

if %errorlevel% neq 0 (
    echo.
    echo [ERROR] Desktop app exited with an error.
    echo Make sure PHP 8.x is installed and available on PATH, or set PHP_PATH.
    echo Example: set PHP_PATH=C:\php\php.exe
    echo.
    pause
)
