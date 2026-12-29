#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ $# -eq 5 ]] || { echo "Usage: restore-mysql.sh ARCHIVE CLIENT_CNF EMPTY_DB EMPTY_PRIVATE_DOCS PASSPHRASE_FILE" >&2; exit 2; }
archive="$(realpath "$1")"; cnf="$(realpath "$2")"; db="$3"; docs="$(realpath -m "$4")"; pass="$(realpath "$5")"
[[ "$db" =~ ^[A-Za-z0-9_]+$ && "${RESTORE_CONFIRM:-}" == "RESTORE_TO_$db" && "${APP_MAINTENANCE:-}" == 1 ]] || { echo "Require maintenance and RESTORE_CONFIRM=RESTORE_TO_<empty_db>." >&2; exit 2; }
[[ -f "$cnf" && -f "$pass" && "$(stat -c %a "$cnf")" == 600 && "$(stat -c %a "$pass")" == 600 ]] || exit 2
[[ "$docs" != "/" && ! -L "$4" ]] || exit 2
case "$docs/" in */public/*) echo "Private storage must be outside public." >&2; exit 2;; esac
mkdir -p -m 700 "$docs"
[[ -z "$(find "$docs" -mindepth 1 -print -quit)" ]] || { echo "Target private storage is not empty." >&2; exit 2; }
[[ "$(mysql --defaults-extra-file="$cnf" --batch --skip-column-names "$db" -e 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')" == 0 ]] || { echo "Target database is not empty." >&2; exit 2; }
(cd "$(dirname "$archive")"; sha256sum --check --status "$(basename "$archive").sha256")
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
gpg --batch --yes --pinentry-mode loopback --passphrase-file "$pass" --decrypt --output "$tmp/payload.tar.gz" "$archive"
while IFS= read -r name; do
 [[ "$name" == database.sql || "$name" == backup-info.txt || "$name" == manifest.sha256 || "$name" == private-documents/ || "$name" =~ ^private-documents/[a-f0-9]{48}$ ]] || { echo "Unsafe archive member." >&2; exit 2; }
done < <(tar -tzf "$tmp/payload.tar.gz")
while IFS= read -r entry; do [[ "${entry:0:1}" == '-' || "${entry:0:1}" == 'd' ]] || exit 2; done < <(tar -tvzf "$tmp/payload.tar.gz")
tar --no-same-owner --no-same-permissions -xzf "$tmp/payload.tar.gz" -C "$tmp"
(cd "$tmp"; sha256sum --check --status manifest.sha256)
source_db="$(sed -n 's/^source_database=//p' "$tmp/backup-info.txt")"
[[ "$source_db" =~ ^[A-Za-z0-9_]+$ && "$source_db" != "$db" ]] || { echo "Restore to a different, empty database." >&2; exit 2; }
mysql --defaults-extra-file="$cnf" "$db" < "$tmp/database.sql"
cp -a "$tmp/private-documents/." "$docs/"
find "$docs" -type f -exec chmod 600 {} +
echo "Restore completed to empty target. Verify schema, table counts and file hashes before switching."
