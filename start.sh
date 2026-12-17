#!/bin/sh
set -e

DB_PATH="/app/data/app.db"
DB_GZ="/app/data/app.db.gz"
DB_URL="${DB_DOWNLOAD_URL:-}"

mkdir -p /app/data

if [ ! -s "$DB_PATH" ] && [ -n "$DB_URL" ]; then
  echo "Downloading database..."
  if command -v curl >/dev/null 2>&1; then
    curl -L --fail -o "$DB_GZ" "$DB_URL" || rm -f "$DB_GZ"
  elif command -v wget >/dev/null 2>&1; then
    wget -O "$DB_GZ" "$DB_URL" || rm -f "$DB_GZ"
  fi
  if [ -s "$DB_GZ" ]; then
    echo "Extracting database..."
    gzip -dc "$DB_GZ" > "$DB_PATH" || rm -f "$DB_PATH"
    rm -f "$DB_GZ"
  fi
fi

exec php -S 0.0.0.0:${PORT:-8000} -t /app