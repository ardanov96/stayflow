# RESERVATIONS — the aggregate and the state machine

Documentation for task `P2-01` (reservation aggregate and state machine).

## 1. The aggregate

`App\Modules\Reservations\Domain\Reservation` is the reservation. It owns:

- the **state** of the reservation, and the only moves that are legal;
- the **rooms** of the reservation (a room type, a rate plan, the nights
  and the price of each night);
- the **version**, the number of the change: it is what the callers use
  to make sure they do not write over a change they did not read;
- the **events** the reservation recorded.

Pure domain: no persistence, no framework. The application layer (task
`P2-02`) writes it and publishes the events.

## 2. The state machine

`docs/ARCHITECTURE.md` §7, and invariant 6 of `docs/DOMAIN_MODEL.md` §3:
*a reservation status only changes along the state machine*.

```
pending_payment ──▶ confirmed ──▶ checked_in ──▶ checked_out
     │                 │
     │                 ├──▶ cancelled
     ├──▶ expired      └──▶ no_show
     └──▶ cancelled
```

- A reservation is **created** either `pending_payment` (the booking
  engine: the guest has not paid) or `confirmed` (the staff of the hotel
  or an OTA).
- A cycle that **failed** does not end the reservation: it makes it
  `past_due`... (that is the subscription; for a reservation the payment
  that never comes **expires** the reservation.)
- `checked_out`, `cancelled`, `no_show` and `expired` are **final**: the
  reservation never leaves them, and it cannot be modified any more.

A move that is not on the machine is **refused**
(`InvalidReservationTransition`), never forced. The unit test tries
**every pair of states** — 49 of them — and asserts that the ones on the
machine work and the others are refused.

## 3. The versioned modifications

A modification (the dates, the guests, the number of people) is **not a
state**: it is a versioned event (`docs/ARCHITECTURE.md` §7). The
version is bumped, the `ReservationModified` event is recorded, and the
status does not change.

The version is also the optimistic lock of the row: a caller that read
the reservation before a change does not write over it.

## 4. The events

| Event | When |
|---|---|
| `ReservationCreated` | The reservation was written (the identifier is known) |
| `ReservationStatusChanged` | The state changed |
| `ReservationModified` | The reservation was modified |
| `RoomAssigned` | A physical room was assigned to one of the rooms |

Every event implements `ShouldDispatchAfterCommit`: **a listener never
observes a change that was rolled back**. The feature test proves it: the
event of a transaction that is rolled back is never published, and the
event of a transaction that commits is published once.

The events are published with the `event()` helper, not with the
`Dispatchable` trait: in Laravel 11+ that trait dispatches queued jobs,
not events.

## 5. Creating a reservation (P2-02)

`CreateReservationAction` creates the reservation of the staff of the
hotel:

1. the **quote** of the inventory decides the availability of the nights
   and the price of the stay (the staff sees the same quote before
   pressing the button);
2. the inventory is **held**, the reservation is written, and the hold is
   **committed** — the units become sold. The three happen in **one
   transaction**: either the guest has a room and the inventory says so,
   or nothing happened at all.
3. the request is **idempotent**: the idempotency key gives the same
   hold, and the same hold gives the same reservation. A double submit
   creates **one** reservation and takes the room **once**.

The four tables are `reservations`, `reservation_rooms`,
`reservation_guests` and `reservation_events` (the trail). The code of a
reservation is unique per property and carries the day of the property.

## 6. Modifying a reservation (P2-03)

`ModifyReservationAction` changes the dates, the room type, the rate
plan, the occupancy and the guests. The **inventory follows atomically**:

1. the quote of the new stay decides the availability and the price;
2. the nights the reservation no longer covers go back to availability
   (`InventoryService::releaseSoldUnits()`);
3. the new nights are held and committed;
4. the reservation is rewritten, with the version bumped.

It all happens in **one transaction**, so a modification that cannot be
satisfied leaves the reservation exactly as it was: the same nights, the
same total, the same counters.

The result carries the **diff** the staff sees: what changed, which
nights were added, which were given back, and what the stay costs now
against what it cost before.

## 7. Assigning a physical room (P2-05)

The **database** refuses a room that is already booked: the table
`reservation_room_nights` holds one row per booked night, with a unique
index on (room unit, night). That is the invariant 7 of
`docs/DOMAIN_MODEL.md` §3 — *a room unit cannot be assigned to two
reservations on overlapping nights* — and it is enforced by the database,
not by the application: two concurrent assignments of the same room
cannot both succeed, whichever one gets there first.

The PMS can **assign**, **unassign** and **move** a physical room, and
it can ask for the rooms that are **free** for every night of the stay.

## 8. The guest arrives and leaves (P2-08)

The **check-in** (`POST /api/reservations/{id}/check-in`):

1. the reservation moves to `checked_in` — a move that the state machine
   allows, and only once;
2. the physical room becomes **occupied**; the cleanliness of the room is
   the housekeeping's business, so the check-in does not touch it;
3. the ledger of the stay is **opened**, and the room charge of **every
   night** is posted on the business date of that night;
4. the staff are told what the guest **still owes**, and whether the
   guest arrived **before the desk opened**.

The **check-out** (`POST /api/reservations/{id}/check-out`):

1. the balance of the ledger is read **inside the transaction**: a
   payment that lands while the guest is at the desk is a payment that
   counts;
2. a guest who still owes money **cannot leave**. A **manager** may
   override it, and the override is **audited**: the manager and the
   amount that was left open are in the audit log;
3. the physical room becomes **vacant** and **dirty** — it needs
   cleaning;
4. the staff are told whether the guest left **after the desk closed**.

### The clock of the hotel

The early and the late warnings use the **clock of the property**, never
the clock of the server: `PropertyClock::localTime()` turns the instant
into the time of the hotel, and `LocalTime` compares it with the
check-in and the check-out time of the property. A guest who arrived at
23:00 UTC arrived at 07:00 in Bali, and the staff of the hotel in Bali
must hear about the 07:00.

### The ledger of the stay

The Reservations module must not import the Folio module
(`docs/ARCHITECTURE.md` §3). What it needs from the ledger of a stay is
declared in **`StayLedger`**, a contract of the **Reservations** module,
and the Folio module implements it (`EloquentStayLedger`). The
dependency runs from the Folio to the Reservations, never the other way
round.

### A stay that has begun cannot be modified

The room charges of the nights are already on the ledger of the stay
when the guest arrives, and the ledger is not adjusted when the stay
changes. A reservation that is `checked_in` is therefore **refused** to
any modification, and the staff are told why. The adjustment of the
ledger belongs to the night audit (`P2-13`).

## 9. Cancellation and no-show (P2-04)

`CancelReservationAction` (`POST /api/reservations/{id}/cancel`) and
`MarkNoShowAction` (`POST /api/reservations/{id}/no-show`) handle the
exit paths when a guest does not stay:

1. **Policy-based fee calculation** (`CancellationPolicy` +
   `CancellationFeeCalculator`): resolves the cancellation policy linked
   to the reservation's rate plan (or falls back to the property's
   active `cancellation` policy). Free-cancellation cutoffs are anchored
   to the reservation's arrival date and the property's `check_in_time`
   in the property's timezone. Penalties support `percent_of_total`
   (integer `Money` math with `HALF_EVEN` rounding, never floats),
   `nights` (earliest N nights, capped at stay total), and `fixed`
   minor units (capped at stay total), plus dedicated `no_show_penalty_*`
   overrides. A `pending_payment` reservation cancels with zero fee.
2. **Inventory and physical room release**: a `pending_payment`
   reservation releases its temporary hold via `InventoryService::releaseHold()`;
   a `confirmed` reservation returns sold units via
   `InventoryService::releaseSoldUnits()` and clears booked physical room
   nights (`reservation_room_nights`, invariant 7).
3. **Folio entry**: when the calculated fee is positive, the stay ledger
   is opened through `StayLedger` and charged on the property's current
   business date (`source = cancellation_fee` or `no_show_fee`).
4. **Idempotency**: repeating `cancel` on an already-cancelled
   reservation (or `markNoShow` on an already `no_show` reservation)
   returns the recorded outcome (`already_processed = true`) without
   releasing inventory again, posting a duplicate fee, bumping the
   version, or sending a duplicate notification.
5. **Notifications & audit**: audit entries (`reservation.cancelled`,
   `reservation.no_show`) are recorded inside the transaction; when a
   recipient email is supplied, locale-aware Mailables
   (`ReservationCancelledMail`, `ReservationNoShowMail`, queued on
   `emails`) are dispatched after commit via `NotificationDispatcher`.

## 10. What is not built yet

- **No screen.** The PMS reads the reservation through the contract of
  the module; the screen belongs to `P2-17`.
- **The guest** of a reservation is a soft reference: the `guests` table
  lands with the Guests module (`P2-07` / `P5-01`), and the constraint is added
  there.
- **The ledger of a stay that changes** is not adjusted: a stay that has
  begun cannot be modified at all, and the night audit (`P2-13`) is the
  task that opens it again.

## 11. Related documents

- `docs/ARCHITECTURE.md` §7 — the state machine and the booking flow.
- `docs/DOMAIN_MODEL.md` §2 — the entities, §3 — the invariants.
- `docs/INVENTORY.md` — the holds the reservations come from.
- `docs/FOLIO.md` — the ledger of the stay.
- `docs/DATES.md` — the clock of the hotel.