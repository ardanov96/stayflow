# ERD — entity relationship diagram

The diagram below is generated from the schema by `php artisan schema:erd`.
It is checked by `tests/Feature/Platform/ErdDocumentTest.php`: when the
schema changes and this document does not, the test suite fails.

The logical model (the entities, the invariants and the report
definitions) is in `docs/DOMAIN_MODEL.md`.

The types are logical, not physical: `id` and `ref` are the keys, `text`
covers the JSON payloads, and the diagram is the same whether it was
drawn from SQLite or from MySQL.

<!-- BEGIN GENERATED -->
```mermaid
erDiagram
    amenities {
        int id PK
        ref organization_id FK
        ref property_id FK
        string code
        string name
        string category
        string icon
        datetime created_at
        datetime updated_at
    }
    audit_logs {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref actor_id FK
        string event
        string subject_type
        ref subject_id
        text old_values
        text new_values
        text metadata
        datetime created_at
    }
    billing_events {
        int id PK
        ref organization_id FK
        string gateway UK
        string reference UK
        string type
        datetime created_at
        datetime updated_at
    }
    business_date_closures {
        int id PK
        ref organization_id FK
        ref property_id FK
        date date UK
        datetime closed_at
        datetime created_at
        datetime updated_at
    }
    catalog_media {
        int id PK
        ref organization_id FK
        ref property_id FK
        string mediable_type
        ref mediable_id
        string disk
        string file_path
        string file_name
        string mime_type
        int file_size
        int width
        int height
        text caption
        int sort_order
        int is_primary
        datetime created_at
        datetime updated_at
    }
    folio_entries {
        int id PK
        ref organization_id FK
        ref folio_id FK
        string type
        int amount_minor
        string currency
        date business_date
        datetime posted_at
        ref reversal_of_id FK
        string source
        text tax_snapshot
        int created_by FK
        datetime created_at
    }
    folios {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref reservation_id FK
        string status
        string currency
        int balance_minor
        datetime created_at
        datetime updated_at
    }
    guest_identity_documents {
        int id PK
        ref organization_id FK
        ref guest_id FK
        string type
        text number
        string country
        date expiry
        datetime created_at
        datetime updated_at
    }
    guests {
        int id PK
        ref organization_id FK
        string first_name
        string last_name
        string email
        string email_normalized
        string phone
        string phone_e164
        string country
        string language
        text notes
        ref merged_into_id FK
        datetime merged_at
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }
    housekeeping_tasks {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_unit_id FK
        string type
        string status
        string priority
        int assigned_to FK
        date due_on
        string notes
        datetime started_at
        datetime completed_at
        int created_by FK
        datetime created_at
        datetime updated_at
    }
    inventory_blocks {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_type_id FK
        date start_date
        date end_date
        int units
        string reason
        int created_by FK
        datetime created_at
        datetime updated_at
    }
    inventory_days {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_type_id FK
        date date UK
        int total_units
        int held_units
        int sold_units
        int blocked_units
        datetime created_at
        datetime updated_at
    }
    inventory_hold_lines {
        int id PK
        ref organization_id FK
        ref hold_id FK
        ref property_id FK
        date date UK
        int units
        datetime created_at
        datetime updated_at
    }
    inventory_holds {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_type_id FK
        date check_in
        date check_out
        int units
        string status
        string idempotency_key UK
        datetime expires_at
        ref reservation_id
        datetime committed_at
        datetime released_at
        datetime expired_at
        string release_reason
        datetime created_at
        datetime updated_at
    }
    invoice_sequences {
        int id PK
        ref organization_id FK
        ref property_id FK
        int year UK
        int last_number
        datetime created_at
        datetime updated_at
    }
    invoices {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref folio_id FK
        ref reservation_id FK
        string number UK
        int sequence_year UK
        int sequence_number UK
        string locale
        string currency
        int subtotal_minor
        int tax_total_minor
        int service_charge_total_minor
        int payments_total_minor
        int balance_due_minor
        text totals_snapshot
        string pdf_path
        datetime issued_at
        int issued_by FK
        datetime created_at
        datetime updated_at
    }
    login_attempts {
        int id PK
        string email
        string ip_address
        text user_agent
        int successful
        string failure_reason
        ref user_id FK
        datetime attempted_at
    }
    memberships {
        int id PK
        ref user_id FK
        ref organization_id FK
        ref property_id FK
        string role
        datetime created_at
        datetime updated_at
        datetime deleted_at
        int property_id_key UK
    }
    night_audit_runs {
        int id PK
        ref organization_id FK
        ref property_id FK
        date business_date UK
        date next_business_date
        string currency
        string status
        int in_house_count
        int room_charges_posted_count
        int room_charges_skipped_count
        int room_charges_posted_minor
        int total_room_charges_minor
        int total_taxes_minor
        int total_other_charges_minor
        int total_payments_minor
        int total_refunds_minor
        int net_folio_movement_minor
        int open_folios_count
        int open_folios_balance_minor
        text report_snapshot
        int run_by FK
        datetime completed_at
        datetime created_at
        datetime updated_at
    }
    notification_deliveries {
        int id PK
        ref organization_id FK
        ref property_id FK
        string channel
        string template
        string locale
        string recipient
        string status
        ref provider_message_id
        string error
        datetime delivered_at
        datetime created_at
        datetime updated_at
    }
    organizations {
        int id PK
        string name
        string slug UK
        string status
        string default_locale
        text settings
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }
    password_reset_tokens {
        string email PK
        string token
        datetime created_at
    }
    payments {
        int id PK
        ref organization_id FK
        ref folio_id FK
        string method
        int amount_minor
        string currency
        string status
        string gateway_ref
        string idempotency_key UK
        datetime created_at
        datetime updated_at
        string kind
        ref folio_entry_id FK
        ref original_payment_id FK
        date business_date
        string reference
        string notes
        int recorded_by FK
        int approved_by FK
        datetime approved_at
        int rejected_by FK
        datetime rejected_at
        string rejection_reason
    }
    properties {
        int id PK
        ref organization_id FK
        string name
        string slug UK
        string status
        datetime created_at
        datetime updated_at
        datetime deleted_at
        string timezone
        string currency
        string check_in_time
        string check_out_time
        string email
        string phone
        text address
        text description
    }
    property_amenities {
        ref property_id PK
        ref amenity_id PK
    }
    property_policies {
        int id PK
        ref organization_id FK
        ref property_id FK
        string type UK
        string title
        text description
        text structured_terms
        int is_active
        datetime created_at
        datetime updated_at
    }
    rate_plans {
        int id PK
        ref organization_id FK
        ref property_id FK
        string code UK
        string name
        text description
        string meal_plan
        ref cancellation_policy_id FK
        ref parent_rate_plan_id FK
        string derivation_type
        int derivation_value
        int is_active
        int sort_order
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }
    rate_prices {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref rate_plan_id FK
        ref room_type_id FK
        date date UK
        int base_price_minor
        string currency
        int extra_adult_price_minor
        int extra_child_price_minor
        datetime created_at
        datetime updated_at
    }
    reservation_events {
        int id PK
        ref organization_id FK
        ref reservation_id FK
        string type
        text payload
        ref actor_id FK
        datetime at
        datetime created_at
        datetime updated_at
    }
    reservation_guests {
        int id PK
        ref organization_id FK
        ref reservation_id FK
        ref guest_id UK
        string role
        datetime created_at
        datetime updated_at
    }
    reservation_room_nights {
        int id PK
        ref organization_id FK
        ref reservation_id FK
        ref reservation_room_id FK
        ref room_unit_id FK
        date date UK
        datetime created_at
        datetime updated_at
    }
    reservation_rooms {
        int id PK
        ref organization_id FK
        ref reservation_id FK
        ref property_id FK
        ref room_type_id FK
        ref rate_plan_id FK
        ref room_unit_id FK
        text nights
        int total_minor
        string currency
        datetime created_at
        datetime updated_at
    }
    reservations {
        int id PK
        ref organization_id FK
        ref property_id FK
        string code UK
        string status
        string source
        string channel_ref
        ref guest_id
        date arrival
        date departure
        int adults
        int children
        int total_minor
        string currency
        int version
        ref hold_id FK
        int created_by FK
        datetime created_at
        datetime updated_at
    }
    restrictions_days {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref rate_plan_id FK
        ref room_type_id FK
        date date UK
        int min_stay
        int max_stay
        int cta
        int ctd
        int stop_sell
        datetime created_at
        datetime updated_at
    }
    room_out_of_order_ranges {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_unit_id FK
        ref room_type_id FK
        ref inventory_block_id FK
        date start_date
        date end_date
        string reason
        string status
        int created_by FK
        int released_by FK
        datetime released_at
        datetime created_at
        datetime updated_at
    }
    room_type_amenities {
        ref room_type_id PK
        ref amenity_id PK
    }
    room_types {
        int id PK
        ref organization_id FK
        ref property_id FK
        string code UK
        string name
        text description
        int base_occupancy
        int max_adults
        int max_children
        int total_units
        string status
        datetime created_at
        datetime updated_at
        datetime deleted_at
    }
    room_units {
        int id PK
        ref organization_id FK
        ref property_id FK
        ref room_type_id FK
        string number UK
        string floor
        string bed_config
        string status
        int is_active
        text notes
        datetime created_at
        datetime updated_at
        datetime deleted_at
        string occupancy_state
    }
    sessions {
        string id PK
        ref user_id
        string ip_address
        text user_agent
        text payload
        int last_activity
    }
    settings {
        int id PK
        ref organization_id FK
        ref property_id FK
        string key UK
        text value
        int updated_by FK
        datetime created_at
        datetime updated_at
    }
    staff_invitations {
        int id PK
        ref organization_id FK
        ref property_id FK
        string email
        string role
        string token_hash UK
        int invited_by FK
        datetime expires_at
        datetime accepted_at
        datetime revoked_at
        datetime created_at
        datetime updated_at
    }
    subscription_invoices {
        int id PK
        ref organization_id FK
        ref subscription_id FK
        int amount_minor
        string currency
        string status
        string period_reference UK
        datetime period_ends_at
        datetime paid_at
        string failure_reason
        datetime created_at
        datetime updated_at
    }
    subscriptions {
        int id PK
        ref organization_id FK
        string plan
        string status
        datetime trial_ends_at
        datetime current_period_ends_at
        string gateway
        string gateway_reference
        datetime canceled_at
        datetime created_at
        datetime updated_at
    }
    tax_rules {
        int id PK
        ref organization_id FK
        ref property_id FK
        string name
        string kind
        int rate_bps
        int is_inclusive
        string applies_to
        int order
        int is_active
        datetime created_at
        datetime updated_at
    }
    users {
        int id PK
        string name
        string email UK
        datetime email_verified_at
        string password
        string remember_token
        datetime created_at
        datetime updated_at
        text two_factor_secret
        text two_factor_recovery_codes
        datetime two_factor_confirmed_at
        datetime last_login_at
        string last_login_ip
        int failed_login_count
        datetime locked_until
    }
    properties ||--o{ amenities : "property_id"
    organizations ||--o{ amenities : "organization_id"
    users ||--o{ audit_logs : "actor_id"
    properties ||--o{ audit_logs : "property_id"
    organizations ||--o{ audit_logs : "organization_id"
    organizations ||--o{ billing_events : "organization_id"
    properties ||--o{ business_date_closures : "property_id"
    organizations ||--o{ business_date_closures : "organization_id"
    properties ||--o{ catalog_media : "property_id"
    organizations ||--o{ catalog_media : "organization_id"
    users ||--o{ folio_entries : "created_by"
    folio_entries ||--o{ folio_entries : "reversal_of_id"
    folios ||--o{ folio_entries : "folio_id"
    organizations ||--o{ folio_entries : "organization_id"
    reservations ||--o{ folios : "reservation_id"
    properties ||--o{ folios : "property_id"
    organizations ||--o{ folios : "organization_id"
    guests ||--o{ guest_identity_documents : "guest_id"
    organizations ||--o{ guest_identity_documents : "organization_id"
    guests ||--o{ guests : "merged_into_id"
    organizations ||--o{ guests : "organization_id"
    users ||--o{ housekeeping_tasks : "created_by"
    users ||--o{ housekeeping_tasks : "assigned_to"
    room_units ||--o{ housekeeping_tasks : "room_unit_id"
    properties ||--o{ housekeeping_tasks : "property_id"
    organizations ||--o{ housekeeping_tasks : "organization_id"
    users ||--o{ inventory_blocks : "created_by"
    room_types ||--o{ inventory_blocks : "room_type_id"
    properties ||--o{ inventory_blocks : "property_id"
    organizations ||--o{ inventory_blocks : "organization_id"
    room_types ||--o{ inventory_days : "room_type_id"
    properties ||--o{ inventory_days : "property_id"
    organizations ||--o{ inventory_days : "organization_id"
    properties ||--o{ inventory_hold_lines : "property_id"
    inventory_holds ||--o{ inventory_hold_lines : "hold_id"
    organizations ||--o{ inventory_hold_lines : "organization_id"
    room_types ||--o{ inventory_holds : "room_type_id"
    properties ||--o{ inventory_holds : "property_id"
    organizations ||--o{ inventory_holds : "organization_id"
    properties ||--o{ invoice_sequences : "property_id"
    organizations ||--o{ invoice_sequences : "organization_id"
    users ||--o{ invoices : "issued_by"
    reservations ||--o{ invoices : "reservation_id"
    folios ||--o{ invoices : "folio_id"
    properties ||--o{ invoices : "property_id"
    organizations ||--o{ invoices : "organization_id"
    users ||--o{ login_attempts : "user_id"
    properties ||--o{ memberships : "property_id"
    organizations ||--o{ memberships : "organization_id"
    users ||--o{ memberships : "user_id"
    users ||--o{ night_audit_runs : "run_by"
    properties ||--o{ night_audit_runs : "property_id"
    organizations ||--o{ night_audit_runs : "organization_id"
    properties ||--o{ notification_deliveries : "property_id"
    organizations ||--o{ notification_deliveries : "organization_id"
    users ||--o{ payments : "rejected_by"
    users ||--o{ payments : "approved_by"
    users ||--o{ payments : "recorded_by"
    payments ||--o{ payments : "original_payment_id"
    folio_entries ||--o{ payments : "folio_entry_id"
    organizations ||--o{ payments : "organization_id"
    folios ||--o{ payments : "folio_id"
    organizations ||--o{ properties : "organization_id"
    amenities ||--o{ property_amenities : "amenity_id"
    properties ||--o{ property_amenities : "property_id"
    properties ||--o{ property_policies : "property_id"
    organizations ||--o{ property_policies : "organization_id"
    rate_plans ||--o{ rate_plans : "parent_rate_plan_id"
    property_policies ||--o{ rate_plans : "cancellation_policy_id"
    properties ||--o{ rate_plans : "property_id"
    organizations ||--o{ rate_plans : "organization_id"
    room_types ||--o{ rate_prices : "room_type_id"
    rate_plans ||--o{ rate_prices : "rate_plan_id"
    properties ||--o{ rate_prices : "property_id"
    organizations ||--o{ rate_prices : "organization_id"
    users ||--o{ reservation_events : "actor_id"
    reservations ||--o{ reservation_events : "reservation_id"
    organizations ||--o{ reservation_events : "organization_id"
    reservations ||--o{ reservation_guests : "reservation_id"
    organizations ||--o{ reservation_guests : "organization_id"
    room_units ||--o{ reservation_room_nights : "room_unit_id"
    reservation_rooms ||--o{ reservation_room_nights : "reservation_room_id"
    reservations ||--o{ reservation_room_nights : "reservation_id"
    organizations ||--o{ reservation_room_nights : "organization_id"
    room_units ||--o{ reservation_rooms : "room_unit_id"
    rate_plans ||--o{ reservation_rooms : "rate_plan_id"
    room_types ||--o{ reservation_rooms : "room_type_id"
    properties ||--o{ reservation_rooms : "property_id"
    reservations ||--o{ reservation_rooms : "reservation_id"
    organizations ||--o{ reservation_rooms : "organization_id"
    users ||--o{ reservations : "created_by"
    inventory_holds ||--o{ reservations : "hold_id"
    properties ||--o{ reservations : "property_id"
    organizations ||--o{ reservations : "organization_id"
    room_types ||--o{ restrictions_days : "room_type_id"
    rate_plans ||--o{ restrictions_days : "rate_plan_id"
    properties ||--o{ restrictions_days : "property_id"
    organizations ||--o{ restrictions_days : "organization_id"
    users ||--o{ room_out_of_order_ranges : "released_by"
    users ||--o{ room_out_of_order_ranges : "created_by"
    inventory_blocks ||--o{ room_out_of_order_ranges : "inventory_block_id"
    room_types ||--o{ room_out_of_order_ranges : "room_type_id"
    room_units ||--o{ room_out_of_order_ranges : "room_unit_id"
    properties ||--o{ room_out_of_order_ranges : "property_id"
    organizations ||--o{ room_out_of_order_ranges : "organization_id"
    amenities ||--o{ room_type_amenities : "amenity_id"
    room_types ||--o{ room_type_amenities : "room_type_id"
    properties ||--o{ room_types : "property_id"
    organizations ||--o{ room_types : "organization_id"
    room_types ||--o{ room_units : "room_type_id"
    properties ||--o{ room_units : "property_id"
    organizations ||--o{ room_units : "organization_id"
    users ||--o{ settings : "updated_by"
    properties ||--o{ settings : "property_id"
    organizations ||--o{ settings : "organization_id"
    users ||--o{ staff_invitations : "invited_by"
    properties ||--o{ staff_invitations : "property_id"
    organizations ||--o{ staff_invitations : "organization_id"
    subscriptions ||--o{ subscription_invoices : "subscription_id"
    organizations ||--o{ subscription_invoices : "organization_id"
    organizations ||--o{ subscriptions : "organization_id"
    properties ||--o{ tax_rules : "property_id"
    organizations ||--o{ tax_rules : "organization_id"
```
## Tables

| Table | Module |
|---|---|
| `amenities` | catalog |
| `audit_logs` | platform |
| `billing_events` | *(no model)* |
| `business_date_closures` | folio |
| `catalog_media` | catalog |
| `folio_entries` | *(no model)* |
| `folios` | *(no model)* |
| `guest_identity_documents` | guests |
| `guests` | guests |
| `housekeeping_tasks` | housekeeping |
| `inventory_blocks` | inventory |
| `inventory_days` | inventory |
| `inventory_hold_lines` | inventory |
| `inventory_holds` | inventory |
| `invoice_sequences` | folio |
| `invoices` | folio |
| `login_attempts` | platform |
| `memberships` | platform |
| `night_audit_runs` | folio |
| `notification_deliveries` | *(no model)* |
| `organizations` | platform |
| `password_reset_tokens` | *(no model)* |
| `payments` | folio |
| `properties` | catalog |
| `property_amenities` | *(no model)* |
| `property_policies` | catalog |
| `rate_plans` | inventory |
| `rate_prices` | inventory |
| `reservation_events` | reservations |
| `reservation_guests` | reservations |
| `reservation_room_nights` | *(no model)* |
| `reservation_rooms` | reservations |
| `reservations` | reservations |
| `restrictions_days` | inventory |
| `room_out_of_order_ranges` | housekeeping |
| `room_type_amenities` | *(no model)* |
| `room_types` | catalog |
| `room_units` | catalog |
| `sessions` | *(no model)* |
| `settings` | *(no model)* |
| `staff_invitations` | platform |
| `subscription_invoices` | *(no model)* |
| `subscriptions` | *(no model)* |
| `tax_rules` | catalog |
| `users` | *(no model)* |

The tables marked *(no model)* have no Eloquent model yet: `billing_events`, `folio_entries`, `folios`, `notification_deliveries`, `password_reset_tokens`, `property_amenities`, `reservation_room_nights`, `room_type_amenities`, `sessions`, `settings`, `subscription_invoices`, `subscriptions`, `users`.
<!-- END GENERATED -->

## Notes

The diagram is the physical schema. The logical model — what each entity
means, the invariants it must hold and the report definitions — is in
`docs/DOMAIN_MODEL.md`.

Two things a reviewer should look at:

- `memberships.property_id` is nullable and the membership survives the
  deletion of a property (`ON DELETE SET NULL`).
- `inventory_holds.reservation_id` has no foreign key on purpose: the
  `reservations` table lands with the Reservations module (P2-01) and the
  constraint is added there.
- `audit_logs.subject_id` points at the audited row without a foreign key:
  the log entry has to stay meaningful even when the subject is deleted.

## Sign-off

The generated part above is checked by
`tests/Feature/Platform/ErdDocumentTest.php`, so it always describes the
schema that exists. The sign-off below is the human part of task `P0-03`.

| Reviewer | Date | Result | Notes |
|---|---|---|---|
| | | | |
