#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ "${APP_ENV:-}" == prod && "${APP_DEBUG:-}" == 0 && "${APP_MODE:-}" == demo && "${APP_DEPLOYMENT:-}" == staging ]] || { echo "Set explicit staging environment first." >&2; exit 2; }
[[ "${MIGRATION_BACKUP_CONFIRMED:-}" == YES ]] || { echo "Confirm verified pre-migration backup or empty database." >&2; exit 2; }
composer install --no-dev --no-interaction --prefer-dist --classmap-authoritative
php bin/console app:release:preflight --target=staging --config-only
mkdir -p -m 700 var/private-documents
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
php bin/console cache:clear --env=prod --no-debug
php bin/console app:release:preflight --target=staging
