FROM php:8.2-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev curl ca-certificates \
    && docker-php-ext-install pdo pdo_sqlite \
    && rm -rf /var/lib/apt/lists/*

ARG CACHE_BUST=2026-12-17c
WORKDIR /app
COPY . /app
RUN chmod +x /app/start.sh

# The SQLite DB and credentials should be mounted/provided at runtime:
#   -v ./data:/app/data
#   -v ./php_credential.txt:/app/php_credential.txt:ro
# Optionally set DB_DOWNLOAD_URL to a .gz sqlite DB to bootstrap on first boot.
ENV PORT=8000
EXPOSE 8000

CMD ["sh", "/app/start.sh"]



