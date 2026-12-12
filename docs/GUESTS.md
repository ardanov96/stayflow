# GUESTS — guest profiles, encrypted identity documents, and merge

Documentation for task `P2-07` (guest profiles for the PMS).

## 1. Entities

| Table | Model | Purpose |
|---|---|---|
| `guests` | `Guest` | Tenant-scoped guest profile: name, normalized email (`email_normalized`), E.164 phone (`phone_e164`), country, language, encrypted `notes`, `merged_into_id` / `merged_at`, soft deletes. |
| `guest_identity_documents` | `GuestIdentityDocument` | Tenant-scoped identity documents (`passport`, `national_id`, `driving_license`, `residence_permit`) with `number` encrypted at rest, issuing country, and expiry date. |

Both models use `BelongsToTenant` (`TenantTableArchTest` enforces this).

## 2. Encryption at rest and search rules

Per `docs/ENGINEERING_STANDARDS.md` §4 rule 3:

- `guests.notes` and `guest_identity_documents.number` use Laravel's `encrypted` cast. All writes go through Eloquent model instances so plaintext never touches the database.
- Encrypted fields are **excluded from search** and **never logged**.
- `GuestService::search()` matches only active (non-merged) guests within the active organization by `first_name`, `last_name`, full name, `email_normalized`, and `phone_e164`.

## 3. Audited identity document reads

`GuestDTO` intentionally omits raw identity document numbers. Reading a guest's identity documents requires an explicit call to `GuestService::viewIdentityDocuments()` (`GET /api/guests/{id}/identity-documents`), which always writes a `guest.identity_documents.viewed` entry to `audit_logs` carrying the actor, guest ID, document IDs, and count — never the document numbers themselves.

## 4. Linking to reservations and module boundaries

`docs/ARCHITECTURE.md` §3 allows `Guests` to depend only on `Platform` and allows `Reservations` to depend on `Guests`. To link guests to reservations and reassign links during a merge without inverting that dependency:

- `Guests` declares `App\Modules\Guests\Contracts\GuestReservationLink`.
- `Reservations` implements `EloquentGuestReservationLink` and binds it in `ReservationsServiceProvider`.

## 5. Basic merge

`MergeGuestsAction` (`POST /api/guests/{id}/merge`) merges a duplicate (`source`) into a survivor (`target`) inside one transaction:

1. Backfills missing `email`, `phone`, `country`, and `notes` on the survivor without overwriting existing values.
2. Moves all encrypted identity documents to the survivor.
3. Reassigns primary and companion reservation links via `GuestReservationLink::reassignGuest()`, deduplicating when both profiles already appeared on the same reservation.
4. Marks the source profile `merged_into_id = target`, excluding it from future search results.
5. Writes a `guest.merged` audit log entry and dispatches `GuestMerged` (`ShouldDispatchAfterCommit`).

Reversible merge / undo window and automated deduplication land in `P5-01`.

## 6. Related documents

- `docs/DOMAIN_MODEL.md` §2 — Guests entity summary.
- `docs/ARCHITECTURE.md` §3 — module dependency boundaries, §10 — CRM design.
- `docs/ERD.md` — live generated schema diagram.
