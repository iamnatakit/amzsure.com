# Phase 3 — Agent & Financial Management (v0.3.0-alpha)

## Scope
This is a fictional training environment for AMZSURE. The modules use the existing Symfony/Twig/Doctrine stack. SQLite development and MySQL 8 staging schemas use additive migrations. No real funds, banking data, underwriting, premiums, compensation, credit, lending, legal accounting entries or insurer obligations exist in the application.

| Module | Implemented demonstration |
|---|---|
| 12 Payment | Admin-only simulated receipts, deterministic event identifier, provider interface/demo adapter |
| 13 Installment | 1–12 scheduled fictional installments; no interest; month-end dates clamped; exact integer satang reconciliation |
| 15 Recruitment | Internal candidate application, review/approve/reject, no public collection or automatic account creation |
| 16 Teams | Admin creates teams and assigns an eligible existing account/profile; assigned manager sees roster, not member finance or customer records |
| 17 Commission | Single direct agent only; admin-set demo basis points (0–3000, default form 500), locked at schedule creation; earned once after all installments are simulated settled |
| 18 Referral | Random unique agent referral code, attribution on submission; no payment for recruiting, multi-level commissions or incentive promises |
| 19 Wallet | Demo commission balance, requests and admin decisions, no external withdrawals or bank fields |
| 20 Promotions | Fictional date-window discount, 1–5000 basis points, snapshot stored with payment plan |
| 31 Analytics | Whole-database admin or owner-scoped counts, receipts, outstanding, discount, commission and payout; reconciliation |
| 32 Accounting | Immutable-through-UI double-entry events (same amount for debit and credit), CSV export; not statutory accounts, tax, invoice, financial statement or provider reconciliation |

## Data and transaction rules
- New tables: agent_teams, agent_profiles, recruit_applications, promotions, payment_plans, payment_installments, finance_journals, wallet_payouts.
- Agent profile is unique per account; a payment plan is unique per accepted demo order. The UI creates plans only for existing accepted orders with an active owner and a profile.
- IDs and CSRF tokens checked server-side; agent scope restricted to own records, admin can see all, viewer read-only. Manager roster does not grant member sales/financial access.
- Schedule records gross, discount (rounded down to satang), net, rate and commission (rounded down to satang); remainders assigned one satang each to earliest installments, so the schedule sums exactly to net. Existing quote is unchanged. No fee or interest. Dates use server timezone.
- Settlement may be manually recorded by admin regardless of due date; no card, bank transfer, payment URL, webhook, network payment or customer authorization. Phase 2 demo policy status can still be issued before a simulated collection: production issuance must be redesigned around confirmed insurer/payment gates.
- Settlement updates plan revision and inserts unique receipt event atomically. Final receipt additionally credits the agent profile and journal once. Profile and payout optimistic revisions and unique event keys guard against duplicate or conflicting updates; production concurrency/load tests remain necessary.
- Payout requests do not reserve funds. At demo approval, current available balance and active owner are rechecked and changes committed atomically. Replaying terminal payment or payout is a no-op; no negative approved balance.
- Finance journal events: receipt DR DEMO_CLEARING / CR DEMO_PREMIUM_PAYABLE; commission DR DEMO_COMMISSION_EXPENSE / CR DEMO_AGENT_PAYABLE; payout DR DEMO_AGENT_PAYABLE / CR DEMO_CLEARING. Each event has equal debit and credit; this is illustrative, not an actual general ledger. No refunds, reversals, chargebacks, payouts to insurers, tax calculations, financial reports or accounting integrations.
- Migration adds tables without changing Phase 1/2 business data. Roll back by restoring a verified backup, not destructive down migration. No production seed or actual compensation rates are assumed.

## Test and production gate
GitHub Actions installs existing composer.lock, checks PHP/Twig, migrates SQLite and MySQL 8, validates schema and runs the full test suite, including recruitment, manager roster, referral attribution, payment rounding, duplicate requests/settlement, cross-owner scope, admin authorization, final commission, payout balance, CSV and reconciliation. Check the result for the exact commit. Real payment/provider integrations, legal/finance approval, authorization/licensing, customer data consent, encryption, callbacks/signatures and replay verification, effective auditing, rate validation, reconciliation, independent security testing, concurrent transaction stress tests and UAT remain mandatory. Do not use real customer details or money.
