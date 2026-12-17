# PMS Alpha Readiness — Gate M2 (P2-17)

This document captures the realistic pilot seed dataset, 7-day internal/pilot dogfooding checklist, bug triage rubric, and known-issues list required for **Gate M2** (`docs/ROADMAP.md` §2).

## 1. Gate M2 Exit Criteria

Per `docs/ROADMAP.md` §2, Gate M2 passes when:
1. PMS alpha is used daily by the internal team or a pilot hotel for **>= 1 week** on realistic data.
2. **All folio balances reconcile** (`folios.balance_minor === SUM(folio_entries.amount_minor)` with zero drift).
3. **Zero open P0/P1 bugs** remain in triage.

## 2. Realistic Alpha Seed Dataset (`StayflowAlphaSeeder`)

Run on any local or staging environment (the seeder refuses to run when `APP_ENV=production`):

```bash
php artisan migrate:fresh --seed
# or idempotently on an existing non-production database:
php artisan db:seed --class=StayflowAlphaSeeder
```

### Seeded Topology (100% synthetic data; safe to re-run)

- **Organization**: `Stayflow Pilot Hospitality` (`slug: stayflow-pilot`, active `pms` subscription).
- **Properties (`Asia/Makassar`, `IDR`)**:
  - **Canggu Palms Boutique Hotel** (`canggu-palms`): 12 physical rooms across 3 room types (`DLX` 101–106, `TWN` 107–110, `STE` 201–202), 10% Service Charge + 11% Government Tax (exclusive), `BAR` + `EB10` (-10%) rate plans, 60+ days of materialized `inventory_days` & nightly prices.
  - **Ubud Ricefield Villas** (`ubud-villas`): 6 pool/estate villas across 2 room types (`V1B` V01–V04, `V2B` V05–V06), 60+ days of materialized inventory & prices.
- **Seeded Operational State (all created through real domain services)**:
  - Completed & closed Night Audit for `yesterday` (`business_date_closures` locked; `current_business_date = today`).
  - 8 fictional guests (`en`/`id`/`zh` locales).
  - Multi-status reservations: 1 checked-out & settled with gapless PDF Invoice #1 (leaving room `101` vacant & dirty), 2 in-house (`102` with partial cash payment & open folio balance; `201` settled with Invoice #2), 1 confirmed today with advance deposit (`103`), 1 unassigned arrival tomorrow (visible in Tape Chart unassigned tray), 2 future confirmed stays (`107`, `V01`), and 1 cancelled stay (visible in Cancellations report).
  - Housekeeping: room `106` blocked Out-Of-Order for 3 days (inventory blocked through `InventoryService`), plus 2 pending tasks (`checkout_clean` on `101`, `stayover_clean` on `102`).
- **Demo Staff Accounts** (non-production password: `AlphaDemo!2026`):
  - `owner@stayflow.example` (`owner`)
  - `manager@stayflow.example` (`manager`)
  - `frontdesk@stayflow.example` (`front_desk`)
  - `housekeeping@stayflow.example` (`housekeeping`)
  - `revenue@stayflow.example` (`revenue`)
  - `marketing@stayflow.example` (`marketing`)

Automated invariant & reconciliation proof on this dataset: `tests/Feature/Platform/PmsAlphaReadinessTest.php`.

## 3. Seven-Day PMS Alpha Dogfooding Checklist

Complete every item daily during the 7-day Gate M2 soak on staging:

### Day 1 — Onboarding, Tenancy & Access Control
- [ ] Sign in as `owner@stayflow.example`; enroll 2FA and verify recovery codes work.
- [ ] Invite a new Front Desk staff member (`/api/platform/staff/invitations`), accept the invitation, and confirm `audit_logs` records `staff.invitation.created`, `staff.invitation.accepted`, and `member.role.assigned`.
- [ ] Verify RBAC denials (`403` + audit entry): `housekeeping` cannot access `/tape-chart` or `/api/reporting/*`; `frontdesk` cannot approve refunds or view `/api/platform/activity-feed`.
- [ ] Confirm cross-property switching (`Canggu Palms` vs `Ubud Villas`) shows strictly isolated rooms, folios, and reports.

### Day 2 — Tape Chart & Reservation Lifecycle
- [ ] Open `/tape-chart` on desktop and tablet (`768px` width); switch between 7/14/30/60-day windows.
- [ ] Quick-create a booking from an empty grid cell; verify inventory availability decreases immediately.
- [ ] Drag an unassigned booking from the tray onto a matching room row; verify double-assigning an occupied room returns `422` (invariant 7).
- [ ] Move a booking to another room of the same type via drag-and-drop and via keyboard (`Enter` -> Move dialog).
- [ ] Extend a stay by `+1 night`; confirm nightly price recalculates and room-night lock updates cleanly.

### Day 3 — Check-In, Folio Ledger & Offline Payments
- [ ] Check in an arriving reservation with an assigned room; confirm room occupancy becomes `occupied` while cleanliness stays untouched and nightly room charges post to the folio.
- [ ] Record a cash payment, bank transfer deposit, and an offline EDC card payment (confirming raw card fields are rejected with `422` per PCI SAQ-A).
- [ ] Attempt checkout with an unsettled balance as `frontdesk` -> verify `422` refusal; perform manager override checkout -> verify `reservation.checked_out_with_balance` audit entry.
- [ ] Request a refund as `frontdesk`, approve as `manager`, and verify folio balance reconciles (`SUM(folio_entries) === folios.balance_minor`).

### Day 4 — Invoices, Cancellations & No-Show
- [ ] Issue PDF invoices in `en`, `id`, and `zh`; download PDFs via signed URL and verify gapless numbering (no skipped sequence numbers).
- [ ] Cancel a confirmed reservation inside and outside the free-cancellation window; verify inventory returns and cancellation fee posts accurately.
- [ ] Mark a confirmed arrival as `no_show`; verify inventory release and fee posting are idempotent on replay.

### Day 5 — Housekeeping & Out-Of-Order Maintenance
- [ ] Open `/housekeeping` on mobile/tablet viewport; filter by `dirty`, `clean`, `inspected`, `out_of_order`.
- [ ] Complete `checkout_clean` task on room `101`; confirm room status transitions automatically to `clean`, then mark `inspected`.
- [ ] Mark a room Out-Of-Order for 2 nights -> confirm `available_units` drops by 1 and `InventoryChanged` dispatches; release OOO -> confirm availability restores and room returns to `dirty`.

### Day 6 — Night Audit & Reports
- [ ] Run Night Audit (`POST /api/folio/properties/{id}/night-audit`) for today; re-run it immediately and confirm `already_closed = true` with zero duplicate room charges.
- [ ] Attempt to post a charge/payment on the closed business date -> verify `422` refusal (invariant 4).
- [ ] Pull `/api/reporting/properties/{id}/{kpi,revenue,arrivals,departures,in-house,cancellations}` in both JSON and CSV; confirm Occupancy, ADR, RevPAR, and revenue-by-source/rate-plan match hand calculations.

### Day 7 — Legacy CSV Import & Full Reconciliation
- [ ] Run a dry-run CSV import via `POST /api/platform/imports/guests` and `php artisan stayflow:import`; inspect row-level validation errors, then execute live import and idempotent re-import.
- [ ] Run full reconciliation check across every property: `SELECT count(*) FROM folios f WHERE f.balance_minor != (SELECT COALESCE(SUM(amount_minor), 0) FROM folio_entries WHERE folio_id = f.id)` must equal `0`.
- [ ] Verify zero open P0/P1 bugs and sign off **Gate M2**.

## 4. Bug Triage Process & Severity Rubric

| Severity | Definition | Gate M2 Policy | SLA |
|---|---|---|---|
| **P0 — Critical** | Oversell / negative inventory, folio balance drift, cross-tenant data leak, raw card data exposure, or production crash. | **Immediate freeze**; blocks Gate M2. | Fix same day |
| **P1 — High** | Broken core PMS workflow (create/modify/cancel, check-in/out, payment, invoice, night audit, tape chart, housekeeping OOO, reports) with no safe workaround. | **Blocks Gate M2** until resolved and regression-tested. | Fix within 48h |
| **P2 — Medium** | Non-blocking UI/UX friction, edge-case validation message polish, or missing convenience filter where a safe workflow exists. | Tracked in backlog; does not block M2 if documented below. | Fix in next sprint |
| **P3 — Low** | Cosmetic copy, minor spacing tweaks, or nice-to-have enhancements. | Backlog / post-MVP. | Best effort |

Every P0/P1 fix MUST land with a regression test reproducing the bug before the fix (`AGENTS.md` §3 rule 8).

## 5. Known Issues & Planned Follow-Ups (as of Gate M2)

No P0 or P1 defects are open. Known P2/deferred items tracked outside Gate M2:

1. **Online Payment Gateways (`P3-04`)**: Staff-recorded payments (`cash`, `bank_transfer`, `offline_card`) are live in P2; hosted Xendit/Midtrans online checkout & webhooks land in Phase 3 (`P3-04`).
2. **Public Booking Engine & Widget (`P3-01`..`P3-14`)**: Direct online search/hold/checkout widget and hosted booking page are Phase 3 deliverables.
3. **Two-Way OTA Sync (`P4-01`..`P4-10`)**: `InventoryChanged` domain events are emitted after commit on holds, commits, releases, cancellations, and OOO blocks; outbound ARI push & inbound OTA reservation ingestion land in Phase 4.
4. **Filament Visual UI for Reports, Folio, and Staff Management**: Full REST APIs (including JSON/CSV exports and signed PDF invoice URLs) are shipped and tested in P2, alongside Inertia views for Dashboard, Housekeeping Board (`/housekeeping`), and Tape Chart (`/tape-chart`). Dedicated Filament resource screens for staff/activity viewer and report dashboards will iterate alongside pilot dogfooding feedback.
5. **Per-Person / Extra-Bed Child Bands & Deposit Policy Rules (`OQ-11`, `OQ-12`)**: Remain open pending pilot-hotel confirmation (`docs/DECISIONS.md` §3); current flat + extra adult/child pricing and flexible/percentage cancellation policies cover standard pilot stays.
6. **Multi-Property Switcher Widget in Shell Top Bar**: Properties can currently be selected via `?property_id=` query parameter or `X-Property-Id` context header; a persistent top-bar property dropdown will be added during dogfooding polish.
