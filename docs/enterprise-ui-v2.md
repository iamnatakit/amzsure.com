# AMZSURE Enterprise UI/UX v2.0

Baseline develop: 76aa7fd5d3b3d770cccd73a7da834299c1cedaf9. This is a presentation-layer improvement to the existing Symfony / Twig / PHP 8.3 application, not a rebuild or new production release.

## Scope
- Ten public Homepage sections, including the corporate focus, Keyman, workflow, workspace, academy, security and FAQ.
- Corporate landing page with an original AI-generated illustrative photograph (not a customer endorsement or real insurer).
- Shared authenticated sidebar; public desktop nav and responsive toggle; mobile Escape support and no-JS fallback.
- Shared design tokens, readable typography, responsive grids, focus/skip navigation, severity labels that do not rely on color alone.
- Agent charts reuse the already authorized latest 100 rows for each entity, not lifetime totals, premiums received, or real sales.
- Security charts use the existing audit snapshot; unavailable state omits the charts. The 15-minute counts are a subset of the 24-hour counts, not independent time buckets.
- Self-hosted compressed photo and JS; no external CDNs, frontend build tool or CSP relaxation.

## Verification
Automated tests cover ten home sections, 13 corporate categories, local assets, role-gated navigation, scoped agent KPI, security chart presence and no-store. Existing CI and packaged UAT continue to exercise forms, CSRF, access controls and sandbox workflows. Human review on staging remains required, including desktop/mobile layout, keyboard navigation, contrast, scanner readiness, and all actual hosting-dependent behavior.

No new DB migration, no external insurer/financial integrations, no live customer data, no production deployment. Real-world product approvals and provider credentials remain outside scope. Release RC number is unchanged; the UI version is a design-system scope, not a production release.
