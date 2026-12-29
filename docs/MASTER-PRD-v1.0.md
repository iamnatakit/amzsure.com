# AMZSURE.COM — Master Product Requirements Document v1.0

**Product:** AMZSURE Insurance & AI Sales Platform  
**Owner:** AMZSURE project  
**Baseline:** Symfony 7.4 LTS / PHP 8.3 / Doctrine ORM / SQLite development / MySQL 8 production  
**Status:** Implementation roadmap, Phase 1.1 foundation; not production-authorized.  
**Date:** 2026-12-29

## 1. Purpose and success criteria

Build an independent insurance sales workspace for customers, agents and business administrators. Prioritize Corporate Policy, Keyman, life and health, with non-life offerings only when appropriate authorization and provider agreements are confirmed. The system is not a copy of any competitor's internal architecture. Insurer names, prices, benefits and transactions must be independently sourced and validated.

Success is measured using operational metrics that can be verified: quote-to-order conversion, qualified leads, renewal follow-through, reconciliation accuracy, audit coverage, accessibility and reliability. Numerical business targets must be established by product ownership, not fabricated.

## 2. Users and RBAC

| Persona | Primary actions |
|---|---|
| Visitor (public) | Browse approved products, request advice and consent, no policy access |
| Viewer | Read only permitted records, no write operations |
| Agent | Manage assigned leads/customers, create quotes; permitted sales actions when licensed |
| Manager | Manage authorized team/assignments/reporting in future; current baseline inherits agent but sees own records |
| Administrator | Manage non-admin users, configuration, audit, reconcile operations subject to separation of duties |
| Finance/compliance (planned) | Dedicated least-privilege roles and approval separation before production |

Authorization on every server endpoint; record-level scope; UI controls are not a substitute. Admin account escalation/deactivation is purposely not offered in the standard UI; supervised CLI provisioning is baseline. MFA and production account recovery remain release gates.

## 3. Functional requirements (36 modules)

| ID | Module | Business functions | Acceptance / dependencies | Phase |
|---|---|---|---|---|
| M01 | Public website | Brand, approved content, privacy links, inquiry/registration | Mobile responsive, no misleading pricing | 1–2 |
| M02 | Insurance marketplace | Provider/product catalog, eligibility descriptions, plan versioning | Publish only approved current product data; catalog version and timestamps | 2 |
| M03 | Premium calculator | Validate required inputs, call verified raters, preserve calculation context | No fictional premium displayed as genuine; errors & expiry handled | 2 |
| M04 | Plan comparison | Compare premiums, limits, exclusions, availability | Comparable attributes and source timestamps, clear qualifications | 2 |
| M05 | Quotation | Draft, edit, version, PDF/email, nonbinding quote disclaimer | Unique reference; immutable issued versions; owner scope | 2 |
| M06 | Sales order | Submission, consent, documents, status and insurer response | Idempotent submit, no duplicate order, approval where required | 2 |
| M07 | Policy management | Provider-issued reference, status, effective/expiry dates, endorsements | Distinguish demo, pending and insurer-issued records | 2 |
| M08 | Renewal | Expiry reminders, assignments, renewal opportunities | Duplicate prevention; permission to contact; opt-out | 2 |
| M09 | Claims | Record incident/reference, secure documents, status tracking | No automatic claim approval; access-controlled sensitive records | 2 |
| M10 | Customer CRM | Contact, timeline, notes, segmentation, deduplication, ownership | Consent and lawful purpose; data minimization; scope enforcement | 2 |
| M11 | Lead management | Capture, qualification, assignment, stages, attribution, SLA | Deduplication and contact permissions; assignment audit | 2 |
| M12 | Payments | Authorized payment-provider integration, reconciliation, refund requests | Never handle raw card data; signed webhooks; idempotency | 3 |
| M13 | Installment | Approved schedules and payment status, arrears tracking | Actual provider eligibility; clear terms and reconciliation | 3 |
| M14 | Agent portal | Work queue, dashboard, customer/quote/order navigation | Role-specific visibility and responsive UI | 1–3 |
| M15 | Agent recruitment | Application, document review, approval steps | No auto-licensing; appropriate verifier approval | 3 |
| M16 | Team management | Hierarchy, role/ownership and assignments | No cycles; enforce scope at query layer | 3 |
| M17 | Commission | Plan rules/version, earned/paid/reversal ledger | Compensation agreement and approval verified; deterministic amounts | 3 |
| M18 | Referral | Attribution, eligible referral agreements, approval and tracking | Legal/compliance review of incentives; never infer guaranteed earnings | 3 |
| M19 | Wallet | Read balances, withdrawal request and approval | Append-only ledger, dual approval and reconciliation | 3 |
| M20 | Promotions | Schedule, eligibility, content, provider-approved campaigns | Expiry and eligibility enforced; versioned offers | 3 |
| M21 | LMS | Courses, lessons, quizzes, progress, learning record | Approved training content; no false certification | 4 |
| M22 | Seminars | Event, capacity, registration, attendance | Consent and attendance verification | 4 |
| M23 | Marketing automation | Workflow, trigger, queue, campaign attribution | Idempotency, unsubscribe, DNC and manual override | 4 |
| M24 | Email marketing | Templates, approval, follow-up, opt-out | Domain authentication, provider policy, deliverability and DNC | 4 |
| M25 | AI assistant | Approved information, retrieval, citations, escalation | No unauthorized recommendation or binding; grounding and evaluation | 4 |
| M26 | AI lead qualification | Intent/interest extraction, suggested priority | Human review; no sensitive discriminatory eligibility decisions | 4 |
| M27 | Multi-agent routing | Intent, complexity, model tiers, budget and quality checks | Token/cost log; fallback and escalation; version tracking | 4 |
| M28 | Omnichannel | LINE, email, web and authorized messaging channels | Authorized API/webhooks and consent; message history scope | 4 |
| M29 | Documents | Metadata, secure upload, permission and retention | Malware screening, MIME/size limits, encryption, no public link | 2 |
| M30 | Insurer gateway | Provider adapter, secrets, retry, signature verification | Contracted access; sandbox to production certification | 2–5 |
| M31 | Business analytics | Quotes, lead conversion, policies, commission, renewals | Defined metrics and reconciled source records, role scope | 3 |
| M32 | Accounting | Ledgers, reconciliation, payout/export, approvals | Correct currency minor units; accounting review; no silent deletions | 3 |
| M33 | User & RBAC | Authentication, provisioning, role/disable, sessions and MFA | Least privilege, inactive login blocked; protected admin lifecycle | 1 |
| M34 | Privacy & compliance | Consent history, purpose, DNC, requests and retention | Legal and operational review; no inferred consent | 4–5 |
| M35 | Administration | Configuration, accounts, feature flags, system status, provider setup | Change control; restricted access; audited high-risk changes | 1–5 |
| M36 | Audit & security | Audit event, headers, access controls, security review, monitoring | No credentials in logs; restricted access; production immutable external log | 1–5 |

## 4. Workflow

Customer inquiry → consent/lead → authorized agent review → verified provider quote → customer selection → order/application → payment if applicable → provider-confirmed issuance → policy service/claims → renewal. Commission only after verified eligibility and reconciled source event. Demo quotes and policies remain isolated and explicitly marked.

## 5. Architecture and data

Monolith first: Symfony controllers + Twig → domain services → Doctrine ORM and migrations. Gradually separate domains into modules; REST integration adapters and Symfony Messenger for asynchronous tasks when needed. Source control on GitHub; development on develop; main only receives reviewed releases. Public repository must not contain secrets, local DB, insurer contracts or real customer data. Monetary values expressed in integer satang or explicitly typed minor units.

- Development SQLite. Automated migration/schema/workflow tests on SQLite and MySQL 8.
- Production MySQL 8 after staging migration, reviewed field mapping, row count/financial reconciliation, backup/restore and UAT; no live cutover solely by changing DATABASE_URL.
- Store UTC times consistently in production, render user timezone; current foundation relies on server timezone and needs configuration before production.
- API credentials in environment/secret store, separate per environment; rotate and monitor.
- Define retention, classifications, data subject workflows and permitted insurer sharing before collecting personal information.

## 6. Nonfunctional requirements and release criteria

Security: CSRF, password hashing, least privilege, session invalidation, secure cookies and headers, production MFA, dependency audits, security logging to restricted external storage, vulnerability testing and incident response. Accessibility: keyboard navigation, readable contrast and responsive layout. Reliability: idempotency for side effects, retries with backoff, transaction boundaries, monitoring, backup/restore. Performance/load targets must be agreed after traffic forecast. Compliance: verified permissions, appropriate license and reviewed content, privacy/consent and payment/provider arrangements. No promise of regulatory approval.

## 7. Delivery plan and definition of done

1. Phase 1.1: docs, user lifecycle, admin portal, audit and application security foundation; CI both databases. Pending production MFA, recovery and external audit sink.
2. Phase 2: approved catalog, comparison, CRM, quotation and policy workflows.
3. Phase 3: team/business/finance features after validated compensation and payment requirements.
4. Phase 4: AI, marketing and learning with evaluation and consent.
5. Phase 5: staging, UAT, penetration test, data migration, deployment and operational handoff.

Each story requires implementation, tested positive/negative access cases, data migration compatibility and docs. Integration with a real insurer requires its explicit permission and test/prod credentials, contract controls and verified API. No real coverage, payment or benefit election is enabled by demo completion.

## 8. Explicit decisions / open questions

- Initial scope covers all 36 proposed modules; final business rules and product offerings remain to be approved.
- In the current foundation Admin creates/manages Agent/Manager/Viewer only. Admin escalation and password recovery are supervised/out of scope until reviewed.
- Manager team scope is future work; currently managers access their own records only.
- Commission, referral, cancellation/refund, eligibility and payout rules must be supplied and verified by owner before implementation.
- Prototype UI is independent and custom CSS; Bootstrap/Symfony UX integration may be selected later.

## 9. Approved scope extension — M39 Corporate Insurance Management
M39 extends the original 36-module baseline, not a declaration that other proposed modules are implemented. Personal/corporate and life/non-life catalog filters are explicit; Keyman, group life/health and corporate risk families are distinct. Increment 1 covers demo discovery, admin categorization and existing demo quote/CRM workflows. Corporate account/risk data and real insurer transactions require separate requirements, authorization and privacy/security review. See [M39 design and acceptance](M39-CORPORATE-INSURANCE.md).
