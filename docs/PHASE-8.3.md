# Phase 8.3 — MFA recovery codes (v0.8.0-rc.3)

Restricted synthetic staging only, no live transactions. PHP/Symfony + SQLite/MySQL, no additional runtime or external provider.

- First enrollment and authenticator replacement generate ten independent 128-bit random codes. Display once in a no-store response after invalidating session; store only account-bound SHA-256 digests. Save offline; no email, SMS or logs. Existing enrolled accounts can generate a first set or replace a set only with a normal MFA session, current password and a fresh TOTP; all old codes revoked.
- Password authentication followed by an unused code consumes it atomically using compare-and-swap on the digest list. Shared challenge rate limit covers both TOTP and recovery. Recovery session is bound to account/password/secret/current digest set, expires after five minutes and can only access authenticator replacement (and public routes/logout). A later code use or code-set regeneration invalidates earlier recovery sessions.
- Replacement requires password again, new encrypted seed and confirmation OTP; atomically changes authenticator and digest set, invalidates prior authenticated sessions on next refresh, logs out current session and displays new codes once. No account/business access using recovery alone.
- Migration adds one nullable text field to app_user; no data deletion. Prior accounts remain usable. Backup and restore are mandatory around schema changes.
- Audit events: auth.recovery_codes_issued, auth.recovery_code_used, auth.recovery_code_failed, auth.recovery_codes_failed, auth.mfa_recovered. No raw code, seed or password in audit events.
- No recovery when password and available factors are lost, no self-service password reset without current password, no administrator bypass, no enforced MFA yet. External security notifications, supervised identity verification, privileged enrollment enforcement, independent security review and actual Plesk UAT remain pending. NIST SP 800-63B recovery guidance informs the design; this increment does not assert compliance.

## Operator tests
Enroll disposable account; save codes offline; normal login; direct recovery URL denial; invalid and used code rejected; session limits and restricted routes; replacement reauth + new TOTP; old session revoked and old codes rejected; new TOTP login; regenerate with current password/fresh OTP; verify audit contains no secrets. Keep debug off and do not capture request or response bodies. If both password and authenticator/recovery codes are lost, do not bypass MFA. 
