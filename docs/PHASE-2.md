# Phase 2 — v0.2.0-alpha

## Purpose
AMZSURE's independently designed insurance-sales workflow. Use only fictional data. This is a runnable application demonstration, not a licensed insurance marketplace or production insurance service.

## Modules
| Module | Application implementation |
|---|---|
| 02 Marketplace | public list, category filter, 3 fictional providers and 12 plans |
| 03 Premium calculator | fixed demo plan amounts stored as integer satang; strict amount parser |
| 04 Compare | 2–3 active plans in same category |
| 05 Quote | customer-owned quotation and preserved catalog snapshot with 30-day demo expiry, browser print/PDF |
| 06 Order | idempotent simulated submission, review, accept or reject |
| 07 Policy | demo pending/issued/rejected, fictional reference and dates |
| 08 Renewal | queue created on simulated acceptance, due 30 days before sample expiry, manual status |
| 09 Claim | linked to sample issued policy, category/date validation and manual status |
| 10 CRM | customer search, sample contact fields, stages and activity timeline |
| 11 Leads | pipeline, manual assignment on creation by admin, conversion to customer |
| 29 Documents | protected demo PDF/PNG/JPEG upload/download, 5 MB maximum, randomized files and SHA256 integrity |
| 30 Gateway | local DemoProviderAdapter boundary; no external insurer connectivity |

## Data model
Add 10 tables: insurers, insurance_products, plan_versions, quote_details, sales_orders, leads, customer_activities, renewals, claims, order_documents. Existing customers, policies and quotations persist. Migration backfills sales_orders from existing demo policies. Quote details retain the insurer, product, plan, premium, sample coverage and terms at quotation creation. Migration intentionally has no destructive down operation; restore a verified backup to roll back. Test backup and upgrade with representative staging data before deployment.

## Testing
GitHub Actions installs the locked Composer dependencies, migrates fresh SQLite and MySQL 8 test databases, validates the schema, seeds the sample catalog twice, and runs the suite. Check the exact commit's Actions result; no production data is involved.

## Production blockers
No insurer API credentials, underwriting rules, live binding quotes, payment, policy issuance, claim settlement, provider certification, or official consent workflow. Document MIME/size checks and access control are only baseline: malware scanning, encryption at rest, retention/deletion and access review still required. No server-side PDF generation, email delivery, notification worker or actual renewal payment. No public lead capture. Real data must not be entered. Full security testing, privacy/legal review, concurrency/load testing and operational UAT remain required. The 36-module roadmap continues in Phase 3–5. SQLite is development only; MySQL 8 is verified separately in CI and requires staging and approved migration before production.
