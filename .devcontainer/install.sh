#!/usr/bin/env bash
set -eu
composer install --no-interaction
if [ ! -f .env ]; then
  cp .env.example .env
  php artisan key:generate
fi
touch database/database.sqlite
php artisan migrate --force
npm ci
npm run build
