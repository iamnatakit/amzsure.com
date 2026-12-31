# Plesk/MySQL staging deployment runbook

This targets a restricted **demo staging** site, not live AMZSURE transactions. Verify hosting features and access with the operator; do not expose customer data.

## Prerequisites
- Separate staging subdomain, HTTPS certificate, access restriction (password protection/VPN/allowlist), PHP 8.3, Composer 2 or packaged vendor, SSH/terminal or hosting-administrator support.
- Extensions pdo_mysql, mbstring, intl, OpenSSL, fileinfo, ctype, iconv. Set upload_max_filesize >= 6M and post_max_size >= 8M for 5 MB demo upload. Confirm logs and sessions outside public.
- Separate empty MySQL 8 database/user, no root; migration user needs schema privileges during deploy. Runtime account should be narrower after migration (separate credentials recommended). Never embed credentials in Git or artifact.
- Configure known reverse proxy address if required; never use wildcard trust. Verify proxy strips attacker-provided forwarded headers. Actual TLS must be tested on host.
- Document root MUST be project/public; var/, vendor/, config/, .env* and deployment files outside web root. Apache .htaccess supplied; verify rewrite and static headers on actual hosting. If Nginx serves directly, have hosting operator verify equivalent restrictions.
- Linux shell utilities for encrypted backups: mysql, mysqldump, gpg, openssl, tar, coreutils. Backup passphrase and database client option file mode 0600, stored outside web and separately.

## Deploy
1. Download amzsure-staging-phase8 artifact from passing CI; verify with **sha256sum -c amzsure-v0.8.0-rc.5.tar.gz.sha256**. Extract in new release directory, not existing live document root. If Python 3.12+ is available, use the checked unpacker from the matching source commit: `python3 deploy/unpack-release.py archive.tar.gz archive.tar.gz.sha256 /private/new-release`. Require the matching passed package-UAT job and its evidence before installing. Do not copy developer database or var.
2. Configure .env.production.example values (replace placeholders; generate APP_SECRET using openssl rand -hex 32). Set exact staging host and URL-encoded password in DATABASE_URL. Keep APP_MODE=demo and APP_DEPLOYMENT=staging. Use a 0600 .env.local outside public/ if PHP-FPM does not propagate the shell environment; verify web and CLI are both in prod mode, not only CLI preflight.
3. Enable staging access restriction, stop existing queue/writers. For upgrades take verified backup. Run **php bin/console app:release:preflight --target=staging --config-only**; confirm correct target.
4. Run **MIGRATION_BACKUP_CONFIRMED=YES bash deploy/prepare-staging.sh** (export app environment to shell; for the verified bundled vendor package use `MIGRATION_BACKUP_CONFIRMED=YES bash deploy/prepare-staging.sh --bundled-vendor` instead). Do not set maintenance during this script's preflight; block access externally during update.
5. For demo only, run php bin/console app:seed-demo-catalog and provision a unique local admin with php bin/console app:create-user admin@example.test "Staging Admin" ROLE_ADMIN interactively. Do not use a default password. Configure root to public/ and inspect permissions.
6. Verify /health, /ready, /login, /admin/operations, headers and HTTPS. Attempt requests to /.env, /var, /vendor and confirm inaccessible. Check UAT. Protect staging access despite robots/noindex.
7. If desired use Plesk Scheduled Tasks for demo worker only: cd /absolute/project && /path/to/php bin/console app:marketing:dispatch-demo --limit=100. Stop during backup/maintenance. This never sends messages to providers. Configure PHP error log collection and readiness alerting.
8. Record exact commit, checksum, host preflight and UAT. Do not switch live domain or enable transactions.

## Backup & restore
Enable APP_MAINTENANCE=1 in serving environment, stop all scheduled jobs/writers, verify requests are blocked, then use:

    APP_MAINTENANCE=1 bash deploy/backup-mysql.sh /private/mysql.cnf amzsure_stage /project/var/private-documents /private/backups /private/gpg.pass

Protect encrypted archive separately, retain checksum and passphrase with controlled access. Restore to a different empty database and empty document path:

    APP_MAINTENANCE=1 RESTORE_CONFIRM=RESTORE_TO_amzsure_restore bash deploy/restore-mysql.sh /private/backups/actual-file.tar.gz.gpg /private/mysql.cnf amzsure_restore /private/restore-docs /private/gpg.pass

Verify row counts, hashes, schema, login and representative flows in isolated restored staging. Do not overwrite existing app or source DB. Rollback after incompatible migrations uses isolated pre-migration restore, app release rollback and explicitly approved switch, not destructive migration down. Define RPO/RTO, offsite policy, key custody, expiry and incident response before live operation.

## Phase 7 optional sandbox worker
Leave APP_SANDBOX_WEBHOOK_SECRET blank if the signed local callback is not required. For synthetic callback testing generate a separate strong random key outside the repository, and set in both CLI and web environment. The optional scheduled task `php bin/console app:insurance:sandbox:dispatch --limit=50` processes due local simulator records only (no network calls). Stop it during backup/maintenance. Use [Phase 7](PHASE-7.md) for operator UAT.

## Phase 8.2 MFA operator constraints
Keep APP_SECRET stable across upgrades and back it up securely. Confirm host clock synchronization. Use only disposable synthetic accounts for MFA until recovery is implemented; avoid enrolling the only staging administrator. See [Phase 8.2](PHASE-8.2.md).

## Phase 8.3 MFA recovery
Use disposable staging accounts. Save recovery codes offline; new enrollment issues ten codes. For previously enrolled accounts, sign in normally and issue a set under MFA > recovery codes with password and fresh OTP. Back up the app database and APP_SECRET securely. Recovery cannot be completed without a valid password and unused code; no administrator override or real notifications. See [Phase 8.3](PHASE-8.3.md).

## Phase 8.4 document security
Default APP_DOCUMENT_SCAN_MODE=blocked. For disposable synthetic UAT only, explicitly use demo. To enable local antivirus verification, have hosting operator provision ClamAV clamd with current signatures, socket accessible to PHP-FPM, size limits >=5 MB, set APP_DOCUMENT_SCAN_MODE=clamd and APP_DOCUMENT_CLAMD_SOCKET to the absolute Unix socket path. No TCP or external document transfer. Mode change from demo to clamd blocks demo-checked documents. Never upload actual customer data. See Phase 8.4 for legacy and key custody constraints.

## Phase 8.5 local monitoring
Add a Plesk Scheduled Task with PHP 8.3 CLI from the private project directory, e.g. `cd /absolute/private/project && /path/to/php bin/console app:security:monitor`. Suggested interval 5 minutes. Exit 0 OK, 1 ALERT, 2 UNAVAILABLE. Route stdout to operator-controlled private logs, rotate logs and configure operator notification if hosting supports it. No built-in real email/SMS delivery. Verify scheduled task and monitoring ownership on actual hosting. See Phase 8.5.
