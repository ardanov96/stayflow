# LEGACY DATA IMPORT — generic CSV onboarding (P2-16)

Documentation for task `P2-16` (Legacy data import). Per **OQ-04**, the pilot hotel currently uses manual processes, so generic CSV templates cover onboarding without custom legacy parsers.

## 1. Supported CSV templates

Downloadable via `GET /api/platform/imports/templates/{entityType}` (`permission:settings.manage`):

| Entity (`entityType`) | Required columns | Optional columns | Idempotency key |
|---|---|---|---|
| `room_types` | `code`, `name`, `base_occupancy`, `max_adults`, `total_units` | `max_children` (`0`), `status` (`active\|inactive`) | `(property_id, code)` |
| `rate_plans` | `code`, `name` | `meal_plan` (`room_only`), `is_active` (`true`), `sort_order` (`0`) | `(property_id, code)` |
| `guests` | `first_name`, `last_name` | `email`, `phone`, `country`, `language` (`en\|id\|zh`) | `email_normalized` or `phone_e164` within `organization_id` |
| `reservations` | `external_ref`, `room_type_code`, `rate_plan_code`, `arrival`, `departure`, `adults`, `guest_first_name`, `guest_last_name` | `children` (`0`), `guest_email`, `guest_phone` | `imp-{property_id}-{sha256(property_id:external_ref)[0..40]}` |

## 2. Dry-run, error reporting, and idempotent re-import

- **Streaming reader (`CsvStreamReader`)**: reads via PHP file stream (`fgetcsv`) in O(1) memory, strips UTF-8 BOM, normalizes headers, skips blank lines, and processes validated rows in 500-row chunks.
- **Dry-run (`dry_run=true` / `--dry-run`)**: runs full header/row validation and existing-key lookups (plus `InventoryService::quote()` for reservations) without writing any database rows, returning `ImportReportDTO` (`total_rows`, `created_count`, `updated_count`, `skipped_count`, `error_count`, `duration_ms`, and per-row `errors`).
- **Idempotent re-import**: re-running the same CSV updates matching room types/rate plans/guests without duplicates and skips already-imported reservations without double-booking or double-holding inventory.

## 3. Atomic reservation invariant

Every reservation row executes strictly inside a per-row `DB::transaction` via `ReservationService::create()` (`InventoryService::hold()` + `commitHold()`). If a row fails validation, references an unknown code, or encounters unavailable/restricted inventory, the entire row transaction rolls back — leaving zero partial reservations, zero orphan guest profiles, and zero leaked inventory holds.

## 4. Interfaces and performance budget

- **HTTP API**: `POST /api/platform/imports/{entityType}` (`permission:settings.manage`, `throttle:30,1`, accepts `file` up to 20 MB or `csv` payload, plus `property_id` and `dry_run`).
- **CLI runner**: `php artisan stayflow:import {entity} {property_id} {file} --org=<id> [--dry-run]`.
- **10,000-row benchmark**: covered by `tests/Feature/Platform/Import/LegacyDataImportTest.php` (chunked 500-row bulk insert imports 10,000 guests in ~1–3s in test SQLite; staging target `< 15s` on MySQL 8).
- **Audit**: live imports record `platform.import.completed` in `audit_logs` with counts and duration (never guest PII).
