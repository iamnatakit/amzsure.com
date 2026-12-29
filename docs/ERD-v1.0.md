# AMZSURE ERD v1.0 — implemented vs planned

## Current Phase 1.1 schema (implemented)

```mermaid
erDiagram
   APP_USER ||--o{ CUSTOMERS : owns
   APP_USER ||--o{ QUOTATIONS : owns
   APP_USER ||--o{ POLICIES : owns
   APP_USER o|--o{ AUDIT_EVENTS : acts
   CUSTOMERS ||--o{ QUOTATIONS : receives
   QUOTATIONS ||--o| POLICIES : demo_submission
   APP_USER {
      int id PK
      string email UK
      json roles
      string password
      string name
      bool is_active
      datetime created_at
      datetime updated_at
   }
   CUSTOMERS {
      int id PK
      int owner_id FK
      string name
      string interest
      string stage
      datetime created_at
   }
   QUOTATIONS {
      int id PK
      int owner_id FK
      int customer_id FK
      string product
      string plan
      int premium_satang
      string status
      datetime created_at
   }
   POLICIES {
      int id PK
      int quotation_id FK_UK
      int owner_id FK
      string status
      datetime created_at
   }
   AUDIT_EVENTS {
      int id PK
      int actor_id FK
      string action
      string subject_type
      int subject_id
      json metadata
      datetime occurred_at
   }
```

Database column app_user.password contains a password hash only. created_at and updated_at are nullable for preexisting records. Audit actor nullable for system/anonymous events; actor FK set null on deletion. subject_id is a polymorphic reference, not a foreign key. Audit rows are append-only in API/UI, not tamper-proof against a database administrator. Policy quotation_id is unique; actual policy issuance is not implemented. Schema portability is checked in CI.

## Logical expansion (planned, not created by migrations)

```mermaid
erDiagram
  INSURER ||--o{ PRODUCT : provides
  PRODUCT ||--o{ PLAN_VERSION : versions
  PLAN_VERSION ||--o{ QUOTE_LINE : quoted_as
  QUOTATION ||--o{ QUOTE_LINE : contains
  CUSTOMER ||--o{ LEAD : linked
  CUSTOMER ||--o{ CONSENT : grants
  LEAD ||--o{ ACTIVITY : tracks
  APP_USER ||--o{ LEAD : assigned
  QUOTATION ||--o| SALES_ORDER : selected
  SALES_ORDER ||--o{ DOCUMENT : supported_by
  SALES_ORDER ||--o{ PAYMENT_TXN : receives
  SALES_ORDER ||--o| POLICY_RECORD : provider_issue
  POLICY_RECORD ||--o{ RENEWAL : renews
  POLICY_RECORD ||--o{ CLAIM : claim
  APP_USER ||--o{ TEAM_MEMBERSHIP : belongs
  TEAM ||--o{ TEAM_MEMBERSHIP : contains
  APP_USER ||--o{ COMMISSION_ENTRY : earns
  SALES_ORDER ||--o{ COMMISSION_ENTRY : triggers
  APP_USER ||--o{ WALLET_ENTRY : ledger
  APP_USER ||--o{ COURSE_PROGRESS : learns
  COURSE ||--o{ COURSE_PROGRESS : progress
  EVENT ||--o{ REGISTRATION : attendees
  CUSTOMER ||--o{ REGISTRATION : attends
  CAMPAIGN ||--o{ MESSAGE_EVENT : sends
  CUSTOMER ||--o{ MESSAGE_EVENT : receives
  AI_REQUEST ||--o{ AI_CALL : routes
```

## Planned entity notes

| Domain | Tables | Key invariants |
|---|---|---|
| Catalog | insurers, products, plan_versions, rating_rules | Provider/source/effective date, immutable published versions |
| CRM | leads, activities, consent_events, appointments | Scoped ownership, opt-out and minimal PII |
| Sale | quote_lines, sales_orders, policy_records, documents | Provider status event; unique idempotency key; versioned metadata |
| Policy service | policy_events, renewals, claims | External reference and status history |
| Finance | payment_txns, installments, commission_entries, wallet_entries, payout_requests | Minor currency units, reconciliation, immutable compensating ledger entries |
| Team | teams, team_memberships, referrals, onboarding | Scoped hierarchy, no cycles, approval history |
| Automation | campaigns, message_events, workflows, jobs | Consent/DNC/retention, retry and idempotency |
| Learning | courses, lessons, course_progress, events, registrations | Approved content, enrollment and attendance |
| AI | ai_requests, ai_calls, routing_configs, quality_reviews | Model/version, tokens, cost, quality and restricted prompt storage |
| Governance | audit_events, settings, consent_events, access_reviews | Restricted access and external immutable audit retention required in production |

Treat these entities as design proposals; do not create all 36-module tables until requirements and migration contracts are validated. Use portable Doctrine mapping and tests across SQLite/MySQL. Validate collation, decimal precision, indexes, timestamps, constraints and data migration explicitly on production-compatible MySQL staging.
