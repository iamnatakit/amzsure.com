# Phase 6 — package installation and staging UAT rehearsal

Release candidate **v0.6.0-rc.1**; target Symfony 7.4 / PHP 8.3 / MySQL 8.
Phase 6 verifies an actual release bundle in an isolated runner, not a production or Plesk deployment.

## Deliverables
- Actions artifact `amzsure-staging-phase6`: release tar.gz, SHA-256 manifest, Phase 5 readiness, benchmark and restore drill evidence.
- `amzsure-phase6-uat-evidence`: independent job downloads the exact bundle, checks SHA-256 and extracts into a new directory, installs bundled dependencies without Composer, migrates a fresh non-root MySQL database, validates schema, initializes synthetic catalog, and runs HTTP checks. The installed package is the HTTP target.
- Safe unpacker rejects unsafe paths, links, duplicate entries, private/runtime files, invalid manifests and existing destinations. A checksum verifies integrity against the downloaded manifest, not independent publisher authenticity.
- Synthetic fixture provision requires explicit staging confirmation, a private transient credential file, and an empty account/customer store. No credentials or test database included in either artifact.
- Operator runbook: [PLESK-STAGING.md](PLESK-STAGING.md). Use only a restricted, separate staging domain, database, and synthetic data.

## Rehearsal acceptance
Evidence must be downloaded from the exact passing CI run, matching the package checksum. The following are automated checks, not operator sign-off. Where a scenario only opens a route, it is a smoke test, not full feature acceptance.

| Area | Rehearsal coverage | Actual Plesk operator |
|---|---|---|
| Installation | SHA-256, fresh extraction, bundled vendor, MySQL migration/schema, readiness | PENDING |
| HTTP | HTTPS proxy simulation, unknown host rejection, security headers, private path denial | PENDING |
| Identity | Four roles and two separate agents; login, RBAC, CSRF, owner-scoped list | PENDING |
| Sales | Synthetic customer creation, quote draft, demo submission and persistence | PENDING |
| Portal | CRM, orders, policy, network, finance, LMS, marketing, privacy and AI route smoke | PENDING |
| Admin | Dashboard, catalog, network, promotions, learning, operations route smoke | PENDING |
| Recovery | Previous readiness job encrypted backup/restore exercise | PENDING |
| Live transaction | Explicitly blocked | NO-GO |

Review the JSON report for actual PASS/FAIL and the full [UAT release gate](UAT-RELEASE-GATE.md). Actual Plesk TLS/rewrite/FPM, scheduled tasks, backup and independently witnessed business UAT are not validated by a loopback PHP server. No insurer, payment, messaging or LLM provider calls; real customer records prohibited. No live deployment, no production capacity claim.
