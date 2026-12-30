# Phase 8.2 — opt-in TOTP MFA (v0.8.0-rc.2)

Demo staging only; live guard remains blocked. Compatible with existing PHP 8.3/Symfony, MySQL 8 or SQLite. No external service, Python runtime, QR provider or added Composer dependency.

- Enrollment: authenticated Account > MFA, verify current password, explicitly acknowledge no recovery, manually enter the unique key into an authenticator as Time-based (SHA-1, 6 digits, 30 seconds). Pending encrypted key expires in five minutes. Confirm using OTP, then login again with the next code.
- Login: after password, an enrolled account cannot read or mutate portal/admin resources until a valid OTP. Challenge expires after five minutes; five submitted attempts per five minutes per account. Enrollment uses five attempts per 15 minutes. CSRF and no-store enforced.
- At-rest encryption: AES-256-GCM with random nonce and account-specific AAD, HKDF-derived key from APP_SECRET. Keep APP_SECRET stable, securely backed up separately; rotating or losing it without a supported rekey procedure makes enrolled keys unreadable. No plaintext TOTP seed or code is recorded in audit or application logs. Keep prod debug disabled, avoid request body capture and protect session/cache files.
- Atomic conditional counter update rejects previously accepted or older steps, including concurrent sessions. Clock window ±1 step. Password or enrollment changes invalidate old session tokens on the next protected request. Successful challenge rotates session ID. Existing accounts unaffected until opt-in.
- Migration adds two nullable app_user fields; safe forward migration with verified backup; destructive down blocked. Readiness includes new migration. Review actual database and host clock synchronization.
- NO self-service disable/reset, recovery codes, enforcement or real-data enrollment until Phase 8.3 supervised recovery and security review. Use disposable synthetic accounts, not the sole staging administrator. TOTP is not phishing-resistant. Staging operator UAT, key custody/rekey plan and independent security review remain required.

## Operator UAT
With disposable account, test enroll, stale session denial, admin/portal bypass rejection, CSRF, wrong code, timeout, rate limit, successful OTP, replay from second session, audit and logout. Keep staging access restricted. Confirm actual HTTPS, PHP OpenSSL, clock synchronization, shared session/cache/locking if multi-instance. Do not deploy to production.

Standard: RFC 6238 (https://www.rfc-editor.org/rfc/rfc6238). 
