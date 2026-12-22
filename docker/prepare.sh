#!/bin/sh
set -eu

test -f .env || cp .env.example .env
chmod 600 .env
# Compose also starts dependencies of one-off test containers.
if ! test -f vendor/autoload.php || ! sha256sum --status -c vendor/.installed 2>/dev/null; then
    composer install --no-interaction --no-progress --prefer-dist
    sha256sum composer.json composer.lock > vendor/.installed
fi
php docker/settings.php
