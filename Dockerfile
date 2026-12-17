FROM php:8.2-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev \
    && docker-php-ext-install pdo pdo_sqlite \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . /app

# The SQLite DB and credentials should be mounted at runtime:
#   -v ./data:/app/data
#   -v ./php_credential.txt:/app/php_credential.txt:ro
EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "/app"]
