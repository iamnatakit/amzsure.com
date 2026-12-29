# Phase 4 — Academy, AI & Marketing (v0.4.0-alpha)

All functionality in this release is a local demonstration. Never enter real customer data. No actual emails, SMS, LINE/Messenger messages, remote webchat, LLM calls, licensed training, advice, consent evidence or privacy-rights fulfillment are provided.

## Scope
| Module | Demonstration |
|---|---|
| 21 LMS | Admin creates draft courses and text lessons, publishes, agent enrolls and confirms completion; progress and date |
| 22 Seminars | Event schedule, capacity, owner registration, admin simulated check-in |
| 23 Automation | Owner-scoped templates, admin-active/paused campaigns, manual or event-triggered queue, delay 0–10080 minutes |
| 24 Email | Subject/body templates, consent welcome and inbound autoreply, local processing, zero real messages |
| 25 Insurance Assistant | Six local specialist response routes; only generic education/process guidance |
| 26 Qualification | Explainable readiness score using stage, recorded interest, recorded source, manual decision; never eligibility or risk scoring |
| 27 Multi-agent routing | Thai/English lexical intent, simple/medium/complex heuristic, planned cheap/medium/strong tier, estimated tokens and actual cost zero |
| 28 Omnichannel | Unified local inbox/queue for EMAIL, LINE, MESSENGER, WEBCHAT, SMS; demo adapter boundary |
| 34 Privacy | Default deny, per-channel consent and DNC, global DNC, notice version and append-through-UI history, access/correct/erase/withdraw request register |

## Queue and privacy
- Customers and campaigns must share the same owner; owner access checks, CSRF, admin-only campaign activation, admin-only local web dispatcher or command. No external destination, SMTP, OAuth, webhook, outbound HTTP or provider credential. Templates contain synthetic text.
- Triggers: MANUAL (one queue item per campaign/customer), CONSENT_GRANTED (one welcome item per campaign/customer, on explicit grant while active), INBOUND_REPLY (one reply per logged inbound event/campaign/customer). Active campaigns do not retroactively enroll previous consents. A manually recorded inbound is not external delivery or identity verification.
- Consent is deny-by-default; each channel requires GRANTED and DNC OFF; ALL DNC overrides channels. Withdrawal/suppression updates queued messages immediately; WITHDRAW request records ALL DNC. Other rights requests track status only; DEMO_CLOSED does not imply actual access, correction, deletion or legal response. Inactive campaigns or revoked consent cannot be marked demo-sent by dispatcher. Dispatch rechecks consent/current campaign and stores optimistic revisions + unique event keys. Concurrent real provider delivery/consent revocation is NOT tested/certified. 
- Local queue command: `php bin/console app:marketing:dispatch-demo --limit=100`. Cron installation intentionally pending Phase 5; a queue item not yet due is left queued. Paused/blocked messages are suppressed and not silently requeued.
- Course completion self-attested; no certification or exam. Courses have draft/published stages, immutable-through-UI lessons after publishing. Seminar registration closes at start or capacity; check-in is demo and can be simulated before start. No payments, public enrollment, reminders or QR. Server timezone shown.
- AI uses deterministic keyword priority (compliance > policy/service > comparison > lead > education > general) and length/match count heuristic; no actual LLM, token billing or quality benchmark. No user prompt persisted (only intent, tier, generic response and heuristic count). Lead qualification score is 10/30/50 stage points, 25 for a recorded valid interest, 25 for a recorded source; closed/converted score 0 and NO_ACTION. Human review does not change CRM state or start marketing.

## Data / deployment
Adds 14 tables without modifying existing customer/order data. Restore verified backups to roll back. GitHub Actions verifies locked dependencies, PHP/Twig, both databases, migrations and schema, integration tests and local queue command. See the exact commit results. For production: provider contracts, verified channel authorization/opt-ins, signed webhooks, rate/abuse controls, queue worker, audit protection, encryption/retention/deletion, actual data subject request handling, privacy/legal review, approved LLM adapter with privacy/quality evaluation, prompt/response safeguards, independent security review, load/concurrency tests, UAT and production deployment. 
