# Phase 5 — Staging Release Candidate 0.5.0-rc.1

Phase 5 changes the application from a feature demo baseline to a deployable **staging candidate**. It is not a v1.0 production insurance service. The live gate intentionally cannot be enabled by editing an environment variable.

| Area | Deliverable |
|---|---|
| Runtime protection | Explicit demo/staging mode; APP_ENV=prod requires APP_DEBUG=0, strong secret, non-root MySQL connection, exact host allowlist and HTTPS; maintenance blocks HTTP and demo mutation commands |
| Security | Session idle/absolute timeout for protected routes, request size boundary, public marketplace rate limit, security headers/noindex, CSP-compatible styles, private storage checks |
| Monitoring | Liveness /health, readiness /ready, admin-only /admin/operations, sanitized per-request ID, route name, HTTP status and latency in PHP error log |
| DB | CI tests SQLite and actual MySQL 8; production runtime tests non-root MySQL with locked no-dev dependencies |
| Availability | Synthetic 120-request/8-worker GET benchmark with 0 failures and p95 <= 2000ms gate; ephemeral runner only, not a hosting capacity or SLA estimate |
| DR | Maintenance-gated encrypted database+private file backup and empty-target restore, integrity checks and nonempty restore refusal |
| Package | Locked source plus Composer autoload/vendor; separate SHA256, CI evidence, no runtime data or secrets |
| UAT | Staging acceptance and live go/no-go worksheet in UAT-RELEASE-GATE.md |

See the latest commit-specific GitHub Actions run and downloadable amzsure-staging-rc1 artifact for measured results. Actual Plesk deployment and operator UAT are not performed by CI. Composer package metadata version remains the original manifest; app release version is DeploymentSettings::VERSION.

## Monitoring and safety notes
Liveness only proves the app can respond. Readiness checks safe configuration, maintenance flag, database connection, latest expected migration marker, writable private storage, not full schema integrity; use CLI doctrine:schema:validate before deploy. Public readiness returns only generic status. Operational request logging avoids payloads/query/URLs/user/IP; hosting web-server logs may independently contain access details. Configure centralized log forwarding, retention, alert rules and external monitoring on actual host. IP-based rate limit uses hashed keys and needs a shared cache/lock store if deployed on multiple nodes. HTTPS proxy testing in CI uses trusted loopback forwarded proto, not actual TLS certificates.

Backup uses GPG symmetric AES256 with integrity verification; backup and restore require protected 0600 option/passphrase files kept separately. Plaintext is temporarily created under mktemp, so operator must use encrypted/private temporary storage. Maintenance must be enabled in the web environment and **all** writers/cron stopped; script flag alone does not stop other processes. Restore to a DIFFERENT pre-created empty DB and empty document directory; interrupted restore may leave partial data, discard target and retry. No actual provider data, offsite rotation, key escrow, RTO/RPO measurement or production restore has been performed.

## Release decision
Staging candidate only. Live gate stays blocked pending contracts and licensed workflows, verified provider adapters including payments, messaging and LLM, data processing and retention controls, MFA/recovery, least privilege/separation of duties, malware scanning, audited production reconciliation, independent pentest, actual hosting load/UAT, approved DR and monitoring. No live transaction or production push/merge.
