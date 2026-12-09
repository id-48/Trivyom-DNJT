#!/usr/bin/env bash
# Runs ON the Hostinger server after git pull (also used by GitHub Actions).
set -euo pipefail
APP_DIR="${APP_DIR:-$HOME/apps/Trivyom-DNJT}"
PHP_BIN="${PHP_BIN:-/opt/alt/php83/usr/bin/php}"
cd "$APP_DIR"
git fetch origin main
git reset --hard origin/main
if [ -f composer.phar ]; then
  "$PHP_BIN" composer.phar install --no-dev --optimize-autoloader --no-interaction
elif command -v composer >/dev/null 2>&1; then
  composer install --no-dev --optimize-autoloader --no-interaction
else
  echo "Composer missing" >&2
  exit 1
fi
mkdir -p storage/Data storage/Invoices storage/logs
chmod -R ug+rwx storage || true
echo "Deployed $(git rev-parse --short HEAD) at $(date -u +%Y-%m-%dT%H:%M:%SZ)"
