# Security and deployment checklist (Phase 5 RC)

## Implemented baseline

- Password hashing through Symfony Security; CSRF on all implemented write actions, login and logout; login throttling; secure-cookie flags.
- Four hierarchical roles; server and record-level checks; inactive-account rejection, session invalidation after role/status/password changes.
- Admin portal restricted to ROLE_ADMIN, 25 accounts/page, search, create and edit non-admin accounts. Existing admin accounts cannot be modified through normal UI. Administrator accounts are created by supervised CLI access.
- Application audit events for account create/update, CLI provision, authentication and demo sales writes. Audit metadata only allowlisted status/role fields; never password, token, full request body or customer names. Read-only AUDIT display for admin. Auth log failures emit generic operational error; external monitoring is a future gate.
- CSP, frame restrictions, MIME sniff prevention, privacy/permissions and HSTS on HTTPS; no-store for login/admin/portal.
- Initial and additive migrations plus CI testing on SQLite and MySQL.

## Phase 5 baseline improvements

- Live configuration is blocked; production PHP runtime requires explicit demo/staging, strong secret, non-root MySQL, exact allowed host and HTTPS. Proxy trust must be restricted to exact known proxy addresses.
- 30-minute protected-route idle timeout and eight-hour absolute protected-route lifetime, request size boundary, local marketplace rate limiting, noindex, request IDs, sanitized operational timing log, readiness check and admin dashboard.
- CI staging benchmark and encrypted database/file backup-restore rehearsal; see exact Actions evidence. No third-party DAST or independent penetration testing was performed.

## Pending and mandatory before production

1. MFA for privileged users, secure password reset/recovery, email verification, account/offboarding approvals, documented access reviews and sessions/timeouts.
2. Fine-grained manager/team permissions, finance/compliance separation, service accounts and API credentials with rotation.
3. Global alerting, immutable centralized audit sink with retention and deletion policy, backup encryption, restore drills, clock synchronization, incident response.
4. Continuous dependency audit (lock committed, CI audit configured), SAST/DAST, rate limits on public endpoints, penetration testing and threat model review.
5. Configure trusted proxies and TLS/HSTS on actual hosting; production security headers on static assets and app routes; serve only public/.
6. Secrets in approved environment store, never in public Git; no real data in test, logs or fixtures.
7. UAT with provider-approved integration/data, signed webhooks, secure payments, reconciliation and PDPA review before live activity.

## Plesk / MySQL staging

Set document root to project public/; verify PHP 8.3 and necessary PDO/mbstring extensions. Provide production APP_ENV=prod, APP_DEBUG=0, APP_SECRET from secure storage, and MySQL DATABASE_URL via environment. Use Composer install --no-dev from reviewed lock, run migrations against backed-up staging then production after approval; cache clear/warmup and smoke tests. Ensure var/ outside document root and writable by service account. Configure HTTPS, WAF/rate limiting, log forwarding and backup policy. Deployment workflow must not print credentials. No deployment was performed by this phase.
