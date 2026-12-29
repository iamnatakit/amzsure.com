#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${APP_ENV:-}" == prod && "${APP_DEBUG:-}" == 0 && "${APP_MODE:-}" == demo && "${APP_DEPLOYMENT:-}" == staging ]] || { echo "Set explicit staging environment first." >&2; exit 2; }
[[ "${MIGRATION_BACKUP_CONFIRMED:-}" == YES ]] || { echo "Confirm verified pre-migration backup or empty database." >&2; exit 2; }
case "${1:-}" in
  "") [[ "$#" -eq 0 ]] || exit 2; composer install --no-dev --no-interaction --prefer-dist --classmap-authoritative ;;
  --bundled-vendor) [[ "$#" -eq 1 && -f vendor/autoload.php && -f vendor/composer/installed.php ]] || { echo "Verified bundled dependencies required." >&2; exit 2; }; php -r 'require "vendor/autoload.php";' ;;
  *) echo "Unknown option." >&2; exit 2 ;;
esac
php bin/console app:release:preflight --target=staging --config-only
mkdir -p -m 700 var/private-documents
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
php bin/console cache:clear --env=prod --no-debug
php bin/console app:release:preflight --target=staging
