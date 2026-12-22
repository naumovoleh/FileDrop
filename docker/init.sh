#!/bin/sh
set -eu

if ! grep -q '^APP_KEY=.' .env; then
    php artisan key:generate --force
fi
mkdir -p public/build storage/app/private/documents
test -w storage/app/private/documents
cp /opt/assets/* public/build/
php artisan migrate --force
