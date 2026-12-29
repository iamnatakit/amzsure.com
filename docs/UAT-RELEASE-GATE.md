# UAT and release readiness checklist

Use synthetic records only in restricted staging. CI success is not a substitute for operator UAT. Owner signs each row with evidence, date, exact deployed commit.

| ID | Scenario | Acceptance criteria | Operator status |
|---|---|---|---|
| UAT-01 | Installation, hostname & TLS | Correct staging domain, TLS, nonpublic paths denied, preflight ready | PENDING |
| UAT-02 | Identity and RBAC | Agent/viewer denied admin; inactive account fails; session expiry returns login | PENDING |
| UAT-03 | Insurance marketplace | Compare same-category plans, calculate fictional quote, snapshot preserved | PENDING |
| UAT-04 | CRM & sales | Convert lead, submit/review/issue demo, scoped documents, renew/claim | PENDING |
| UAT-05 | Agent network | Recruit application review, team assignment, manager roster only | PENDING |
| UAT-06 | Finance | Schedule sums exact, receipt idempotent, commission once, payout balance and CSV reconcile | PENDING |
| UAT-07 | LMS/Events | Course completion, seat capacity, admin demo check-in | PENDING |
| UAT-08 | Campaigns & Privacy | Default deny, opt-in, pause, withdraw/DNC, queue replay and delay | PENDING |
| UAT-09 | AI | Intent route and human-review audit, actual provider cost zero | PENDING |
| UAT-10 | Backup/DR | Restore different empty staging DB, compare row counts and file hashes, rollback exercise | PENDING |
| UAT-11 | Monitoring | Health/readiness, alerts, log retention, incident response with no customer payload | PENDING |
| UAT-12 | Security & capacity | Independent assessment and representative staging performance under target concurrency | PENDING |

## Live go/no-go
Mandatory: verified insurer and payment adapters with authorized contracts; verified notice/consent, privacy rights and retention/deletion procedures; MFA/secure recovery and role separation; data encryption and malware protection; verified provider/webhook and reconciliation flows; approved LLM/messaging privacy and quality controls; independently reviewed security, realistic load and UAT; operating team backup/restore, alert and incident signoff. Licensing/compliance approved by responsible professionals. No real customers or payments while any item is pending. Live preflight stays BLOCKED and must be redesigned/reviewed before production release.

**Current decision: NO-GO for live production.** Staging/demo candidate can be accepted after operator UAT; no v1.0 release yet.
