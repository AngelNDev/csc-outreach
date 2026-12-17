# CSC Outreach

A CSC (China Scholarship Council) professor outreach tool with:

- **PHP + SQLite backend** (`index.php`, `api.php`, `src/`, `data/app.db`) — the original web app and API.
- **Flutter client** (`flutter_app/`) — a mobile/web app that uses the same backend API.

## Repository layout

```text
.
├── api.php                 # JSON API used by the web UI and Flutter app
├── index.php               # Original web dashboard
├── src/                    # PHP backend (config, db, mailer, directory logic)
├── data/                   # SQLite database (app.db) - not committed
├── assets/                 # Web UI assets
├── flutter_app/            # Flutter mobile/web client
├── Dockerfile              # Container for hosting the PHP backend
└── .github/workflows/      # GitHub Actions (Flutter web deploy + APK build)
```

## Backend (PHP + SQLite)

### Requirements

- PHP 8.1+ with SQLite (`pdo_sqlite`), curl, mbstring
- A `data/app.db` SQLite database with the `professors` table
- SMTP credentials in `php_credential.txt` (not committed) for sending email

`php_credential.txt` format:

```text
gmail email: you@gmail.com
app password: your_gmail_app_password
```

### Run locally

From the repository root:

```bash
php -S 0.0.0.0:8000
```

Then open:

- Web UI: http://127.0.0.1:8000/index.php
- API: http://127.0.0.1:8000/api.php?action=stats

### API endpoints (used by Flutter)

- `GET  api.php?action=stats`
- `GET  api.php?action=quota_status`
- `GET  api.php?action=professors&filter=all&search=&uni=&region=all&country=all&sort=&offset=0&limit=48`
- `GET  api.php?action=universities`
- `POST api.php?action=preview` (`id`)
- `POST api.php?action=preview_followup` (`id`)
- `POST api.php?action=send` (`id`)
- `POST api.php?action=send_followup` (`id`)
- `POST api.php?action=update_status` (JSON: `{id, status}` where status is `accepted|rejected|reset`)
- `GET  api.php?action=send_counts&filter=all&search=&uni=&region=all&country=all`
- `POST api.php?action=reset_quota`
- `POST api.php?action=test_smtp`
- `GET/POST api.php?action=settings` / `save_settings`

The API returns JSON and includes CORS headers, so it can be used by the Flutter web/mobile client.

## Flutter app

See [`flutter_app/README.md`](flutter_app/README.md).

Quick start:

```bash
cd flutter_app
flutter create . --project-name csc_outreach_app --org com.example
flutter pub get
flutter run
```

In the app, open **Settings** and set the backend URL to your hosted `api.php`.

## Host / develop with GitHub

### 1. Push this repo to GitHub

```bash
git init
git add .
git commit -m "Initial commit: CSC outreach backend + Flutter app"
git branch -M main
git remote add origin https://github.com/<YOUR_USERNAME>/<YOUR_REPO>.git
git push -u origin main
```

> Do **not** commit `php_credential.txt` or `data/app.db` (they are ignored by `.gitignore`).

### 2. Flutter Web on GitHub Pages (frontend hosting)

This repo includes `.github/workflows/flutter-web.yml`.

1. Push to `main`.
2. In GitHub repo settings: **Settings → Pages → Source: GitHub Actions**.
3. The workflow builds `flutter_app` for web and deploys it to GitHub Pages.

After deployment, open the Pages URL and set the **Backend URL** in the app settings to your hosted PHP backend `api.php`.

### 3. Android APK build on GitHub

`.github/workflows/flutter-android.yml` builds a release APK on every push/manual run and uploads it as a workflow artifact.

### 4. Host the PHP backend

GitHub Pages cannot run PHP. Host the backend on any PHP-capable platform and point the Flutter app to it:

- **Docker / VPS** (recommended): use the included `Dockerfile`.
- **Render / Railway / Fly.io / any PHP host**: deploy this repo, ensure `data/app.db` is available, and set SMTP credentials.

Docker example:

```bash
docker build -t csc-outreach .
docker run -p 8000:8000 -v ${PWD}/data:/app/data -v ${PWD}/php_credential.txt:/app/php_credential.txt:ro csc-outreach
```

Then the API is available at `http://localhost:8000/api.php`.

## Security notes

- Never commit real SMTP credentials.
- The API currently allows CORS (`*`) for ease of client use; restrict it to your trusted origin for production.
- Add authentication before exposing the backend publicly (this tool can send email and exposes personal data).
