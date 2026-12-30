# Phase 8 — account security increment 1 (v0.8.0-rc.1)

Scope: existing Symfony demo staging only. No data migration, no external provider, no changes to live release guard.

- All authenticated roles may change only their own password at /portal/security. Viewer read-only business permissions stay unchanged.
- Current password, CSRF, confirmation, distinct new password and account-scoped 5 attempts per 15 minutes. Password bounds on new passwords: at least 12 UTF-8 characters, at most 72 bytes (bcrypt compatibility); no forced rotation or changes to existing stored hashes.
- Atomic conditional password update and audit in one transaction. Other sessions are rejected when the firewall refreshes the account and detects changed password hash; current session invalidated on completion. Concurrent changes rejected.
- Audit records auth.password_changed and auth.password_change_failed without credentials or request contents. No self-service bypass for forgotten password. No automatic admin reset.
- Test both SQLite and MySQL, then isolated extracted package UAT. Verify exact CI commit/run and artifact checksum before installation.

## Operator staging checklist
1. Use restricted HTTPS Plesk staging and exact passing artifact. Follow PLESK-STAGING.md, separate DB, no real PII.
2. Login as agent and viewer, access Account, test missing CSRF (403), incorrect current password (422), rate limit (429) and successful rotation.
3. Confirm prior session and prior password fail; new password works; inspect audit without secrets.
4. Establish monitored backup/restore, access review, log retention/access controls, and incident contacts. Review PHP-FPM session/cache configuration; distributed installations need shared limiter storage and locking.
5. Do not enable live mode. MFA enrollment and recovery, privileged role separation, document AV/encryption, privacy lifecycle, independent penetration testing and formal operator sign-off remain explicit blockers.
