# FOLIO — the ledger of what the guest owes

Documentation for task `P2-09` (folio ledger). It is a gate of **M2**.

## 1. The ledger is append-only

An entry of the ledger is never updated and never deleted. A correction is
another entry that **reverses** the old one, so the trail says exactly
what happened and when.

The database says so, not only the application: the migration installs a
trigger that refuses an `UPDATE` and a `DELETE` of an entry (`folio_entries`).

## 2. The three rules

They are the invariant 3 and the invariant 4 of `docs/DOMAIN_MODEL.md` §3:

1. **The balance is always the sum of the entries.** The folio carries the
   balance and the entries; the two never drift apart.
2. **A reversal never exceeds what is left to reverse** of the entry it
   reverses. The sum of the reversals of an entry can never be bigger than
   the entry itself.
3. **A closed business date accepts no new entry.** The night audit
   (`P2-13`) closes the business date of a property; the folio refuses
   everything that would be posted on it.

## 3. The entries

| Type | Effect on the balance |
|---|---|
| `charge` | raises it (the room, the extras) |
| `tax` | raises it |
| `payment` | lowers it |
| `refund` | lowers it |
| `adjustment` | either way (a correction) |
| `reversal` | lowers it, and points at the entry it reverses |

Every entry carries the **business date** it belongs to, the currency, the
source that posted it, and the snapshot of the taxes that applied at that
moment.

## 4. The money

The amounts are **minor units with an explicit currency**
(`App\Support\Money\Money`, task `P1-05`). An entry in another currency is
refused: the amounts of a folio are never summed across currencies.

## 5. The payments

A payment is recorded twice: as an entry of the ledger (it lowers the
balance) and as a row of `payments` (the method, the status, the gateway
reference). The **idempotency key** makes sure the same payment is never
taken twice.

## 6. Invoices, gapless numbering, PDF and email (P2-10)

- **Gapless per-property numbering (invariant 5)**: `invoice_sequences` holds one row per `(property_id, year)`. `EloquentInvoiceRepository::nextNumberForProperty()` ensures the row with `insertOrIgnore()`, acquires `SELECT ... FOR UPDATE`, increments `last_number`, and writes the `invoices` row inside the **same transaction**. A rollback rolls back the counter too, leaving zero gaps. Numbers follow `INV-YYYY-NNNNNN` (e.g. `INV-2026-000001`).
- **Immutable snapshot**: `InvoiceSummaryBuilder` builds an integer-minor-unit summary (`subtotal`, `service_charge_total`, `tax_total`, `grand_total`, `payments_total`, `balance_due`) reconciling identically with the folio balance and stores the snapshot in `invoices.totals_snapshot`.
- **Locale-aware PDF (ADR-0012)**: rendered via `barryvdh/laravel-dompdf` from `resources/views/pdf/folio/invoice.blade.php` using CSS table layout only (no flexbox, grid, or JS), localized across `en`, `id`, and `zh`, and stored exclusively on the **private** `MediaStorage` disk (`invoices/org-{org}/prop-{prop}/{number}.pdf`). Downloads use signed temporary URLs or authenticated `GET /api/folio/invoices/{id}/pdf`.
- **Email delivery**: `InvoiceIssuedMail` (queued on `emails`, attaches the private PDF from `MediaStorage` at send time) is dispatched after commit through `NotificationDispatcher` so every attempt is recorded in `notification_deliveries`.

## 7. What is not built yet

- **The night audit** that closes the business dates lands with `P2-13`;
  until then the closure is driven by the service.

## 8. The ledger of a stay (P2-08)

The **check-in** opens the ledger of the stay and posts the room charge
of **every night** of the stay, on the business date of that night. The
staff see what the guest owes as soon as the guest arrives.

The **check-out** refuses a guest who still owes money. A manager may
override it, and the override is audited.

The Reservations module asks for the ledger through **`StayLedger`**, a
contract of the **Reservations** module that the Folio module
implements (`EloquentStayLedger`). The dependency runs from the Folio to
the Reservations, never the other way round
(`docs/ARCHITECTURE.md` §3).

Because the charges of the nights are posted at the check-in, a stay that
has **begun** cannot be modified: the ledger is not adjusted when the
stay changes. The night audit (`P2-13`) is the task that opens it
again.

## 9. Related documents

- `docs/DOMAIN_MODEL.md` §2 — the entities, §3 — the invariants.
- `docs/MONEY.md` — the money.
- `docs/RESERVATIONS.md` — the reservation the folio belongs to.