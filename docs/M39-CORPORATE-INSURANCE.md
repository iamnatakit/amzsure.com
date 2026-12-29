# M39 Corporate Insurance Management — increment 1
This is a demo-only catalog and discovery extension, not evidence of authorization to sell any actual insurance product.

## Four segments
| Group key | Examples |
|---|---|
| personal_life | Life, personal health issued by life insurer |
| personal_nonlife | Motor, personal property, travel, personal health issued by non-life insurer |
| corporate_life | Keyman, group life, group health issued by life insurer |
| corporate_nonlife | Property, business interruption, cyber, public liability, D&O, marine cargo, engineering, fleet, product liability, group health issued by non-life insurer |

Health classification depends on the issuing insurer. Legacy health/business category codes are unchanged (not silently reassigned) and available under All or direct category filter. Existing quote snapshots and Motor Sandbox behavior are preserved.
New seed creates six fictional plan records (Keyman and corporate property across three fictional providers), in addition to the previous 12. No actual premium, benefit, eligibility, tax claim, or provider is asserted. Other new categories deliberately have no seeded plan. All amounts are synthetic.

## Routes
- /marketplace?group=corporate_life
- /marketplace?group=corporate_nonlife&category=corporate_property
- /corporate-insurance
- /admin/catalog: existing admin-only lifecycle supports new categories
- /portal/crm: existing lead creation accepts explicit categories
Category/group mismatches and unknown filters return 400; compare still requires 2–3 active plans in the same category.
No new DB tables or migration: category is already stored as a 40-character code. Run the existing idempotent demo seed on isolated staging only. Direct quick-quote calculator retains the existing legacy four categories; new products use catalog quotes. No new payment, insurer, or AI API.

## Acceptance
CI on SQLite and MySQL: original tests and CorporateInsuranceCatalogTest; validate four disjoint classifications, unclassified legacy, public corporate page, each filter, empty state, unknown and mismatched filters, same-category corporate comparison and rejection of mixed comparison.
Actual host UAT and operator sign-off still pending. Corporate organization profiles, employees, risk assessment, underwriting, fleet schedules, group enrollments, provider products/permissions and independent compliance review are deferred; never collect real data or turn on live mode in this increment.
