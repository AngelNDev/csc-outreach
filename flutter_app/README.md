# CSC Outreach — Flutter App

A Flutter mobile/web client for the CSC Outreach PHP + SQLite backend in this repository.

## What it does

- Dashboard stats (total professors, universities, daily quota)
- Filterable/searchable professor list (status, university, sort, search)
- Preview outreach / follow-up email
- Send outreach / follow-up email (calls backend API)
- Mark professor status (accepted / rejected / reset)
- Configurable backend URL (Settings)

## Prerequisites

- [Flutter SDK](https://docs.flutter.dev/get-started/install) (3.22+ recommended)
- The PHP backend running (see root `README.md`)

## Setup

From this `flutter_app/` folder:

```bash
# 1. Generate platform folders (android/ios/web) if they are missing
flutter create . --project-name csc_outreach_app --org com.example

# 2. Install dependencies
flutter pub get

# 3. Run (pick a device)
flutter run
```

### Backend URL

Open the app → **Settings** (gear icon) and set the API base URL to your backend `api.php`.

Examples:

- Local PHP server on your machine (Android emulator): `http://10.0.2.2:8000/api.php`
- Local PHP server on your machine (desktop/web): `http://127.0.0.1:8000/api.php`
- Hosted backend: `https://your-domain.example/api.php`

The backend is the PHP app in the repository root (`api.php`). It already includes CORS headers for the mobile client.

## Run against the local backend

From the repository root:

```bash
php -S 0.0.0.0:8000
```

Then point the app to `http://10.0.2.2:8000/api.php` (emulator) or `http://<your-lan-ip>:8000/api.php` (real device).

## Build

```bash
# Android APK
flutter build apk --release

# Web
flutter build web --release
```

## Notes

- Sending emails uses the backend's configured SMTP/Gmail credentials (`php_credential.txt` / settings). The Flutter app does not store SMTP secrets.
- The backend stores data in `data/app.db` (SQLite).
- For GitHub-hosted Flutter web builds, this repo includes a GitHub Actions workflow (`.github/workflows/flutter-web.yml`).
