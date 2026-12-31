# AMZSURE module roadmap (36 modules)

This is a proposed scope, not a claim of implementation parity with any existing insurer or broker.

## Foundation / Phase 1
- 01 Public website (initial implemented)
- 14 Agent Portal (initial implemented)
- 33 User & RBAC (role and non-admin lifecycle implemented; MFA, recovery and access review pending)
- 35 System Administration (initial admin accounts and audit console; demo catalog admin implemented; real provider/config admin pending)
- 36 Audit & Security (application audit + baseline security headers implemented; external immutable audit and monitoring pending)

## Sales / Phase 2
- 02 Insurance Marketplace (demo catalog implemented)
- 03 Premium Calculator (fixed fictional premiums, adapter implemented)
- 04 Insurance Comparison (2–3 available demo plans)
- 05 Quotation (catalog snapshot and browser-print demo)
- 06 Sales Order (demo status workflow)
- 07 Policy Management (demo tracking and reference)
- 08 Renewal Management (demo work queue; notifications pending)
- 09 Claims Management (demo submission and tracking)
- 10 Customer CRM (demo profiles and activity timeline)
- 11 Lead Management (demo pipeline, creation/assignment and conversion)
- 29 Document Management (private demo upload/download; AV and encryption pending)
- 30 Insurance API Gateway (demo adapter implemented; real providers pending)

## Agents, finance / Phase 3
- 12 Payment Management (admin-only simulated collection and receipt adapter)
- 13 Installment Management (1–12 fictional installments; no lending)
- 15 Agent Recruitment (internal demo application & review; no automated licensing/account issuance)
- 16 Team Management (team roster and profile assignment)
- 17 Commission Management (single-level demo rate snapshot; credit once after full payment)
- 18 Referral Management (non-remunerated internal attribution; real incentive arrangements not implemented)
- 19 Wallet Management (demo ledger balance, simulated payout requests and approval)
- 20 Promotion Management (time-limited demo discount snapshots)
- 31 Business Analytics (owner-scoped demo financial and network KPIs)
- 32 Accounting & Finance (demo double-entry event journal, reconciliation and CSV; not full statutory accounting)

## AI and marketing / Phase 4
- 21 Learning Management (demo course, lessons, enrollment and completion tracking)
- 22 Seminar Management (demo schedule, capacity, registration and admin check-in)
- 23 Marketing Automation (approved template campaigns, triggers, delay queue and local dispatcher)
- 24 Email Marketing (consent-gated demo queue, welcome and inbound autoresponder; no actual mail)
- 25 AI Insurance Assistant (local canned specialist responses; LLM integration pending)
- 26 AI Lead Qualification (rule-based activity readiness score and human review)
- 27 AI Multi-Agent Routing (deterministic intent/complexity routing, tier and token heuristic; no model calls)
- 28 Omnichannel Communication (unified synthetic email/LINE/Messenger/webchat/SMS inbox and queue; provider integrations pending)
- 34 PDPA & Compliance (demo consent/DNC gate, notice history and request register; legal and production privacy review pending)

## Deployment gate / Phase 5
- Staging release candidate v0.5.0-rc.1: configuration and runtime guards, session limits, structured operational logging, readiness, admin operations dashboard, deployment artifact, CI load smoke, encrypted backup/restore drill and UAT checklist implemented.
- Ready-for-demo/staging evidence must be checked against the exact CI run and actual host preflight. Live release remains BLOCKED.
Real insurer integrations, signed approvals, licensing, PDPA controls, payment security, independent security review, full UAT, backups, restore drills, MySQL staging verification and monitored deployment are mandatory before real transactions. Neither roadmap completion nor demo functionality alone authorizes production.

## Phase 6 — verified package installation and staging UAT
- Release candidate v0.6.0-rc.1 with checksum verification, bundled-vendor fresh MySQL staging installation and HTTP UAT rehearsal. Verify exact passing CI run; real Plesk deployment and operator sign-off remain pending. See [Phase 6](PHASE-6.md).

## Phase 7 — local insurance provider sandbox
- Motor Catalog integration with HORIZON/LUMINA/ATLAS fictional providers, persistent idempotent submission queue, bounded retry, signed event receipt/replay validation and admin reconciliation. External insurer sandbox/production interfaces, real rates and issuance remain pending. See [Phase 7](PHASE-7.md).

## Approved extension — M39 Corporate Insurance Management (increment 1)
- Four catalog segments: personal life, personal non-life, corporate life, corporate non-life. Explicit Keyman and corporate property demo plans, corporate overview, admin catalog and CRM categories; legacy ambiguous health/business categories remain accessible but unclassified. See [M39](M39-CORPORATE-INSURANCE.md).
- Corporate account profiles, risk surveys, employee census, specialist workflows, approved real product data, insurer authorization, underwriting and live issuance remain future. IDs M37/M38 and other proposed extensions are not included in this increment.

## Phase 8 — account security increment 1
- Self-service password rotation, rate limit, audit, session invalidation and consistent new-password bounds. See [Phase 8](PHASE-8.md). MFA, account recovery, privileged separation of duties, production monitoring and independent review remain outstanding.

## Phase 8.2 — TOTP MFA
- Opt-in enrollment and login challenge, encrypted per-account TOTP key, replay counter, session gate and audit. Mandatory enrollment and supervised recovery remain pending. See [Phase 8.2](PHASE-8.2.md).

## Phase 8.3 — account recovery
- Hashed single-use recovery codes, one-time issuance, restricted session to replace authenticator; revokes previous secrets and codes on completion. Enforced MFA, independent review, lost-all-factors recovery and external notifications remain pending. See [Phase 8.3](PHASE-8.3.md).

## Phase 8.4 — document security
- New uploads use authenticated encryption and scan provenance. Local clamd adapter; blocked default; synthetic demo mode only. Legacy downloads denied until controlled migration. Actual ClamAV installation/signatures, operator UAT, key custody and privacy lifecycle remain pending.

## Phase 8.5 — local security monitoring
- Admin-only security dashboard and read-only Scheduled Task command with 15-minute/24-hour audit aggregates, threshold warnings and ClamAV reachability status. External alert routing, immutable logging, real hosting verification, access review and incident response sign-off remain pending.
