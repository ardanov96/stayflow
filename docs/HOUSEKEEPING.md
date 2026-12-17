# HOUSEKEEPING — room status, tasks, and out-of-order maintenance

Documentation for task `P2-12` (Housekeeping board).

## 1. Responsibilities and module boundaries

The Housekeeping module owns:
- Operational cleaning states for physical room units (`dirty`, `clean`, `inspected`, `out_of_order`), updated through `CatalogService::updateRoomState()`.
- Housekeeping tasks (`housekeeping_tasks`) with assignment, priority, due date, and state-machine transitions (`pending → in_progress → completed | cancelled`).
- Out-of-order (OOO) maintenance ranges (`room_out_of_order_ranges`) tied to `Inventory` blocks.

Per `docs/ARCHITECTURE.md` §3, `Housekeeping` never imports `App\Modules\Inventory` directly and never writes to `inventory_days` directly (`AGENTS.md` §3 rule 1). Instead, `Housekeeping` declares `App\Modules\Housekeeping\Contracts\RoomInventoryBlocker`, which the composition root (`AppServiceProvider`) binds to `App\Support\Bridges\InventoryRoomBlocker` delegating to `InventoryService::block()` and `InventoryService::unblock()`.

## 2. Out-of-order and inventory synchronization

1. **No raw `out_of_order` toggle**: attempting to set a room unit directly to `out_of_order` via `PATCH /api/housekeeping/room-units/{id}/status` is refused (`422`). Out-of-order states must always carry a date range and reason so sellable availability is reduced atomically.
2. **Marking out-of-order** (`POST /api/housekeeping/room-units/{id}/out-of-order`):
   - Validates `start_date <= end_date` (`StayDate`) and rejects overlapping active OOO ranges on the same room unit.
   - Calls `RoomInventoryBlocker::blockOutOfOrder()` inside the transaction, which blocks **1 unit** of the room's `RoomType` across `[start_date, end_date]` via `InventoryService::block()` and dispatches `InventoryChanged` (`ShouldDispatchAfterCommit`, `reason = 'block'`).
   - If the range covers the property's current local date (`PropertyClock::today()`), updates the room unit status to `out_of_order`.
   - If inventory cannot be blocked (e.g. insufficient availability), the entire transaction rolls back and `InventoryChanged` is never emitted.
3. **Releasing out-of-order** (`DELETE /api/housekeeping/out-of-order/{id}`):
   - Unblocks the linked `inventory_block_id` via `InventoryService::unblock()`, emitting `InventoryChanged` (`reason = 'unblock'`) after commit.
   - Marks the range `released` and returns the room unit to `dirty` (when no other active OOO range covers today) so housekeeping cleans/inspects it before sale.

## 3. Tasks and room cleanliness propagation

- Completing `checkout_clean`, `stayover_clean`, or `deep_clean` automatically sets the room unit to `clean` (unless the room is currently `out_of_order`).
- Completing `inspection` sets the room unit to `inspected`.
- Completing `maintenance` leaves cleanliness unchanged.
- Terminal tasks (`completed`, `cancelled`) cannot be reassigned or transitioned again.

## 4. Permissions, audit, and mobile-friendly UI

- **RBAC**: `GET /housekeeping` and `GET /api/housekeeping/*` require `housekeeping.read` (`Owner`, `Manager`, `FrontDesk`, `Housekeeping`); mutating endpoints require `housekeeping.manage` (`Owner`, `Manager`, `Housekeeping`).
- **Audit log**: `housekeeping.room_status.updated`, `housekeeping.task.created`, `housekeeping.task.assigned`, `housekeeping.task.transitioned`, `housekeeping.out_of_order.created`, and `housekeeping.out_of_order.released`.
- **Mobile-friendly view**: `resources/js/Pages/Housekeeping/Board.vue` (`GET /housekeeping`) renders a responsive card board with status filters, 48px+ tap targets, native `<dialog>` for out-of-order blocking, live status announcements, and full `en`/`id`/`zh` translations.
