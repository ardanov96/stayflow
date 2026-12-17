# Tape Chart UI (P2-06)

The PMS Tape Chart provides a room-by-date visual calendar for Front Desk, Manager, Revenue, and Owner staff with 2D virtualization, drag-to-move, drag-to-extend, quick booking, unassigned bookings tray, and full keyboard accessibility.

## 1. Backend Surface (`Reservations` Module)

- **Inertia Page**: `GET /tape-chart` (`reservations.tape-chart`, middleware `['web', 'auth', 'permission:reservations.read']`) — rendered by `TapeChartPageController` into `resources/js/Pages/TapeChart/Index.vue`.
- **JSON Read API**: `GET /api/reservations/properties/{propertyId}/tape-chart?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` (`permission:reservations.read`, `throttle:60,1`).
  - Defaults to a 14-day window starting on the property's current business date (`PropertyClock::businessDate()`).
  - Enforces a maximum window of **60 days** (`422` on inverted or > 60-day ranges; `404` on cross-tenant properties).
  - Uses `CatalogService`, `PricingService`, and `GuestService` strictly through their public contracts and fetches overlapping bookings in a single indexed `reservations` query.
- **Mutations**: All create/move/extend operations go through the existing Reservations endpoints (`POST /api/reservations`, `PATCH /api/reservations/{id}`, `POST /api/reservations/{id}/room-units`, `POST /api/reservations/{id}/room-units/move`, `DELETE /api/reservations/{id}/room-units/{roomTypeId}`), preserving invariant 1 (inventory holds/commits) and invariant 7 (unique room-unit-night booking). Domain refusals return structured `404` / `422` JSON messages.
  - Note: `ModifyReservationAction` releases previously booked `reservation_room_nights` and updates the existing `reservation_rooms` row in place so extending or shortening an assigned booking never leaks stale room-night locks or duplicate room rows.

## 2. Virtualization & Scale (100 Rooms × 60 Days)

`resources/js/lib/tapeChart.js` implements pure 2D windowing (`computeVirtualRange`) for both rows (`48px` height, `overscan = 4`) and date columns (`96px` desktop / `72px` tablet width, `overscan = 3`):

- Only the visible slice of room rows (~14–22 rows) and visible date columns (~10–17 days) are mounted in the DOM at any scroll position, with exact spacer tracks (`offsetBefore` / `offsetAfter`) preserving native scrollbars and sticky room/date headers.
- Scroll updates are throttled via `requestAnimationFrame` and viewport dimensions update via `ResizeObserver`.

## 3. Accessibility & Responsive Design

- **ARIA Grid Semantics**: `role="grid"` with `aria-rowcount`, `aria-colcount`, `role="row"`, `role="columnheader"`, `role="rowheader"`, and `role="gridcell"`.
- **Keyboard Navigation**: Roving `tabindex` across grid cells (`ArrowUp`/`ArrowDown`/`ArrowLeft`/`ArrowRight`/`Home`/`End`), `Enter`/`Space` on any empty cell opens Quick Create pre-filled with that room & date, and `Enter`/`Space` on any booking bar opens the Move/Extend modal (providing a 100% keyboard-operable equivalent to drag-to-move and drag-to-extend).
- **Native `<dialog>` Modals**: Quick Create and Move/Extend dialogs use native `<dialog>` opened via `showModal()` (native `Esc` dismissal, focus containment, focus return to invoker, and `overscroll-behavior: contain` on `:modal` and `::backdrop`).
- **Non-Color Status Indicators**: Every reservation status (`confirmed`, `checked_in`, `pending_payment`, `checked_out`, `out_of_order`) pairs high-contrast color badges with a distinct symbol (`●`, `▶`, `◷`, `✓`, `✕`) and translated label across `en`, `id`, and `zh`.
- **Tablet Responsive**: Compact `72px` day columns below `900px` viewport width and touch-friendly `44px–48px` controls (`min-h-11` / `48px` rows).

## 4. Verification

- Backend & scale test (100 rooms × 60 days): `php vendor/bin/pest tests/Feature/Reservations/TapeChartApiTest.php`
- Pure JS virtualization & layout tests: `npm run test` (`tests/Js/tapeChart.test.mjs`)
- Playwright E2E + accessibility checks: `npm run test:e2e` (`e2e/tape-chart.spec.js`)
