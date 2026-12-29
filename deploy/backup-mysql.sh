#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ $# -eq 5 ]] || { echo "Usage: backup-mysql.sh CLIENT_CNF DB PRIVATE_DOCS BACKUP_DIR PASSPHRASE_FILE" >&2; exit 2; }
cnf="$(realpath "$1")"; db="$2"; docs="$(realpath -m "$3")"; dest="$(realpath -m "$4")"; pass="$(realpath "$5")"
[[ "${APP_MAINTENANCE:-}" == 1 ]] || { echo "Enable maintenance and stop all writers/queue workers before backup." >&2; exit 2; }
[[ "$db" =~ ^[A-Za-z0-9_]+$ ]] || exit 2
[[ -f "$cnf" && -f "$pass" && "$(stat -c %a "$cnf")" == 600 && "$(stat -c %a "$pass")" == 600 ]] || { echo "Use 0600 credential and passphrase files." >&2; exit 2; }
[[ -d "$docs" && ! -L "$3" ]] || { echo "Private document directory missing or unsafe." >&2; exit 2; }
case "$dest/" in "$docs/"*|*/public/*) echo "Backup destination must be outside public and document storage." >&2; exit 2;; esac
mkdir -p -m 700 "$dest"
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/private-documents"
while IFS= read -r -d '' f; do
  [[ -f "$f" && ! -L "$f" && "$(basename "$f")" =~ ^[a-f0-9]{48}$ ]] || { echo "Unexpected private-storage entry." >&2; exit 2; }
  cp -- "$f" "$tmp/private-documents/"
done < <(find "$docs" -mindepth 1 -maxdepth 1 -print0)
opts=(--single-transaction --quick --no-tablespaces)
if mysqldump --help | grep -q -- 'set-gtid-purged'; then opts+=(--set-gtid-purged=OFF); fi
mysqldump --defaults-extra-file="$cnf" "${opts[@]}" "$db" > "$tmp/database.sql"
[[ -s "$tmp/database.sql" ]] || exit 1
printf 'source_database=%s\ncreated_utc=%s\n' "$db" "$(date -u +%FT%TZ)" > "$tmp/backup-info.txt"
(cd "$tmp"; { printf 'database.sql\0backup-info.txt\0'; find private-documents -type f -print0; } | sort -z | xargs -0 sha256sum > manifest.sha256; tar -czf payload.tar.gz database.sql backup-info.txt manifest.sha256 private-documents)
name="amzsure-$(date -u +%Y%m%dT%H%M%SZ)-$(openssl rand -hex 4).tar.gz.gpg"
gpg --batch --yes --pinentry-mode loopback --passphrase-file "$pass" --symmetric --cipher-algo AES256 --compress-algo none --output "$tmp/$name" "$tmp/payload.tar.gz"
mv "$tmp/$name" "$dest/$name"
(cd "$dest"; sha256sum "$name" > "$name.sha256")
printf '%s\n' "$dest/$name"
