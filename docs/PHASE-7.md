# Phase 7 — motor insurance provider sandbox

Release candidate v0.7.0-rc.1. This is a **local simulator**, not a connection to an insurer's own sandbox or production API.

## Workflow
1. Login to Agent Portal; select Sandbox API. Compare the three fictional motor catalog providers (HORIZON, LUMINA, ATLAS). These compare static seeded premiums, not live price responses.
2. Create a Motor Catalog quotation for a synthetic customer, submit its demo Sales Order, and queue it in Sandbox API. One provider submission per eligible order; server-generated persistent idempotency key and unique order/reference constraints prevent duplicate logical submissions.
3. Select a simulation: SUCCESS / TIMEOUT_ONCE / REJECT / UNAVAILABLE. Only current motor catalog quotes with known fictional provider codes and plans are eligible.
4. Administrator dispatches due submissions using the interface or:
   `php bin/console app:insurance:sandbox:dispatch --limit=50`.
   Retry waits 30 then 60 seconds, maximum three attempts. Timed-out calls reuse the original key. Exhausted requests become FAILED; create a separate synthetic order for another scenario.
5. Successful dispatch returns an opaque deterministic reference and goes AWAITING_WEBHOOK. A signed callback or admin Reconcile completes the sandbox result. The source order and policy remain unchanged; this is NOT issuance.
6. Admin can reconcile a missing callback (RECOVERED), compare a matching result (MATCH), or mark conflicting terminal state MISMATCH without silently overwriting it.

## Callback contract (simulator only)
`POST /webhooks/sandbox/insurance`
- Disabled by default. If testing it, separately generate a secret (e.g. `openssl rand -hex 32`) and set APP_SANDBOX_WEBHOOK_SECRET in secret management or private .env.local, not Git.
- Content-Type application/json; body <= 4096 bytes; exactly these string fields: event_id, provider, reference, status.
- X-Sandbox-Timestamp = current Unix seconds; X-Sandbox-Signature = lowercase HMAC-SHA256 hex of timestamp + "." + the exact raw body, using dedicated secret. Reject timestamps more than 300 seconds away, invalid signature, unknown references, wrong providers, conflicting status or reused event ID with different body.
- 200 APPLIED or DUPLICATE (identical authenticated replay), 400 invalid event, 401 signature failure, 404 unknown reference, 409 conflict (or concurrent DB update; retry lookup), 413 oversized, 415 wrong media type, 429 rate limit in prod, 503 disabled or deployment blocked.
- Admin's Simulate signed webhook uses the same verification and ingestion code. HTTP UAT separately tests the real local endpoint. A normalized event receipt and SHA-256 body hash are stored, not raw payload, credentials or signatures.
- Synthetic event example fields: event_id "EVT-SYNTHETIC01", provider "HORIZON", reference "SBOX-0123456789ABCDEF0123456789ABCDEF", status "ACCEPTED". Reference must come from an actual queued sandbox record.

## Data isolation and limits
No customer name, address, vehicle identifiers, documents, payment data or real policy data is passed to the adapter. It accepts only fictional provider/plan codes, premium minor units, scenario and opaque key. No network client or provider endpoint is registered. No cost or provider traffic. Role and ownership constraints apply, CSRF protects interactive actions, HMAC/replay controls protect webhook, prod runtime requires TLS and explicit hosts. Optimistic revision and unique constraints protect persisted state; local calls are deterministic and have no external side effects. Production-grade concurrent distributed outbox, provider-specific retry rules and real provider reconciliation are still future requirements.

## Release evidence
- SQLite and MySQL regression suites test timeout, retry exhaustion, stable reference, idempotency, rejection, missing callback recovery, mismatch, HMAC tamper/staleness, duplicate and conflicting events, RBAC and owner isolation.
- Fresh package UAT exercises Motor Catalog -> quote -> demo order -> sandbox queue -> dispatch -> signed callback -> replay -> reconciliation against an isolated MySQL instance. Other modules retain their Phase 6 smoke coverage.
- Download artifacts amzsure-staging-phase7 and amzsure-phase7-uat-evidence from the matching passing commit and CI run. Operator Plesk deployment/UAT remains PENDING.

## Before real provider integration
Obtain authorization and actual API specifications, insurer/broker approval, sandbox credentials, allowed coverage/product/rating inputs, KYC and consent rules, TLS/mTLS and callback signing requirements, error/retry/idempotency semantics, audit retention, reconciliation/renewal/cancellation rules and certification process. Build a distinct reviewed provider adapter using real contract, never substitute this simulated contract. Licensed/compliance review, data protection, payments, pen test, production monitoring, capacity and operator UAT still required. Live mode stays blocked.
