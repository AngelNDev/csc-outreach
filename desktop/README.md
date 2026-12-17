# CSC Outreach Desktop (Electron)

This folder contains a desktop wrapper for the existing CSC Outreach PHP + SQLite app.

## What it does

- Runs the existing PHP backend from the project root (`../`) using PHP's built-in server.
- Opens the app in an Electron desktop window.
- Uses the same SQLite database: `../data/app.db` (no backend rewrite, no MySQL).

## Prerequisites

- **Node.js 18+** (for Electron)
- **PHP 8.x** with `pdo_sqlite` enabled (same requirement as the web version)

Make sure `php` is available on PATH, or set `PHP_PATH` before launching:

```bat
set PHP_PATH=C:\php\php.exe
```

## Run (development)

```bat
run-desktop.bat
```

Or manually:

```bash
npm install
npm start
```

## Notes

- The desktop app uses the existing backend in the parent folder.
- To point at a different app copy, set `CSC_APP_ROOT` to that folder.
- To open DevTools automatically, set `CSC_DESKTOP_DEVTOOLS=1`.
- The PHP server is started locally on `127.0.0.1` and stopped automatically when the app closes.
