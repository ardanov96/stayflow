# Reporting Module (P2-14)

The `Reporting` module provides read-only operational and financial reports scoped strictly to a single organization and property. Per `docs/ARCHITECTURE.md` §3, `Reporting` is the only module allowed dedicated read-only SQL queries across other modules' tables via `app/Modules/Reporting/Infrastructure/Queries/*`, and it **never writes** to any table or imports sibling Eloquent models.

## 1. Formulas & Rounding (`docs/DOMAIN_MODEL.md` §4)

All report queries filter on **business dates** (`business_date`, `date`, `arrival`, `departure`), never wall-clock timestamps. All monetary calculations use integer minor units (`App\Support\Money\Money`) and `RoundingMode::HALF_EVEN` (banker's rounding); floating-point arithmetic is never used.

| Metric | Definition | Representation & Rounding |
|---|---|---|
| **Room revenue** | Net `folio_entries` where `(type = 'charge' AND source IN ('room', 'night_audit_room'))` plus `(type = 'reversal' AND original.type = 'charge' AND original.source IN ('room', 'night_audit_room'))`. Excludes `tax`, service charges, add-ons, payments, deposits, and refunds. | Integer minor units (`room_revenue_minor`) in the property's ISO 4217 currency |
| **Available room-nights** | `SUM(total_units - blocked_units)` per business date in `inventory_days` (where `blocked_units` includes housekeeping out-of-order ranges). Falls back to `SUM(room_types.total_units)` for active room types on dates not yet materialized in `inventory_days`. | Non-negative integer (`available_room_nights`) |
| **Out-of-order nights** | `SUM(blocked_units)` across the date range. | Non-negative integer (`out_of_order_nights`) |
| **Sold room-nights** | `SUM(sold_units)` across the date range. | Non-negative integer (`sold_room_nights`) |
| **Occupancy %** | `sold_room_nights / available_room_nights` (`0` when `available_room_nights === 0`). | Integer basis points `occupancy_bps` (`10000` = `100.00%`, `HALF_EVEN`) + integer-formatted `occupancy_percent` (`"75.00"`) |
| **ADR** | `room_revenue_minor / sold_room_nights` (`0` when `sold_room_nights === 0`). | Integer minor units (`adr_minor`, `HALF_EVEN`) |
| **RevPAR** | `room_revenue_minor / available_room_nights` (`0` when `available_room_nights === 0`). | Integer minor units (`revpar_minor`, `HALF_EVEN`) |

Period totals in KPI reports are computed from the summed period numerator and denominator (weighted averages), never as averages of daily averages.

### Revenue Breakdown Reconciliation

`RevenueBreakdownQuery` groups revenue-bearing folio entries (`charge`, `tax`, `adjustment`, and reversals of those types — excluding reversals of payments, deposits, or refunds) across both **reservation source** (`pms`, `direct`, `ota:<channel>`) and **rate plan** (`rate_plans.code`). For multi-room reservations spanning multiple rate plans, totals are allocated across rate plans proportionally to `reservation_rooms.total_minor` via exact integer allocation (`KpiCalculator::allocateWeighted`) so `SUM(by_source) === totals === SUM(by_rate_plan)` holds to the exact minor unit.

## 2. HTTP Endpoints & CSV Export

All endpoints live under `/api/reporting` behind `['web', 'auth', 'throttle:30,1', 'permission:reports.read']` and require the `reporting` module on the tenant's plan (included in the base `pms` plan). Roles with `reports.read`: `Owner`, `Manager`, `Revenue`, `Marketing`. `FrontDesk` and `Housekeeping` receive `403 Forbidden`.

| Endpoint | Query Parameters | Notes |
|---|---|---|
| `GET /api/reporting/properties/{propertyId}/kpi` | `start_date`, `end_date`, `format=json\|csv` | Daily breakdown + weighted period totals (`<= 366` days) |
| `GET /api/reporting/properties/{propertyId}/revenue` | `start_date`, `end_date`, `format=json\|csv`, `group_by=all\|source\|rate_plan` | Revenue by source and by rate plan |
| `GET /api/reporting/properties/{propertyId}/arrivals` | `start_date`, `end_date`, `format=json\|csv` | Non-cancelled arrivals (`pending_payment`, `confirmed`, `checked_in`, `checked_out`) |
| `GET /api/reporting/properties/{propertyId}/departures` | `start_date`, `end_date`, `format=json\|csv` | Departures (`confirmed`, `checked_in`, `checked_out`) |
| `GET /api/reporting/properties/{propertyId}/in-house` | `business_date`, `format=json\|csv` | `checked_in` stays where `arrival <= business_date < departure` |
| `GET /api/reporting/properties/{propertyId}/cancellations` | `start_date`, `end_date`, `format=json\|csv` | `cancelled` & `no_show` stays with fee and reason from `reservation_events` |

Passing `?format=csv` or `Accept: text/csv` returns `Content-Type: text/csv; charset=UTF-8` with `Content-Disposition: attachment`. `CsvReportExporter` neutralizes spreadsheet formula injection by prefixing non-numeric text cells beginning with `=`, `+`, `-`, `@`, `\t`, or `\r` with a single quote (`'`), while preserving pure numeric cells (e.g. `-500000`, `75.00`).

## 3. Index Backing & `EXPLAIN` Review

Migration `database/migrations/2026_11_05_000001_add_reporting_indexes.php` adds additive, tenant-scoped composite indexes alongside existing indexes so every reporting query runs without full table scans:

| Query | Backing Index(es) | Reviewed `EXPLAIN QUERY PLAN` (SQLite) & MySQL 8 Plan |
|---|---|---|
| `PropertyKpiQuery::inventoryByDateQuery` | `inventory_days_org_prop_date_idx (organization_id, property_id, date)` | `SEARCH inventory_days USING INDEX inventory_days_org_prop_date_idx (organization_id=? AND property_id=? AND date>? AND date<?)` |
| `PropertyKpiQuery::activeRoomTypeUnitsQuery` | `room_types_organization_id_property_id_index (organization_id, property_id)` | `SEARCH room_types USING INDEX room_types_organization_id_property_id_index (organization_id=? AND property_id=?)` |
| `PropertyKpiQuery::roomRevenueByDateQuery` | `folio_entries_org_bdate_type_idx (organization_id, business_date, type, folio_id)` + PK joins on `folios` & `folio_entries` | `SEARCH fe USING INDEX folio_entries_org_bdate_type_idx`; `SEARCH f USING INTEGER PRIMARY KEY`; `SEARCH orig USING INTEGER PRIMARY KEY` |
| `RevenueBreakdownQuery::revenueEntriesQuery` | `folio_entries_org_bdate_type_idx (organization_id, business_date, type, folio_id)` + PK joins on `folios`, `reservations`, `folio_entries` | `SEARCH fe USING INDEX folio_entries_org_bdate_type_idx`; `SEARCH f/r/orig USING INTEGER PRIMARY KEY` |
| `OperationalListsQuery::arrivalsQuery` | `reservations_org_prop_arrival_idx (organization_id, property_id, arrival, status)` (SQLite empty-table tie may pick `reservations_org_arrival_index`) | `SEARCH reservations USING INDEX ...` (zero `SCAN`) |
| `OperationalListsQuery::departuresQuery` | `reservations_org_prop_departure_idx (organization_id, property_id, departure, status)` | `SEARCH reservations USING INDEX reservations_org_prop_departure_idx (organization_id=? AND property_id=? AND departure>? AND departure<?)` |
| `OperationalListsQuery::inHouseQuery` | `reservations_org_prop_status_dates_idx (organization_id, property_id, status, arrival, departure)` | `SEARCH reservations USING INDEX reservations_org_prop_status_dates_idx (organization_id=? AND property_id=? AND status=? AND arrival<?)` |
| `OperationalListsQuery::cancellationsQuery` | `reservations_org_prop_status_dates_idx` / `reservations_org_prop_arrival_idx` + `reservation_events_org_res_type_idx` | `SEARCH reservations USING INDEX ...` (zero `SCAN`) |

`tests/Feature/Reporting/ReportingQueriesTest.php` runs `EXPLAIN QUERY PLAN` against all 8 live query builders on every CI run to prevent accidental regressions to full table scans.
