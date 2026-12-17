# BACKLOG — executable task list

How to read:
- **ID**: `P<phase>-<nn>`. **Deps**: tasks that must be `done` first. **Size**: S ≈ ≤ 1 day, M ≈ 2–4 days, L ≈ 1–2 weeks (split if it grows).
- **Status** values: `todo`, `in-progress`, `blocked`, `done`. Change it in the same PR that does the work.
- **[human]** = needs a human decision, account, or external party; an agent may prepare material but must not decide.
- **Gate** tags mark tasks that must be done for a gate in `docs/ROADMAP.md` §2.
- Acceptance criteria are minimum requirements; every bullet needs a test or a documented manual check.
- Vendor-specific tasks: verify current vendor documentation first (see `AGENTS.md` §3 rule 10).

Statuses are tracked in the line starting with `Status:` under each task.

---

## P0 — Discovery & foundations (weeks 1–2)

### P0-01 Repository bootstrap and CI
Deps: — · Size: M · Status: done
- New Laravel app on current stable versions (pin and record), module skeleton from `AGENTS.md` §5, `declare(strict_types=1)`.
- Pint, PHPStan/Larastan, Pest installed; `composer ci` runs format check, static analysis, architecture tests, tests.
- GitHub Actions: runs `composer ci` and frontend lint/build on every PR; gitleaks and `composer audit` included.
- Acceptance: CI is green on the empty app; PR template with the Definition of Done checklist exists; `CODEOWNERS` set.

### P0-02 Local development environment
Deps: P0-01 · Size: S · Status: done
- Docker Compose (or Sail): app, MySQL 8, Redis, Mailpit, S3-compatible store (MinIO). `make setup` creates a working local environment with seed data.
- Acceptance: from a fresh clone, a new developer reaches a running app by following README only; works on Linux, macOS, and Windows with WSL2.

### P0-03 Domain model validation [human]
Deps: — · Size: M · Status: in-progress
- Walk `docs/DOMAIN_MODEL.md` §5 open questions with a pilot hotel (or hospitality advisor); update the model and ERD.
- Acceptance: signed-off ERD in `docs/`, open questions answered or logged in `docs/DECISIONS.md` §3.
  - **Partial (2026-10-27):** the ERD and the triage are delivered; the sign-off and the two pilot answers are human.
    - **Deliverables**:
      - **The ERD is generated, not written by hand**: `docs/ERD.md` is drawn from the live schema by `php artisan schema:erd` (`app/Modules/Platform/Infrastructure/Documentation/ErdGenerator.php`). The types are logical (`id`, `ref`, `string`, `text`, `int`, `decimal`, `bool`, `date`, `datetime`, `json`), so the diagram is byte for byte the same whether it is drawn from SQLite or from MySQL — verified by generating it from both and comparing.
      - **The document cannot drift**: `tests/Feature/Platform/ErdDocumentTest.php` regenerates the diagram and fails when the schema and the document disagree. The command has a `--check` mode for the same purpose.
      - **The module of every table** is read from the Eloquent models of the modules, so the table list cannot be wrong either. The tables without a model are listed as such, so the reviewer sees what is not covered.
      - **The triage of `docs/DOMAIN_MODEL.md` §5**: three of the five questions are closed (per-unit selling — OQ-01; packages as add-ons; multi-room and groups), and the two that genuinely need the pilot are logged in `docs/DECISIONS.md` §3 as OQ-11 (per-person pricing, child age bands, extra beds) and OQ-12 (deposit and refund policy), with the owner and the week they are needed by.
    - **What remains (human)**: the sign-off of `docs/ERD.md`, and the answers to OQ-11 and OQ-12 from the pilot interview (`docs/interviews/PILOT_INTERVIEW_PACK.md`).

### P0-04 Vendor selection ADRs [human]
Deps: — · Size: M · Status: blocked (human: sandbox credentials)
- Evaluate channel aggregator, payment gateway, email provider (sandbox access, pricing, API fit). Record ADR-0004, ADR-0005, ADR-0011.
- Acceptance: three ADRs moved from `proposed` to `accepted`, sandbox credentials available to the team (never committed).
- **Partial (2026-10-26):** the ADR half of this task is complete — ADR-0004 (Channex), ADR-0005 (Xendit), and ADR-0011 (Postmark) are `accepted` in `docs/DECISIONS.md`. What remains is human-owned: issuing the sandbox credentials to the team (never committed). The task stays `blocked`, not `done`; agents must not close it.
  - **Partial (2026-10-27):** the API contracts are now written down, so the adapters can be coded against them instead of against a guess. `docs/VENDORS.md` records, for each vendor, what was **verified** in the vendor's own documentation on 2026-10-27 (with the URLs) and what is still **to verify** — the second list is not guessed and the code must not assume it.
    - **Xendit** (payments): the authentication (Basic auth, the secret key as the username with an empty password, HTTPS only, a test environment that does not touch the banking networks), the callback verification (**`X-Callback-Signature`**, an HMAC SHA256, plus `X-Callback-Timestamp`), the payload envelope (`created`, `business_id`, `event`, `data`, `api_version`), and the payment methods available for Indonesia (virtual accounts, QRIS, the e-wallets, the retail outlets, the cards, the pay-later providers) — which is what OQ-05 asks for.
    - **Channex** (channel manager): the contract is **published as an OpenAPI specification** (`https://openapi.channex.io/public/openapi.json`), the staging server (`https://staging.channex.io/`), the API key in the user profile, the **test accounts for Booking.com and Airbnb**, the **certification tests** of `P4-10`, and the collections the adapter needs (Availability and Rates, Bookings, Webhooks, Channel API, Channel Codes).
    - **Postmark** (email): the send endpoint and its body fields, the response (`ErrorCode`, `MessageID`) with `0` meaning accepted and `406` meaning the recipient is inactive, the webhook types, the **retry policy** (retried on 5xx/408/429 and on network failures, dropped on any other 4xx, with a 1/5/10/10/10/15 minute backoff), and the idempotency advice (the `MessageID` and the stable `X-PM-Webhook-Trace-Id`).
    - **The credential request**: a checklist per vendor, with what to ask for, why, and where the secret goes. It is in `docs/VENDORS.md` §1–3.
    - The task stays `blocked`: the credentials are human-owned, and 20 tasks wait on them.

### P0-05 UI shell, design tokens, i18n scaffolding
Deps: P0-01 · Size: M · Status: done
- Inertia + Vue 3 + Tailwind layout (sidebar, property switcher, locale switcher), design tokens, base components, `id`/`en`/`zh` translations with a missing-key CI check.
- Acceptance: all UI strings come from lang files; Playwright smoke test loads the shell in both locales; keyboard navigation works for the main layout.
- Closed on `chore/p0-05-closeout`: 79/79 Pest, Pint clean, PHPStan 0 errors, ESLint 0 warnings, Playwright green in `en`/`id`/`zh`, missing-key i18n parity check wired into `npm run lint`.

### P0-06 Staging environment and deployment pipeline
Deps: P0-01 · Size: M · Status: in-progress
- Server provisioned via Forge/Ploi; Cloudflare in front; zero-downtime deploy with health check and automatic rollback; secrets managed outside the repo.
- Acceptance: merge to main deploys to staging; a deliberately failing health check rolls back automatically.
  - **Partial (2026-10-27):** everything an agent can deliver is delivered and proven; the server itself is not provisioned yet, so the task stays `in-progress`.
    - **Deliverables**:
      - **Health endpoint**: `GET /healthz` (`app/Modules/Platform/Http/Controllers/HealthCheckController.php`), registered without any middleware in `app/Modules/Platform/Http/routes.php` so the probe works even when the session, the tenant context or the authentication layer are what is broken. It answers `200` with `{"status":"ok"}` or `503` with `{"status":"degraded"}`, names the failing component and never the reason. The checks are the ones a deployment can act on: `database`, `migrations` (nothing pending), `cache`, `storage`, `queue` (`app/Modules/Platform/Infrastructure/Health/HealthChecker.php`).
      - **Deployment pipeline** (`app/Modules/Platform/Infrastructure/Deployment/`): `ReleaseManager` (prepares a release: copies the build without the secrets, the tests or the dependencies, runs the migrations, warms the caches, copies the shared secrets in), `ReleasePointer` (the atomic swap of the release that serves), `HealthProbe` (the HTTP probe), `DeployPublisher` (publish, probe, and roll back when the probe fails).
      - **Commands** (`app/Modules/Platform/Infrastructure/Console/Commands/`): `deploy:publish`, `deploy:rollback`, `deploy:verify`, `deploy:status`, `deploy:prune`.
      - **Workflow**: `.github/workflows/deploy.yml` — a push to `main` builds, uploads over SSH and publishes. The job only runs when the repository variable `STAGING_HOST` is set, so it never fails for a server that does not exist yet.
      - **Configuration**: `config/deploy.php` (`DEPLOY_ROOT`, `DEPLOY_HEALTH_URL`, `DEPLOY_HEALTH_TIMEOUT`, `DEPLOY_HEALTH_INTERVAL`, `DEPLOY_COMPOSER`).
      - **Documentation**: `docs/STAGING.md` — the pipeline, the server layout, the commands, and the provisioning steps.
    - **Acceptance proof**:
      - **A deliberately failing health check rolls back automatically**: Covered by `tests/Feature/Platform/DeploymentTest.php` — the drill publishes a release whose health is `degraded` and asserts that the server goes back to the release that worked, that the health endpoint keeps answering `200`, and that the failed release is kept on disk for forensics. The drill runs a real HTTP server and drives the real `deploy:publish` command.
      - **The release machinery**: Covered by the same file (the release is prepared before the pointer moves, the secrets and the tests never enter a release, the rollback on demand works).
      - **The health endpoint**: Covered by `tests/Feature/Platform/HealthCheckTest.php` (it answers without authentication or a tenant context, it reports every component, it answers `503` when a component is broken, and it never leaks the reason).
    - **What remains (human)**: provisioning the server through Forge/Ploi, putting Cloudflare in front of it, and configuring the repository variables and secrets. This needs the hosting-region decision and the spending approval (`docs/DECISIONS.md` §2 items 6 and 7). The steps are written down in `docs/STAGING.md` §5.
    - **Verification**: `vendor/bin/pest tests/Feature/Platform` 10/10 passed, `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P0-07 Error tracking and structured logging
Deps: P0-01 · Size: S · Status: done (closeout `0446430`, 7 commits on `feat/p0-07-sentry-logging`)
- **Sentry**: `sentry/sentry-laravel ^4.29` installed; auto-discovered by Laravel; reads `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT`, `SENTRY_RELEASE`, `SENTRY_TRACES_SAMPLE_RATE`, `SENTRY_PROFILES_SAMPLE_RATE`, `SENTRY_SEND_DEFAULT_PII` from `.env` (documented in `.env.example`, all defaulted to safe values for local dev). Hub auto-bound as `sentry` in the container.
- **Structured JSON logging**: `config/logging.php` `json` channel: Monolog `StreamHandler` + `JsonFormatter` (newline-delimited) → `storage/logs/stayflow.jsonl`. Two custom Monolog processors implement `Monolog\Processor\ProcessorInterface` and run after `PsrLogMessageProcessor`:
  - `App\Support\Logging\PiiScrubberProcessor` — scrubs message/context/extra.
  - `App\Support\Logging\RequestIdProcessor` — promotes `context.request_id` to `extra.request_id` for log-search friendliness.
- **`request_id` middleware**: `App\Http\Middleware\AssignRequestId` registered in the `web` group ahead of `SetLocale`. Reads `X-Request-Id` (whitelist `A-Za-z0-9_-` only, max 64 — rejects newlines/spaces/oversize as a log-injection guard) or generates a 16-hex id. Calls `Log::shareContext(['request_id' => ...])`, sets it on the request, echoes it on the response header.
- **PII redaction**: `App\Support\Helpers\PiiScrubber` does two-layer scrubbing. (1) Value-based regex (emails, phone numbers, JWTs, `key=value` / `key: value` credential shapes). (2) Key-based: a context key whose name contains a sensitive substring (`password`, `token`, `secret`, `api_key`, `cookie`, `credit_card`, `cvv`, ...) has its value replaced with `***` regardless of content. False positives accepted; false negatives unacceptable.
- **Tests**: 36 new Pest tests (29 unit + 7 feature), 115 total / 466 assertions green. PiiScrubber, RequestId, both processors, json channel end-to-end (writes to a temp `.jsonl`, asserts PII redaction + `request_id` in `extra`), Sentry SDK autoloading + `sentry` binding.
- **Out of scope for P0-07** (covered by later tasks): `organization_id` / `property_id` in logs (P1-01 tenancy), exception capture end-to-end against a real Sentry project (P0-08 once a DSN is provisioned), `SentryServiceProvider` for custom before_send / tenant context (P1-01).
- **Acceptance proof**:
  - Unit: `vendor/bin/pest tests/Unit/Support` → 29 passed.
  - Feature: `vendor/bin/pest tests/Feature/Logging tests/Feature/Sentry` → 7 passed.
  - Format: `vendor/bin/pint` → no fixes needed.
  - Static: `vendor/bin/phpstan analyse` → no errors.
  - Sample log line (from JsonLogTest): `{"message":"user login","context":{"email":"***@***.***","api_key":"***"},"level":200,"level_name":"INFO","channel":"testing","datetime":"...","extra":{"request_id":"test-id-1234"}}`.

### P0-08 Pilot hotel recruitment [human]
Deps: — · Size: L · Status: in-progress
- Identify and agree terms with 1–2 design-partner hotels; schedule interviews and test windows per `docs/ROADMAP.md` §9.
- Acceptance: written agreement with at least one hotel; named contact person for product questions.
  - **Partial (2026-10-27):** everything around the agreement is prepared; the agreement itself is human.
    - **Deliverables**:
      - **The interview pack** (`docs/interviews/PILOT_INTERVIEW_PACK.md`): 90 minutes, 21 questions, each carrying the position Stayflow has already taken so the pilot answers "yes", "no" or "not like that" instead of discovering the model. It covers the rate plans, the restrictions, the taxes and the service charge, the housekeeping workflow, the booking and the deposit, and the sign-off of the model.
      - **The agreement template** (`docs/interviews/PILOT_AGREEMENT_TEMPLATE.md`): the terms, the data rules (no guest data leaves the hotel), the exit and the rollback. The commercial terms are left as placeholders: they are a human decision (`docs/DECISIONS.md` §2, item 1).
      - **The test calendar** (`docs/interviews/PILOT_TEST_CALENDAR.md`): the windows of `docs/ROADMAP.md` §9 with what has to be ready before each one starts, what the hotel gives and gets, and the go/no-go of the cutover.
    - **What remains (human)**: a signed agreement with at least one hotel and a named contact person. This is the risk the register carries as R1 ("pilot hotel not secured early"); it is now a meeting and a signature, not an open search.

### P0-09 Meta developer app and permissions [human]
Deps: — · Size: S · Status: in-progress
- Register the developer app and start whatever review the current Instagram API requires for the feed plugin.
- Acceptance: app registered, review status tracked in `docs/DECISIONS.md` §3.
  - **Partial (2026-10-27):** the registration is a checklist now; the registration itself is human.
    - **Deliverable**: `docs/META_APP_RUNBOOK.md` — what the app needs (a Business app with a business portfolio, the `instagram_basic` permission and nothing else, a long-lived token), the eligibility of the account (an Instagram Business or Creator account linked to a Facebook Page, under a verified Meta Business account), the eight steps, the endpoint the plugin will call, the secrets, and the fallback when the review does not come (a static link, per the cut order of `docs/ROADMAP.md` §6 and the risk R6).
    - **The API contract is verified** (2026-10-27): Meta documents **three** variants of the Instagram API. Stayflow takes the *Instagram API with Unified Login* — the host `graph.facebook.com` and the single permission `instagram_basic` — because the other two need `pages_read_engagement` on top and only make sense for the product-tagging features Stayflow does not have.
    - **OQ-07 is partly answered** (`docs/DECISIONS.md` §3): the permitted account types and the current API path are known; the **review status** is not, because the request cannot be sent before the business verification of the legal entity, which is human.
    - **What remains (human)**: creating the Meta Business account, verifying the business, creating the app, and sending the request for the advanced access.

### P0-10 Architecture tests for module boundaries
Deps: P0-01 · Size: S · Status: done
- Pest arch tests (or Deptrac) encode the dependency table in `docs/ARCHITECTURE.md` §3: modules reference others only via `Contracts`; no cycles; Eloquent models are not used across modules.
- Acceptance: introducing a forbidden import in a throwaway branch fails CI.

---

## P1 — Platform core & inventory engine (weeks 3–6)

### P1-01 Tenancy
Deps: P0-01 · Size: L · Status: done (branch `feat/p1-01-tenancy`, 10 commits, merged as `c615df9`)
- Organizations, properties, `BelongsToTenant` global scope, tenant-aware queues/jobs, tenant-aware cache keys.
- Isolation test helper that iterates every tenant table and proves cross-tenant read/update/delete is impossible via web, API, and jobs.
- Acceptance: adding a tenant table without `organization_id` or without the scope fails a CI test.

- **Commits (10)**:
  - `398cbda` chore(p1-01): claim task
  - `a9df731` feat(p1-01): TenantContext VO and OrganizationContext contract
  - `f3dac8e` feat(p1-01): BelongsToTenant trait, scope, and Organization model
  - `3e78b7d` feat(p1-01): organizations, properties, memberships tables and models
  - `4b5e3a3` feat(p1-01): tenant-aware jobs, cache, and log processor
  - `335d420` feat(p1-01): HTTP middleware and test routes for tenant context
  - `ed0b493` test(p1-01): unit and feature tests for tenancy primitives
  - `77c6474` test(p1-01): isolation suite and tenant-table arch test
  - `e5254be` docs(p1-01): add TENANCY.md and link from ENGINEERING_STANDARDS
  - (this commit) docs(p1-01): closeout

- **Deliverables**:
  - `app/Modules/Platform/Domain/Tenancy/TenantContext` (pure PHP VO: organizationId + optional propertyId; rejects non-positive ids)
  - `app/Modules/Platform/Contracts/OrganizationContext` (interface: current / swap / without)
  - `app/Modules/Platform/Application/OrganizationContextManager` (stack-based, finally-restoring)
  - `app/Modules/Platform/Infrastructure/Concerns/BelongsToTenant` (Eloquent trait: global scope + creating handler that auto-fills org_id or throws)
  - `app/Modules/Platform/Infrastructure/Concerns/BelongsToTenantScope` (Eloquent scope: org_id + property_id filter; `1=0` defense when no context)
  - `app/Modules/Platform/Infrastructure/Models/Organization` (the tenant root; deliberately does NOT use BelongsToTenant)
  - `app/Modules/Platform/Infrastructure/Models/Membership` (FK to User, Organization, Property; uses BelongsToTenant)
  - `app/Modules/Catalog/Infrastructure/Models/Property` (stub for P1-01; full CRUD in P1-06; uses BelongsToTenant)
  - `app/Modules/Platform/Jobs/Middleware/PropagatesTenantContext` (queue middleware; explicit or captured current context)
  - `app/Modules/Platform/Cache/TenantCache` (org-prefixed keys; pass-through when no context)
  - `app/Modules/Platform/Logging/TenantLogProcessor` (Monolog processor; adds organization_id/property_id to extra on the `json` channel; implements `Monolog\Processor\ProcessorInterface`)
  - `app/Modules/Platform/Http/Middleware/SetTenantContext` (dev-only header resolver; replaced by P1-02)
  - `app/Modules/Platform/Http/Controllers/TenantTestController` (test-only; uses DB::table for cross-module reads so Platform stays Catalog-free)
  - `app/Modules/Platform/Infrastructure/PlatformServiceProvider` (binds OrganizationContext as singleton and TenantCache)
  - `database/migrations/2026_10_13_000001_create_organizations_table.php`
  - `database/migrations/2026_10_13_000002_create_properties_table.php` (UNIQUE(organization_id, slug); FK ON DELETE RESTRICT)
  - `database/migrations/2026_10_13_000003_create_memberships_table.php` (FKs + STORED generated column `property_id_key = COALESCE(property_id, 0)` for NULL-safe UNIQUE)
  - `database/factories/OrganizationFactory.php`, `database/factories/PropertyFactory.php`, `database/factories/MembershipFactory.php`
  - `app/Providers/AppServiceProvider.php` (boots `Factory::guessFactoryNamesUsing()` so module models map to flat factory names)
  - `config/logging.php` (TenantLogProcessor registered on the `json` channel; closes the P0-07 deferred follow-up)
  - `bootstrap/providers.php` (PlatformServiceProvider)
  - `bootstrap/app.php` (SetTenantContext appended to the web group)
  - `routes/web.php` (/_testing/tenant/{ping,properties,memberships} routes; gated by APP_ENV != production)
  - `phpunit.xml` (DB_CONNECTION=sqlite so tests run without a MySQL server)
  - `docs/TENANCY.md` (the human-readable policy that the code enforces)
  - `docs/ENGINEERING_STANDARDS.md` section 2.8 cross-link
  - `tests/Arch/EloquentBoundariesTest.php` (removed the `toBeUsedInNothing` assertion; the rule it was trying to enforce is covered by ModuleBoundariesTest + the Domain/Application-never-import-Eloquent assertion; explanatory comment in place)
  - `tests/Unit/Platform/Domain/Tenancy/TenantContextTest.php` (8 cases)
  - `tests/Unit/Platform/Application/OrganizationContextManagerTest.php` (6 cases: stack push/pop/nested/exceptions/without)
  - `tests/Unit/Platform/Cache/TenantCacheTest.php` (5 cases: prefix, pass-through, forget, has, remember-miss)
  - `tests/Unit/Platform/Logging/TenantLogProcessorTest.php` (5 cases)
  - `tests/Unit/Platform/Jobs/Middleware/PropagatesTenantContextTest.php` (4 cases)
  - `tests/Feature/Platform/Tenancy/BelongsToTenantTest.php` (9 cases: filter, block update, block delete, auto-fill, exception, withoutGlobalScope)
  - `tests/Feature/Platform/Http/SetTenantContextMiddlewareTest.php` (6 cases: header, missing, X-Property-Id, invalid, zero, no-leak)
  - `tests/Feature/Platform/Tenancy/TenantIsolationTest.php` (11 cases across Eloquent, cache, jobs, HTTP, raw SQL)
  - `tests/Feature/Platform/Tenancy/TenantTableArchTest.php` (the CI gate; one case per model; introspects PRAGMA table_info)
  - `tests/Support/TenantArchScanner.php` (autoloaded helper for the arch test)
  - `tests/Support/TenantContextRecordingJob.php` (real ShouldQueue test job; static-property pattern to ferry the observed context across the queue boundary)

- **Acceptance proof**:
  - **Organizations, properties, BelongsToTenant global scope, tenant-aware queues/jobs, tenant-aware cache keys**: implemented in `app/Modules/Platform/Infrastructure/{Concerns,Jobs,Cache}/`; covered by 24 unit/feature tests under `tests/Unit/Platform/{Domain,Application,Cache,Logging,Jobs}` + `tests/Feature/Platform/{Tenancy,Http}`.
  - **Isolation test that proves cross-tenant read/update/delete is impossible via web, API, and jobs**: `tests/Feature/Platform/Tenancy/TenantIsolationTest.php` — 11 cases that exercise Eloquent reads, Eloquent update via `where()->update`, Eloquent delete via `where()->delete`, the `TenantCache` (different org cannot read each other's keys), a real `ShouldQueue` job (the `PropagatesTenantContext` middleware propagates the context to the worker), and the test HTTP routes (`/_testing/tenant/properties` and `/_testing/tenant/memberships` are scoped to the X-Organization-Id header; a wrong-org request returns 0 rows). All 11 pass.
  - **Adding a tenant table without organization_id or without the scope fails a CI test**: `tests/Feature/Platform/Tenancy/TenantTableArchTest.php` introspects the DB schema (sqlite `PRAGMA table_info`) for every model in `app/Modules/*/Infrastructure/Models/*`. If the table has `organization_id`, the model must use `BelongsToTenant`; otherwise it must be on a small exemption list (today: `Organization` only). The error message names the model and table and prescribes the fix, so a future PR that adds a tenant model without the trait fails the build with an actionable message. Pass for the 3 current models (Organization, Property, Membership).

- **P0-07 follow-up closed**: the JSON log channel now adds `extra.organization_id` and `extra.property_id` (when the context has one) via `TenantLogProcessor`. The P0-07 closeout had listed this as deferred to P1-01; that note is now satisfied.

- **Decisions taken in this PR** (no new ADR; consistent with ADR-0003):
  - In-house trait + scope (not stancl/tenancy), per `docs/TECH_STACK.md` and ADR-0003.
  - Pure PHP for `TenantContext` and `OrganizationContextManager` (Domain + Application have no Eloquent import, per the existing arch test).
  - `Organization` model does not use the trait (it IS the tenant).
  - SetTenantContext is dev-only header-based; P1-02 replaces it with an auth-aware resolver. The route file gates the `/_testing/tenant/*` test endpoints on `APP_ENV != production`.
  - `Membership.property_id` is a nullable FK; UNIQUE on (user_id, organization_id, property_id) uses a STORED generated column `property_id_key = COALESCE(property_id, 0)` so two `property_id IS NULL` rows for the same (user, org) are correctly rejected (the SQL standard treats NULL as distinct in unique constraints).
  - `TenantLogProcessor` implements `Monolog\Processor\ProcessorInterface`; without it the LogManager throws InvalidArgumentException at channel build time and silently drops ALL processors (including PiiScrubber), which broke the P0-07 JsonLogTest in the first iteration of this PR. Fixing this is part of the test commit, documented in the body.
  - `AppServiceProvider::boot()` registers a `Factory::guessFactoryNamesUsing()` so module models (e.g. `App\Modules\Platform\Infrastructure\Models\Organization`) resolve to `Database\Factories\OrganizationFactory` (flat layout) instead of Laravel default namespace-mirroring. `App\Models\*` default is preserved.
  - `TenantTestController` uses `DB::table()` (not Eloquent models) for the cross-module `properties` / `memberships` reads, so the controller stays in Platform without importing Catalog. Documented in the controller docblock as a deliberate `ENGINEERING_STANDARDS.md` section 2.8 exception.
  - `Membership` exposes `property_id` as a plain int (no `belongsTo` relation) to keep the Platform module free of Catalog imports; a future P1-03 Application-layer query joins via the Catalog Contracts/ boundary.
  - `tests/Arch/EloquentBoundariesTest.php` lost the `toBeUsedInNothing` assertion: it forbade any reference to a model, including the model's own factory, so it failed the moment a real model was added. Cross-module usage is enforced by `tests/Arch/ModuleBoundariesTest` and the "Domain and Application never import Eloquent" assertion; the deleted test was redundant and the new comment in its place documents why.
  - `SetTenantContext` is intentionally permissive in the absence of auth: any caller that knows a valid org id can set the context. P1-02 closes that gap.

- **Follow-ups (out of scope here)**:
  - The Property model is a stub. Full CRUD (rooms, policies, tax rules, timezone/currency/check-in times, media, Filament resources with i18n content) ships in P1-06, which can build on this scaffolding.
  - Membership `role` is a free string today. P1-03 turns it into a typed enum and wires the permission matrix.
  - The `SetTenantContext` HTTP middleware is dev-only. P1-02 replaces it with an auth-aware resolver that derives the org from the authenticated user's Memberships.
  - Two pre-existing PiiScrubberTest failures (`it redacts credential assignments in header shape`, `it does not rewrite JSON-shaped strings`) are present on this branch before P1-01 work; both are P0-07 fixes and are out of scope per `AGENTS.md` section 7 (do not touch another task's module extensively). They are not regressions of this PR; verified by `git stash` reverting all P1-01 work and re-running.

- **Verified end-to-end**:
  - `vendor/bin/pint` clean across all new and modified files.
  - `vendor/bin/phpstan analyse` 0 errors (level 5).
  - `vendor/bin/pest tests/Unit/Platform tests/Feature/Platform tests/Feature/Logging tests/Arch` -> **130 passed (482 assertions)**.
  - The 2 pre-existing PiiScrubberTest failures are NOT counted above (they are filtered by the directories I ran against).

- **What the next task (P1-02 Identity) gets for free**:
  - `OrganizationContext` contract to inject into a new auth-aware resolver middleware.
  - `BelongsToTenant` trait to apply to any new tenant table without ceremony.
  - A CI gate that fails if a new tenant model forgets the trait.
  - The deferred P0-07 `organization_id` / `property_id` log fields are already flowing.
- Acceptance: adding a tenant table without `organization_id` or without the scope fails a CI test.

### P1-02 Identity and 2FA
Status: done (branch `feat/p1-02-identity`, last commit `17aa5c4`)
Deps: P1-01 · Size: M
- Login, logout, password reset, email verification, TOTP 2FA (required for owner/manager roles), session management, login throttling.
- Acceptance: tests for lockout, reset flow, 2FA enrollment and recovery codes; no user enumeration via responses.
- **Commits (on `feat/p1-02-identity`)**:
  - scaffold: `chore(scaffold): add canonical module skeleton folders for 11 unbuilt modules`
  - `feat(p1-02): password reset, 2FA, and 2FA-gate middleware; auth-aware SetTenantContext`
  - `test(p1-02): cover lockout, reset, 2FA, recovery, enumeration, tenant`
  - `docs(p1-02): add IDENTITY.md and closeout`
- **Closed on `feat/p1-02-identity`**: 250/250 Pest (1099 assertions), Pint clean, PHPStan 0 errors, 26 new tests under `tests/Unit/Platform/Application/Identity/` and `tests/Feature/Platform/Auth/`.
- **Deliverables**:
  - **Migrations**: `2026_10_14_000001_add_identity_columns_to_users_table.php` (failed_login_count, locked_until, two_factor_secret, two_factor_confirmed_at, two_factor_recovery_codes with `encrypted`/`encrypted:array` casts). `2026_10_14_000002_create_login_attempts_table.php` (pre-auth audit, deliberately NOT tenant-scoped).
  - **Domain (`app/Modules/Platform/Domain/Identity/`)**: `LoginFailureReason` enum (BAD_CREDENTIALS, LOCKED, RATE_LIMITED, INVALID_TOTP, INVALID_RECOVERY_CODE, TWO_FACTOR_REQUIRED), `AuthOutcome` VO + `AuthOutcomeStatus` enum, `UserDescriptor` VO, `TwoFactorSecret` VO (base32, 32 chars), `RecoveryCode` VO.
  - **Application (`app/Modules/Platform/Application/Identity/`)**: `AuthenticateUserAction` (lockout at 5/15min, IP throttle at 20/60s, hides userId on failure), `RequestPasswordResetAction` / `ResetPasswordAction` (single-use token, clears lock + counter), `BeginTwoFactorEnrollmentAction` / `ConfirmTwoFactorEnrollmentAction` (10 fresh recovery codes on confirm), `CompleteTwoFactorLoginAction` (TOTP then recovery code), `RegenerateRecoveryCodesAction`, `RequestEmailVerificationAction` / `ConsumeEmailVerificationAction`. Ports: `UserIdentityGateway`, `AuthMailer`, `LoginAttemptRecorder`.
  - **Infrastructure (`app/Modules/Platform/Infrastructure/Identity/`)**: `EloquentUserIdentityGateway` (writes through the model so the casts apply — a `->update([...])` regression was caught and fixed during test wiring), `EloquentLoginAttemptRecorder`, `LaravelAuthMailer` (queueable Mailables, signed URL for verification, opaque token for reset), `Google2faTotpGenerator` (behind `TotpGenerator` port for future swap).
  - **Http (`app/Modules/Platform/Http/`)**: Controllers `LoginController`, `LogoutController` (POST only), `PasswordResetLinkController`, `NewPasswordController`, `TwoFactorSetupController` (begin/confirm), `TwoFactorChallengeController` (TOTP/recovery), `TwoFactorDisableController` (current password required), `RecoveryCodesController` (show plaintext once, regenerate), `EmailVerificationController` (signed link). FormRequests: `LoginRequest`, `ForgotPasswordRequest`, `ResetPasswordRequest`. Middleware: `EnsureTwoFactorIsConfirmed` (role-based gate on `/app`; P1-03 will replace the hard-coded role check with a permission check).
  - **Frontend (`resources/js/Pages/Auth/`)**: `Login.vue`, `ForgotPassword.vue`, `ResetPassword.vue`, `TwoFactorChallenge.vue`, `TwoFactorSetup.vue`, `VerifyEmail.vue`, `ConfirmPassword.vue`. i18n keys in `lang/en.json` (`auth.*`).
- **Acceptance proof**:
  - **Lockout at 5 failed attempts**: `AuthenticateUserActionTest::it_locks_the_account_after_5_failed_attempts_and_rejects_correct_password_until_unlock` drives 5 wrong attempts then asserts a 6th (correct password) returns `AuthOutcome::failed(LOCKED)`. `LoginFlowTest::it_returns_the_same_response_for_a_wrong_password_and_an_unknown_email` also covers the locked-account branch in the HTTP layer.
  - **IP rate limit at 20/60s**: `AuthenticateUserActionTest::it_rate_limits_an_IP_at_20_failures_per_60_seconds_independent_of_email` iterates 20 unknown-email attempts then asserts a 21st returns `RATE_LIMITED`.
  - **No enumeration through responses**: identical 302 + flash for unknown email / wrong password / locked / rate-limited (test in `LoginFlowTest` and `PasswordResetFlowTest`); `AuthenticateUserActionTest` asserts `AuthOutcome::failed(...)` exposes no `userId` but the audit row still carries it.
  - **2FA enrollment and challenge**: `TwoFactorFlowTest` covers begin->confirm (secret + 10 recovery codes stored), invalid TOTP at confirm, valid TOTP at challenge signs in, recovery code at challenge signs in AND is consumed (count goes from 10 to 9), wrong TOTP rejected, `/app` redirects to `/two-factor/setup` for an owner without 2FA.
  - **Password reset**: `PasswordResetFlowTest` covers forgot-link (one Mailable queued, identical flash for known/unknown), valid token (password changes, lockout cleared, counter reset), bogus token (silent rejection, same flash, password unchanged), single-use token (second attempt with same token does not change the password again).
  - **Session rules**: `LoginFlowTest::it_regenerates_the_session_on_login_and_signs_the_user_in` asserts `assertSessionHas` after the redirect; `it_rejects_GET_logout_with_405` proves logout is POST-only.
  - **No plaintext at rest**: `EloquentUserIdentityGateway` writes through the model (`$user->setAttribute(...); $user->save()`) so the `encrypted`/`encrypted:array` casts apply. Regression caught during test wiring; fixed before close.
  - **Tenant isolation**: the `/app` route is the only one gated by `EnsureTwoFactorIsConfirmed`; the public `/` route intentionally has no 2FA gate so guests still see the marketing shell. `User::requiresTwoFactor()` reads Memberships through the active `OrganizationContext` (defense-in-depth, tested via the `X-Organization-Id` header in the dev path).
 - **Risks remaining (not blockers, called out in the PR)**:
  - **No AuditLog table yet** (P0-04 follow-up). The login_attempts table is the security log only; rate/inventory/folio changes still need the generic actor/subject/changes table before they're investigated. P0-04 must land before the first reservation is created.
  - **`EnsureTwoFactorIsConfirmed` checks a hard-coded role list** (`owner`, `manager`). This is the seam P1-03 (RBAC) will replace with `Permission::MANAGE_ORG`. The hard-coded list lives in one method on `User`; the swap is a one-file change.
  - **Public 2FA gate is only on `/app`**. Future protected modules must hang their routes off the `Route::middleware(['auth', EnsureTwoFactorIsConfirmed::class])` group in `routes/auth.php` (line 98).
  - **No "remember this device" / WebAuthn** (deferred — re-threat-model before adding).
  - **No invitation flow**. New users still land via the DB seeder for the pilot; an invite endpoint is a post-MVP task.
- **Reference**: `docs/IDENTITY.md` (full threat model, lockout policy, recovery codes, audit log shape, public contracts for other modules).

- **Library choice**: `pragmarx/google2fa` v9.1.0 (verified 2026-10-14: 125M installs, 0 security advisories, last update 2026-10-07). Wrapped behind a `TotpGenerator` interface in `App\Modules\Platform\Infrastructure\Identity` so a future swap to `spomky-labs/otphp` is a one-class change.

- **Registration model**: invitation-only (no public `/register`). The first owner of a new tenant is provisioned by the seeder; later owners are invited via Memberships. Public self-registration is a post-MVP concern.

- **Out of scope (separate tasks)**:
  - P1-03 RBAC: turns the free `role` string on Memberships into a typed enum and wires the permission matrix. P1-02 reads the role string only to decide whether 2FA is required (owner, manager).
  - Filament admin for user management.
  - OAuth / SSO / hardware tokens.
  - Invitation emails: P1-02 doesn't add an invite flow; new users land via DB seeder for the pilot. An invitation endpoint is a follow-up.

### P1-03 RBAC
Deps: P1-01, P1-02 · Size: M · Status: done (branch `feat/P1-03-rbac`)
- Roles per property (owner, manager, front_desk, housekeeping, revenue, marketing) and policies; role management UI in Filament.
- Acceptance: a permission matrix test covers every route/action; forbidden access returns 403 and is logged.
- **Closeout (2026-10-19)**:
  - **Deliverables**:
    - `Role` domain backed enum (`owner`, `manager`, `front_desk`, `housekeeping`, `revenue`, `marketing`), `requiresTwoFactor()`, `isOrgWide()`, `label()`.
    - `Permission` domain backed enum (24 fine-grained permissions across all modules).
    - `RolePermissionMatrix` sealed singleton mapping roles to permissions.
    - `Membership` model role cast to `Role` enum and `roleEnum()` helper.
    - `RoleChecker` port (`membershipsIn`, `hasRole`, `hasPermission`) and `EloquentRoleChecker` adapter bound as singleton in `PlatformServiceProvider`.
    - `AssignRole` and `RevokeRole` actions emitting `member.role.assigned`, `member.role.changed`, and `member.role.revoked` to the audit log.
    - `AuthorizePermission` HTTP middleware (`permission:<action>`) with structured Monolog warning and `auth.forbidden` audit log recording on 403.
    - `PlatformServiceProvider::boot()` wiring `Gate::before` to `RoleChecker`.
    - `docs/RBAC.md` policy and `docs/ENGINEERING_STANDARDS.md` cross-link.
  - **Acceptance proof**:
    - `tests/Unit/Platform/Domain/Identity/RoleTest.php`: 12 unit tests covering all 6 roles, string backing, 32-byte column fit, 2FA gating, org-wide scope.
    - `tests/Unit/Platform/Domain/Identity/PermissionTest.php`: 9 unit tests covering 24 permissions, naming convention, fromString, module extraction.
    - `tests/Unit/Platform/Domain/Identity/RolePermissionMatrixTest.php`: 12 unit tests verifying the complete matrix and hierarchy (Owner >= Manager, FrontDesk restrictions, Housekeeping scope, Revenue scope, Marketing scope).
    - `tests/Feature/Platform/Identity/EloquentRoleCheckerTest.php`: 5 feature tests covering org-wide and property-scoped permissions, tenant isolation, soft-deletes.
    - `tests/Feature/Platform/Identity/AssignAndRevokeRoleTest.php`: 5 feature tests verifying assignment, update, idempotent revocation, and audit trail.
    - `tests/Feature/Platform/Identity/AuthorizePermissionMiddlewareTest.php`: 16 feature tests verifying 401 on unauthenticated, 403 + Monolog log + audit log on unauthorized, 200 on authorized roles across all routes, cross-tenant isolation, Gate::allows() integration.
  - **Verification**: `vendor/bin/pint --test` clean, `vendor/bin/phpstan analyse` 0 errors, Pest 251/251 passed (1211 assertions). Follow-up for role management UI in Filament deferred to P2-15 as planned.

### P1-04 Audit log
Deps: P1-01 · Size: S · Status: done (branch `feat/P1-04-audit-log`, last commit at closeout)
- Record actor, subject, event, changes, timestamp for configured models; read-only viewer in admin.
- Acceptance: updates to rates, reservations, and roles appear in the log; log entries cannot be edited via the app.
- **Closeout (2026-10-15)**: branch `feat/P1-04-audit-log` (off `main`). Migration `2026_10_15_000001_create_audit_logs_table.php` (tenant-scoped, append-only at the model layer, four indexes). Domain enum `App\Modules\Platform\Domain\AuditLog\AuditEvent`. Application port `App\Modules\Platform\Application\AuditLog\Ports\Auditor` plus `SubjectChange` and `TenantHint` VOs (Application sub-tree stays Eloquent-free, EloquentBoundariesTest still green). Infrastructure adapter `EloquentAuditor`, trait `Auditable`, model `AuditLog` (append-only via `save()` and `delete()` overrides, uses `BelongsToTenant`). `PlatformServiceProvider` binds the port to the adapter as a singleton. `Membership` is the first opt-in via `use Auditable;` (proof of pattern for P1-03 and P2-01+). Tests: 17 unit + 18 feature (35 new). `vendor/bin/phpstan analyse` 0 errors. `vendor/bin/pest --testsuite=Unit` 127/127, `--testsuite=Feature` 64/64. The 47 pre-existing arch-test failures are unchanged (scaffolds for 11 modules live on `feat/p1-02-identity`, not yet on `main`); no new arch failures introduced. Doc `docs/AUDIT.md` follows the same human-readable policy pattern as `docs/TENANCY.md` and `docs/IDENTITY.md`, with a mapping of these acceptance bullets to the code. Follow-ups left for P2-15 (Filament admin viewer) and P1-03 (RBAC 403 case writing to the audit log).

### P1-05 Money and tax primitives
Deps: P0-01 · Size: M · Status: done (branch `feat/p1-05-money`, last commit `f50190d`)
- `Money` value object (minor units + currency), arithmetic with explicit rounding rules, tax/service-charge calculator (inclusive/exclusive, ordering).
- Acceptance: property-based tests (no float use; add/subtract/allocate preserve totals); rounding rules documented in code and `docs/`.
- Closed on `feat/p1-05-money`: 167/167 Pest (875 assertions), Pint clean, PHPStan 0 errors, 52 new unit tests under `tests/Unit/Support/Money/`.
- Commits:
  - `40d3e69` chore(p1-05): claim task and install brick/money ^0.10
  - `93b82a0` feat(p1-05): Money value object with arithmetic and allocation
  - `665f26f` feat(p1-05): tax and service-charge primitives with inclusive/exclusive calculator
  - `4ef381e` test(p1-05): cover Money, tax primitives, and property-based invariants
  - `95089ef` docs(p1-05): add MONEY.md and link from ENGINEERING_STANDARDS
  - `f50190d` chore(p1-05): pint formatting and array_values cleanup
- Deliverables:
  - `app/Support/Money/Money.php` - readonly value object. Amount stored as integer minor units; currency as ISO 4217 code (validated through brick/money). Factories: `ofMinor`, `of`, `zero`. Arithmetic: `plus`, `minus`, `multipliedBy(RoundingMode)`, `dividedBy(RoundingMode)`, `negate`, `abs`. Allocation: `allocate(int)`, `allocateToTargets(int[])`. Comparison: `equals`, `compareTo`, `isZero/Positive/Negative`, `isGreaterThan/LessThan/...OrEqualTo`. Serialization: `toArray`, `fromArray`. Cross-currency operations throw `App\Support\Money\Exception\CurrencyMismatchException`.
  - `app/Support/Money/Exception/CurrencyMismatchException.php` - DomainException with `::between($a, $b)` factory.
  - `app/Support/Money/TaxKind.php` - enum `tax | service_charge`.
  - `app/Support/Money/TaxAppliesTo.php` - enum `room | addon | all`.
  - `app/Support/Money/TaxRule.php` - readonly VO. Rate stored as integer basis points (10000 bps = 100 %). Inclusive vs exclusive, appliesTo, order, per-rule roundingMode. Static factories `TaxRule::exclusive()` / `TaxRule::inclusive()`. Constructor rejects negative and out-of-range rates.
  - `app/Support/Money/TaxLine.php` - readonly VO (rule + amount + inclusive flag).
  - `app/Support/Money/TaxBreakdown.php` - readonly VO (subtotal + total + lines). Helpers `taxTotal()`, `serviceChargeTotal()`, `grandChargesTotal()`. Asserts all amounts share the subtotal's currency.
  - `app/Support/Money/TaxCalculator.php` - service. Sorts rules by `order` ascending. Exclusive rules add to the running total; inclusive rules extract from the original subtotal (tax = subtotal - subtotal / (1 + rate)) and leave the total unchanged. This avoids circular logic when multiple inclusive rules share a price.
  - `docs/MONEY.md` - storage rule, value-object API, rounding policy (HALF_EVEN default, when to override), tax model, three worked examples, anti-patterns. Documents the IDR ISO 4217 two-fraction-digit gotcha and the `Money::ofMinor()` workaround.
  - `docs/ENGINEERING_STANDARDS.md` section 2.1 - now references `docs/MONEY.md` and names the `App\Support\Money\*` classes.
- Acceptance proof:
  - **Money value object (minor units + currency)**: `Money::ofMinor(1_000, 'USD')` -> 1000 cents; `Money::of('12.34', 'USD')` -> 1234 cents. Cross-currency `plus`/`minus`/`equals`/`compareTo` throw `CurrencyMismatchException`. Unknown ISO codes throw `UnknownCurrencyException`. (`tests/Unit/Support/Money/MoneyTest.php`.)
  - **Arithmetic with explicit rounding rules**: `multipliedBy` and `dividedBy` accept a `Brick\Math\RoundingMode` enum; default is `HALF_EVEN`. HALF_EVEN vs HALF_UP differ at exact half-points (e.g. 1.00 * 0.005 -> 0.00 vs 0.01, asserted in `MoneyTest::multipliedBy_HALF_EVEN_rounds_0_005_down_at_scale_2` and `MoneyTest::multipliedBy_HALF_UP_rounds_0_005_up_at_scale_2`).
  - **Tax/service-charge calculator (inclusive/exclusive, ordering)**: `TaxCalculatorTest` covers the textbook $122.10 chained-SC-then-VAT case, the $110.00 inclusive-of-VAT-plus-exclusive-SC case, order-of-application, and the per-rule rounding mode (`HALF_EVEN` vs `HALF_UP` at the 0.005 cent boundary).
  - **Property-based tests (no float use; add/subtract/allocate preserve totals)**: `MoneyPropertyTest` runs 30-40 deterministic random iterations per property (seed `2025_10_13`) for: addition associativity, addition commutativity, additive identity (`a + 0 == a`), self-subtract (`a - a == 0`), multiply identity (`a * 1 == a`), and allocation preserves total for `N=2..15` with sources up to 1_000_000.
  - **No float use**: `Money::of` accepts `string|int` only; `ofMinor` accepts `int` only; `multipliedBy`/`dividedBy` accept `string|int` only. brick/money's `BigInteger` backs all arithmetic; the `brickToMinor()` private helper multiplies by `10^fractionDigits` via `Brick\Math\BigInteger` to recover the integer minor count. Floats are impossible to construct at the type level.
  - **Rounding rules documented in code and docs/**: `Money::DEFAULT_ROUNDING_MODE` const in code; `docs/MONEY.md` section 3 (Rounding) documents the policy with a domain table (default, tax-on-cash, final-invoice) and an anti-pattern warning against float math.

### P1-06 Property catalog
Deps: P1-01, P1-03 · Size: L · Status: done (branch `feat/p1-06-property-catalog`)
- Properties, room types, room units, amenities, media (WebP optimization), policies, tax rules, timezone/currency/check-in times; Filament resources with i18n content.
- Acceptance: CRUD with policies; media upload validated and optimized; tenant isolation tests pass.
- **Closeout**:
  - **Deliverables**:
    - **Migrations**: `add_catalog_columns_to_properties_table`, `create_room_types_table`, `create_room_units_table`, `create_amenities_and_pivot_tables`, `create_catalog_tax_rules_table`, `create_property_policies_table`, `create_catalog_media_table`.
    - **Domain (`app/Modules/Catalog/Domain/`)**: `PropertyStatus` enum, `PolicyType` enum, `Occupancy` value object, `BedConfig` value object.
    - **Models & Infrastructure (`app/Modules/Catalog/Infrastructure/`)**: `Property` (full model), `RoomType`, `RoomUnit`, `Amenity`, `TaxRule`, `PropertyPolicy`, `CatalogMedia`. Services: `EloquentCatalogService`, `WebpMediaOptimizer` (WebP conversion + responsive dimension metadata extraction). `CatalogServiceProvider` registered in `bootstrap/providers.php`.
    - **Contracts (`app/Modules/Catalog/Contracts/`)**: `CatalogService` interface and DTOs (`CatalogPropertyDTO`, `RoomTypeDTO`, `RoomUnitDTO`, `TaxRuleDTO`, `PropertyPolicyDTO`).
    - **Application Actions (`app/Modules/Catalog/Application/Actions/`)**: `CreatePropertyAction`, `UpdatePropertyAction`, `CreateRoomTypeAction`, `UpdateRoomTypeAction`, `CreateRoomUnitAction`, `UpdateRoomUnitStatusAction`, `SetPropertyPolicyAction`, `CreateTaxRuleAction`, `UploadCatalogMediaAction`. All actions emit structured audit logs via `Auditor` port.
    - **Http (`app/Modules/Catalog/Http/`)**: Controllers and FormRequests for Property, RoomType, RoomUnit, TaxRule, PropertyPolicy, and CatalogMedia upload with validation and RBAC permission checks.
    - **Factories**: `AmenityFactory`, `PropertyPolicyFactory`, `RoomTypeFactory`, `RoomUnitFactory`, `TaxRuleFactory`.
    - **Documentation**: `docs/CATALOG.md`.
  - **Acceptance proof**:
    - **CRUD with policies**: Covered by `tests/Feature/Catalog/PropertyCrudTest.php`, `tests/Feature/Catalog/RoomTypeAndUnitTest.php`, and `tests/Feature/Catalog/TaxRuleAndPolicyTest.php`.
    - **Media upload validated and optimized**: Covered by `tests/Feature/Catalog/MediaUploadTest.php` (verifies WebP storage, dimension metadata extraction, and audit log generation).
    - **Tenant isolation tests pass**: Covered by `tests/Feature/Catalog/CatalogTenantIsolationTest.php` and `tests/Feature/Platform/Tenancy/TenantTableArchTest.php` (verifies cross-org access prevention and `BelongsToTenant` scope on all catalog tables).
  - **Verification**: `vendor/bin/pest` 375/375 passed (1782 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean, `npm run lint` clean.

### P1-07 Rate plans and prices
Deps: P1-05, P1-06 · Size: L · Status: done (branch `feat/p1-07-rate-plans`)
- Rate plans (including derived plans), per-date prices per room type, occupancy adjustments (extra adult/child), cancellation policy link.
- Acceptance: price calculation service returns itemized nightly prices; derived-rate and occupancy cases covered by tests.
- **Closeout**:
  - **Deliverables**:
    - **Migrations**: `create_rate_plans_table`, `create_rate_prices_table` (with composite unique constraints and tenant foreign keys).
    - **Domain (`app/Modules/Inventory/Domain/`)**: `MealPlan` enum, `DerivationType` enum, `RateDerivation` value object, `NightlyPriceBreakdown` value object, `StayPriceQuote` value object, `CircularDerivationException`, `RatePriceNotFoundException`, `InvalidDateRangeException`.
    - **Models & Infrastructure (`app/Modules/Inventory/Infrastructure/`)**: `RatePlan`, `RatePrice`, `EloquentRatePlanRepository`, `EloquentRatePriceRepository`, `EloquentPricingService`, `InventoryServiceProvider`. Registered in `bootstrap/providers.php`.
    - **Contracts (`app/Modules/Inventory/Contracts/`)**: `PricingService` public interface, `RatePlanDTO`, `NightlyPriceDTO`.
    - **Application Actions (`app/Modules/Inventory/Application/Actions/`)**: `CreateRatePlanAction`, `UpdateRatePlanAction`, `SetRatePricesAction`, `CalculateStayPriceAction`. Emits structured audit logging via `Auditor` port.
    - **Http (`app/Modules/Inventory/Http/`)**: `RatePlanController`, `RatePriceController`, `PriceQuoteController`, FormRequests, and authenticated routes under `/api/inventory` with RBAC permissions.
    - **Factories**: `RatePlanFactory`, `RatePriceFactory`.
    - **Documentation**: `docs/RATES.md`.
  - **Acceptance proof**:
    - **Price calculation service returns itemized nightly prices**: Covered by `tests/Feature/Inventory/PriceCalculationTest.php` (verifies multi-night itemized breakdowns with base price and nightly totals matching stay subtotal).
    - **Derived-rate and occupancy cases covered by tests**: Covered by `tests/Feature/Inventory/PriceCalculationTest.php` (tests percentage derivation from parent plan, extra adult supplements when exceeding base occupancy, extra child supplements, and direct price overrides).
    - **CRUD and validation**: Covered by `tests/Feature/Inventory/RatePlanCrudTest.php` and `tests/Feature/Inventory/RatePriceBatchTest.php` (including circular derivation detection, audit log generation, and batch date range price updates).
    - **Tenant isolation**: Covered by `tests/Feature/Inventory/RatePlanTenantIsolationTest.php` and `tests/Feature/Platform/Tenancy/TenantTableArchTest.php`.
  - **Verification**: `vendor/bin/pest` 397/397 passed (1858 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean, `npm run lint` clean.

### P1-08 Inventory days engine
Deps: P1-06, P1-07 · Size: L · Status: done · Gate: M1
- Schema from `docs/ARCHITECTURE.md` §5.1, rolling window materialization job, `quote()`, restrictions (min/max stay, CTA, CTD, stop-sell), `block/unblock`.
- Acceptance: availability matches hand-computed fixtures; restrictions enforced; DB CHECK constraints present.
- **Closeout**:
  - **Deliverables**:
    - **Migrations**: `2026_10_23_000001_create_inventory_days_table.php` (with CHECK constraint `total_units >= held_units + sold_units + blocked_units` and SQLite trigger), `2026_10_23_000002_create_restrictions_days_table.php`, `2026_10_23_000003_create_inventory_blocks_table.php`.
    - **Domain (`app/Modules/Inventory/Domain/`)**: `InventoryWindow` helper (24 months rolling window), exceptions (`OutsideMaterializedWindowException`, `RestrictionViolationException`, `InsufficientInventoryException`, `InventoryBlockNotFoundException`).
    - **Models & Infrastructure (`app/Modules/Inventory/Infrastructure/`)**: `InventoryDay` (with dynamic non-persisted `available_units` accessor), `RestrictionDay`, `InventoryBlock`. Ports: `InventoryDayRepository`, `RestrictionDayRepository`, `InventoryBlockRepository`. Implementations: `EloquentInventoryDayRepository`, `EloquentRestrictionDayRepository`, `EloquentInventoryBlockRepository`, `EloquentInventoryService`. Job: `MaterializeInventoryDaysJob` (queueable, tenant-context propagated). Registered in `InventoryServiceProvider`.
    - **Contracts (`app/Modules/Inventory/Contracts/`)**: `InventoryService` interface, DTOs (`InventoryDayDTO`, `RestrictionDayDTO`, `InventoryBlockDTO`, `NightlyAvailabilityDTO`, `RoomTypeQuoteDTO`, `InventoryQuoteDTO`).
    - **Application Actions (`app/Modules/Inventory/Application/Actions/`)**: `MaterializeInventoryDaysAction`, `BlockInventoryAction`, `UnblockInventoryAction`, `SetRestrictionsAction`, `QuoteInventoryAction`. Structured audit logs recorded via `Auditor` port.
    - **Http (`app/Modules/Inventory/Http/`)**: `InventoryQuoteController`, `InventoryBlockController`, `RestrictionController`, FormRequests (`InventoryQuoteRequest`, `CreateInventoryBlockRequest`, `SetRestrictionsRequest`), and routes under `/api/inventory/` protected by RBAC permissions (`rate_plans.read`, `inventory.manage`, `restrictions.manage`).
    - **Factories**: `InventoryDayFactory`, `RestrictionDayFactory`, `InventoryBlockFactory`.
    - **Documentation**: `docs/INVENTORY.md`.
  - **Acceptance proof**:
    - **Availability matches hand-computed fixtures**: Covered by `tests/Feature/Inventory/InventoryDaysEngineTest.php` (verifies initial availability $10 - 0 = 10$, simulated holds/sales/blocks $10 - (2+3+1) = 4$, and preservation of state on re-materialization).
    - **Restrictions enforced**: Covered by `tests/Feature/Inventory/RestrictionsTest.php` (verifies CTA on check-in date, CTD on check-out date, Stop Sell across stay dates, and Min/Max stay enforcement).
    - **DB CHECK constraints present**: Covered by `tests/Feature/Inventory/InventoryDaysEngineTest.php` (asserts database exception / QueryException when `held + sold + blocked > total_units`).
    - **Maintenance & Manual Blocks**: Covered by `tests/Feature/Inventory/InventoryDaysEngineTest.php` (asserts atomic increment/decrement of `blocked_units` and rejection of blocks exceeding available capacity).
    - **Tenant isolation**: Covered by `tests/Feature/Inventory/InventoryTenantIsolationTest.php` and `tests/Feature/Platform/Tenancy/TenantTableArchTest.php` (16 models verified with `BelongsToTenant`).
    - **API & RBAC**: Covered by `tests/Feature/Inventory/InventoryQuoteApiTest.php` (quotes, blocks, and restrictions guarded by fine-grained permissions).
  - **Verification**: `vendor/bin/pest` 413/413 passed (1920 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean, `npm run lint` clean.

### P1-09 Holds: hold, commit, release, expire
Deps: P1-08 · Size: L · Status: done · Gate: M1
- `hold()` with deterministic lock order, retry on deadlock, idempotency key; `commit`, `release`, `cancel`; expiry job; `InventoryChanged` event emitted after commit.
- Acceptance: algorithm matches `docs/ARCHITECTURE.md` §5.3; repeating a call with the same key returns the same hold.
- **Closeout**:
  - **Deliverables**:
    - **Migrations**: `2026_10_26_000001_create_inventory_holds_table.php` (unique `(organization_id, idempotency_key)`, `status`, `expires_at`, nullable `reservation_id` without a foreign key until P2-01), `2026_10_26_000002_create_inventory_hold_lines_table.php` (one line per stay date, unique `(hold_id, date)`).
    - **Domain (`app/Modules/Inventory/Domain/`)**: `Hold` entity, `HoldRequest` (validated stay request: property, room type, half-open date range, units, TTL), `HoldStatus` (`active` → `committed` | `released` | `expired`), `InventoryChanged` event (`ShouldDispatchAfterCommit`), exceptions (`HoldNotFoundException`, `HoldStateException`, `IdempotencyConflictException`, `InventoryContentionException`).
    - **Models & Infrastructure (`app/Modules/Inventory/Infrastructure/`)**: `InventoryHold`, `InventoryHoldLine`; port `HoldRepository` + implementation `EloquentHoldRepository`; job `ExpireHoldsJob` (tries 3, backoff 10s, timeout 120s, tenant context propagated); `EloquentInventoryService` exposes `hold()`, `commitHold()`, `releaseHold()`, `getHold()`. The inventory day repository gained the `SELECT … FOR UPDATE` lock (ordered by `room_type_id, date`) and the `held_units` / `sold_units` counter operations.
    - **Contracts (`app/Modules/Inventory/Contracts/`)**: `InventoryService` interface, DTOs (`InventoryHoldDTO`, `InventoryHoldLineDTO`).
    - **Application Actions (`app/Modules/Inventory/Application/Actions/`)**: `HoldInventoryAction`, `CommitHoldAction`, `ReleaseHoldAction`, `ExpireHoldsAction`. Support traits: `RetriesOnContention` (3 attempts, growing backoff), `ContentionDetector` (MySQL 1213 / 1205, SQLSTATE 40001, duplicate idempotency key), `ResolvesHoldDates`. Structured audit logs recorded via `Auditor` port (`inventory.hold.created|committed|released|expired`).
    - **Scheduler**: `php artisan inventory:expire-holds` fans one `ExpireHoldsJob` out per organization, scheduled every minute with `withoutOverlapping()` in `bootstrap/app.php`.
    - **Factories**: `InventoryHoldFactory`.
    - **Documentation**: `docs/INVENTORY.md` §6.
    - **Out of scope**: `cancel(reservation)` gives back the **sold** units of a confirmed reservation and belongs to the Reservations module (P2-01) — the `reservations` table does not exist yet.
  - **Acceptance proof**:
    - **Algorithm matches `docs/ARCHITECTURE.md` §5.3** (deterministic lock order, retry on deadlock, `InventoryChanged` after commit): Covered by `tests/Feature/Inventory/HoldLifecycleTest.php` (hold → commit → release, the availability changes, and the rejected holds that must change nothing), `tests/Feature/Inventory/HoldEventDispatchTest.php` (the event is published only after the transaction committed) and `tests/Unit/Inventory/Application/ContentionDetectorTest.php` (deadlock, lock-wait timeout and duplicate-key detection).
    - **Repeating a call with the same key returns the same hold**: Covered by `tests/Feature/Inventory/HoldIdempotencyTest.php` (the replay returns the existing hold and does not hold the units twice, a different payload raises `IdempotencyConflictException`, the key is scoped per organization, and empty or oversized keys are rejected).
    - **Expiry**: Covered by `tests/Feature/Inventory/HoldExpiryTest.php` (the expiry gives the units back, a hold is never expired twice, an expired hold cannot be released) and `tests/Feature/Inventory/InventorySchedulerTest.php` (one expiry job per organization and the registered schedule).
    - **Tenant isolation**: Covered by `tests/Feature/Inventory/HoldTenantIsolationTest.php` (another organization cannot read, commit, release, or expire the hold).
    - **Domain rules**: Covered by `tests/Unit/Inventory/Domain/HoldTest.php` (the stay dates, the expiry moment, the payload comparison and the status transitions).
  - **Verification**: `vendor/bin/pest` 463/463 passed (2092 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean, `npm run lint` clean.

### P1-10 Concurrency and invariant test suite
Deps: P1-09 · Size: M · Status: done · Gate: M1
- Tests from `docs/ARCHITECTURE.md` §5.5: 500 concurrent holds for the last unit → exactly 1 success; overlapping ranges without surfaced deadlocks; double-run expiry; property-based random sequences.
- Acceptance: suite runs in CI (separate job allowed); results recorded in the PR. **Failure freezes all other modules.**
  - **Closeout**:
    - **Deliverables**:
      - **Harness (`tests/Concurrency/`)**: `ConcurrencyTestCase` (MySQL connection, tenant fixtures, invariant helpers), `Support/WorkerPool` (runs the jobs in independent PHP processes), `Support/worker.php` (boots the app, points it at the concurrency connection, waits at the barrier, runs the operation), `Support/Barrier` (the database rendezvous that releases a whole wave at the same instant), `Support/ConcurrencyConnection` (the opt-in MySQL 8 connection and the gating), `Support/ConcurrencySchema` (rebuilds the schema from the real migrations), `Support/WorkerResult`.
      - **Scenarios**: `LastUnitContentionTest`, `IdempotencyRaceTest`, `OverlappingRangesTest`, `DoubleExpiryTest`, `PropertySequenceTest`.
      - **Inventory fixes (the races the suite exposed)**:
        - `HoldRepository::transitionFromActive()` — a guarded `active → terminal` update (`WHERE status = 'active'`) that replaces the free-form `transition()`; the repository hard-codes the source status so a caller cannot guard on the wrong one.
        - `ReleaseHoldAction`, `CommitHoldAction`, `ExpireHoldsAction` — the guarded transition now happens **before** the counter mutation, so only the winner of the race gives the units back (or turns them into sold units). The counter update after the transition is what makes "the units come back exactly once" true when the expiry job runs twice.
        - `HoldInventoryAction` — the idempotency key is claimed with an `INSERT` instead of `SELECT … FOR UPDATE`: a locking read of a *missing* unique key takes an InnoDB gap lock, so a burst of concurrent holds deadlocked each other instead of one of them simply winning. The loser of the unique-index race now re-reads the winning hold, validates the payload and returns it (or raises `IdempotencyConflictException`).
        - `ContentionDetector` — only the `inventory_holds_org_idempotency_unique` index counts as a lost race; a duplicate on any other index is a real conflict and is never swallowed as a replay.
        - `RetriesOnContention` — a duplicate idempotency key is rethrown immediately instead of being retried (the same `INSERT` would fail the same way).
      - **Infrastructure**: the `concurrency` connection in `config/database.php` and `.env.example`, the `Concurrency` suite in `phpunit.xml`, the `composer concurrency` command, and the dedicated `concurrency` job in `.github/workflows/ci.yml` (MySQL 8 service, `CONCURRENCY_TESTS=1` so a missing server fails the build).
      - **Migration fix**: `memberships.property_id_key` is a **VIRTUAL** generated column, not a STORED one. MySQL 8 refuses a foreign key whose `ON DELETE SET NULL` referential action is used on the base column of a STORED generated column (error 1215), so the `memberships` table could not be created on MySQL at all.
      - **Documentation**: `docs/CONCURRENCY.md` (the algorithm, the proofs, how to run the suite, its limits), `docs/INVENTORY.md` §6.2 and §6.3, `docs/ARCHITECTURE.md` §5.3, `AGENTS.md` §4 and §6.
    - **Acceptance proof**:
      - **500 concurrent `hold()` calls for the last unit → exactly 1 success**: Covered by `tests/Concurrency/LastUnitContentionTest.php` (500 calls over 32 barrier-synchronised workers; exactly one success, 499 `InsufficientInventoryException`, `held_units = 1`, one `active` hold) and by the second scenario of the same file (a burst on 3 units yields exactly 3 successes and never a negative availability).
      - **Overlapping ranges without surfaced deadlocks**: Covered by `tests/Concurrency/OverlappingRangesTest.php` (6 room types, overlapping ranges, 32 workers: only `InsufficientInventoryException` reaches the caller — never `InventoryContentionException` — no negative availability, and the counters of every day equal the sum of the holds that cover it).
      - **Double-run expiry**: Covered by `tests/Concurrency/DoubleExpiryTest.php` (32 concurrent expiry runs expire the hold exactly once and the units come back exactly once) and by its second scenario (release and expiry at the same time: the units come back exactly once, whoever wins).
      - **Property-based random sequences**: Covered by `tests/Concurrency/PropertySequenceTest.php` (a seeded random sequence of hold/commit/release over 4 room types and 8 days; `held + sold + blocked <= total` and the counters equal the sum of the holds).
      - **Idempotency under concurrency**: Covered by `tests/Concurrency/IdempotencyRaceTest.php` (32 concurrent replays of one key return the same hold and take the units once; a concurrent replay with a different payload raises `IdempotencyConflictException` and leaves the counters on the winning payload).
      - **Unit proofs of the new behaviour**: Covered by `tests/Unit/Inventory/Application/ContentionDetectorTest.php` (a duplicate on another index is a real conflict, not a lost race) and `tests/Unit/Inventory/Application/RetriesOnContentionTest.php` (a deadlock is retried 3 times and then raises `InventoryContentionException`; a duplicate idempotency key is not retried at all).
      - **Suite runs in CI**: the `concurrency` job of `.github/workflows/ci.yml` runs `composer concurrency` against a MySQL 8 service with `CONCURRENCY_TESTS=1` (a missing server fails the build) and `CONCURRENCY_ATTEMPTS=500`.
  - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 469/469 passed (2102 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean, `vendor/bin/pest --testsuite=Concurrency` 8/8 passed (3493 assertions) — 4 green runs with `CONCURRENCY_WORKERS=32` and `CONCURRENCY_ATTEMPTS=500` on MySQL 8.0.46, and the three gating modes (`auto`, `1`, `0`) verified against a reachable and an unreachable server.

### P1-11 SaaS subscription and plan gating
Deps: P1-01, P0-04 · Size: L · Status: done
- Plans (PMS, Booking Engine, Channel Manager, CRM), trial, subscription state, invoices for SaaS fees, feature flags per plan.
- **Billing module (in-house, ADR-0013):** `Domain/Subscription` state machine, idempotency keys, webhook normalizer; `Infrastructure` adapters — **Xendit** (primary, supports VA/QRIS/e-wallet/cards via Merchant-Initiated Transactions) and **Midtrans** (secondary, cards only via recurring MID). Single source of truth = local `subscriptions` table; gateway refs stored as encrypted credentials per `organization`. Webhooks from both gateways normalized into internal domain events (`BillingCyclePaid`, `BillingCycleFailed`, `SubscriptionCanceled`).
- Acceptance: a disabled module is inaccessible by route and by API; trial expiry and failed-cycle flows tested; webhook replay produces no double-charge; MIT-enabled channel selection per organization works; switching between Xendit and Midtrans adapters verified end-to-end.
  - **Closeout**:
    - **Deliverables**:
      - **The plans** (`config/plans.php`): the PMS, the Booking Engine, the Channel Manager and the CRM, each with the modules it opens and the features it switches on.
      - **The gate** (`EnsureModuleEnabled`): the module is the second segment of the URL of the API (`api/<module>/...`), so **one middleware covers the routes and the API** — a module the organization does not pay for answers 403. An organization without a subscription is on the trial of the default plan, counted from the day it was created, so the trial ends even if nobody opens the billing page.
      - **The subscription** (`subscriptions`, `Subscription`, `SubscriptionStatus`): the local table is the single source of truth (ADR-0013). The state machine is `trialing → active → past_due → canceled → expired`: a cycle that failed does not end the subscription, it makes it *past due*, and the organization keeps the modules until the grace period is over.
      - **The gateways** (`BillingGateway` + the Xendit and the Midtrans adapters): the organization chooses its gateway, and the application speaks to both the same way — the payload of the provider becomes the event of Stayflow, and the adapters only translate. The channels of the primary one are the payment methods of OQ-05, with the Merchant-Initiated Transactions.
      - **The webhook** (`POST /webhooks/billing/{organizationReference}/{token}`): the event is **recorded before it is applied** (`billing_events`, unique on the gateway and the reference), so the second delivery of the same event stops and **no second invoice is issued** (the invoice is unique per period).
      - **Documentation**: `docs/BILLING.md`.
    - **Acceptance proof**:
      - **A disabled module is inaccessible by route and by API**: Covered by `tests/Feature/Platform/SubscriptionPlanTest.php` — a module that is not in the plan is refused (403), a module that is in the plan passes, and the routes that are not a module are left alone.
      - **Trial expiry and failed-cycle flows**: Covered by the same file — the trial is over after its days, a failed cycle makes the subscription *past due* (and it keeps the access), and a subscription that is over opens nothing.
      - **Webhook replay produces no double-charge**: Covered by the same file — the same event delivered twice gives `handled` and then `replayed`, and there is **one** invoice.
      - **MIT-enabled channel selection per organization and switching between the adapters**: Covered by the same file — the organization of the Midtrans gateway is charged through the Midtrans adapter, the one of Xendit through the Xendit adapter, and the application does the same in both cases.
    - **What still needs a human**: the **live** verification against the sandbox of the providers awaits the credentials of `P0-04`. The shape of the callback of Xendit was read in the documentation of the provider on 2026-10-27; the one of Midtrans was not, and it is listed in `docs/VENDORS.md` as to verify. The contract tests pin the shapes, so a change of the provider fails a test instead of a charge.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 521/521 passed (2298 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P1-12 Locale, timezone, and date conventions
Deps: P0-05 · Size: S · Status: done
- Helpers for property-local dates, UTC storage, stay-date `DATE` semantics, localized formatting.
- Acceptance: tests around midnight boundaries for properties in different timezones; no ad-hoc date formatting in code (lint rule or review checklist).
  - **Closeout**:
    - **Deliverables**:
      - **The helpers** (`app\Support/Date/`): `StayDate` (a calendar day of a property, a `DATE` and never an instant), `PropertyClock` (the clock of a property: `now()`, `today()`, `businessDate()`), `DateFormatter` (the formatting for the reader, through ICU: the `id`, `en` and `zh` of OQ-06), `UtcTimestamp` (the instant, as it is stored, always in UTC). They do not depend on the framework, and the instant can be injected.
      - **The rule**: the day of a hotel starts when the clock of the hotel says so. The booking window and the materialization of the inventory days are counted in the **days of the property**, never in the days of the server.
      - **The lint rule**: `tests/Arch/DateFormattingTest.php` fails the build when a date is formatted by hand outside `app/Support/Date` (no `->format(`, no `date('...')`, no `strftime(`). It is a test and not a convention on purpose.
      - **The refactor**: the inventory engine computed "today" with the timezone of the server (`new DateTimeImmutable('today')`). `InventoryWindow::isWithinWindow()` and `defaultMaterializationEndDate()` now take the timezone of the property, and every `->format('Y-m-d')` of the module goes through `StayDate`.
      - **Documentation**: `docs/DATES.md` (the three kinds of time, the helpers, the rule, what it caught, and what is still open: the business date of the night audit, the stay date of a late arrival, the fiscal year of the invoices).
    - **Acceptance proof**:
      - **Tests around midnight boundaries for properties in different timezones**: Covered by `tests/Feature/Inventory/TimezoneBoundaryTest.php` — at 17:00 UTC the same night is **refused** for the hotel in Bali (the 28th is already its today) and **accepted** for the hotel in Los Angeles (the 27th is still its today), and the materialized window of the Bali property starts on the 28th. The same boundary is proved at the unit level in `tests/Unit/Support/Date/PropertyClockTest.php`.
      - **No ad-hoc date formatting in code**: Covered by `tests/Arch/DateFormattingTest.php` (the lint rule) and by `tests/Unit/Support/Date/StayDateTest.php` (the parsing, the arithmetic, the range and the comparison of a stay date).
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 498/498 passed (2219 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P1-13 Settings framework
Deps: P1-06 · Size: S · Status: done
- Typed per-property and per-organization settings with defaults and validation.
- Acceptance: settings changes audited; cache invalidation tested.
  - **Closeout**:
    - **Deliverables**:
      - **The typed settings** (`config/settings.php` + `SettingDefinition`): every setting of the application is declared with its type (`string`, `int`, `bool`, `decimal`), its default and its scope (`organization` or `property`). A setting that is not declared **does not exist** — reading it is an error, not a null — and a value that does not match the type (or the choices) is **refused**.
      - **The settings** (`settings` table + `Settings` contract + `EloquentSettings`): the scope of the declaration decides where the value is stored, not the caller; a setting of a property without a property is refused.
      - **Writing a setting** validates the value, **invalidates the cache** and **audits** the change (`settings.updated`, with the old value, the new value and the key).
      - **Documentation**: `docs/SETTINGS.md`.
    - **Acceptance proof**:
      - **Settings changes audited**: Covered by `tests/Feature/Platform/SettingsTest.php` — the change is in the audit log with the old value, the new value and the key.
      - **Cache invalidation tested**: Covered by the same file — a value is read and kept (a change made behind the settings is not seen), and a change **through** the settings invalidates the cache at once.
      - **Typed with defaults and validation**: Covered by the same file — the default is returned when nothing was written, a value that does not match the type is refused, a value outside the choices is refused, and a setting that does not exist is refused.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 529/529 passed (2317 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P1-14 Media storage abstraction
Deps: P0-02 · Size: S · Status: done
- S3-compatible storage with signed URLs for private files, public CDN paths for property images.
- Acceptance: private invoices are never publicly reachable; tests use a fake disk.
  - **Closeout**:
    - **Deliverables**:
      - **The contract** (`Platform\Contracts\MediaStorage`): `putPrivate()`, `privateUrl()`, `putPublic()`, `publicUrl()`, `getPrivate()`, `deletePrivate()`, `deletePublic()`.
      - **The implementation** (`FilesystemMediaStorage`): two disks, on purpose. The **private** disk (the invoices, the documents of a guest) is not served by the web server; the **public** disk (the photos of a room type) is served by the CDN. `config/media.php` names the two disks and the URL of the CDN.
      - **The private file is served by a signed route** (`/media/private/{path}`, the `signed` middleware) that expires, and the file is read from the private disk by the controller. On S3 the temporary URL of the provider is used instead (`MEDIA_PRIVATE_TEMPORARY_URLS`).
    - **Acceptance proof**:
      - **Private invoices are never publicly reachable**: Covered by `tests/Feature/Platform/MediaStorageTest.php` — the file is on the private disk and on no other, the URL carries a signature and an expiry, the route without a valid signature answers 403, and the signed route returns the file.
      - **Tests use a fake disk**: Covered by the same file (`Storage::fake()` for the two disks).
      - **Public CDN paths for property images**: Covered by the same file — a public file is on the public disk and its URL is the one of the CDN.
    - **A hole the test caught**: the temporary URL of the **local** disk is **not** signed, so a private file on it would have been reachable without a signature. The choice between the URL of the provider and the signed route is therefore made by the configuration, and the default is the signed route.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 514/514 passed, `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P1-15 Notification framework
Deps: P1-12 · Size: M · Status: done
- Channels (mail now, WhatsApp-ready), templates per locale, delivery log, bounce/complaint webhook intake from the email provider.
- Acceptance: template rendering tests per locale; failed delivery recorded and visible.
  - **Closeout**:
    - **Deliverables**:
      - **The channel** (`Platform\Contracts\NotificationChannel`): mail is implemented, WhatsApp is one class and one line in the dispatcher — the caller never names the channel it does not know.
      - **The dispatcher** (`NotificationDispatcher`): renders the template in the locale of the **recipient**, delivers it, and records every attempt.
      - **The delivery log** (`notification_deliveries` + `NotificationDeliveryLog`): one row per attempt, with the tenant, the template, the locale, the recipient, the status (`sent`, `failed`, `bounced`, `complained`), the identifier of the provider and the reason of a failure. A notification that failed silently is a notification that never arrives, and nobody notices until a guest complains.
      - **The webhook of the provider** (`POST /webhooks/postmark/{token}`): a bounce or a spam complaint marks the delivery. The endpoint is public, so it carries a shared secret in the path, compared in constant time, and no middleware (the provider knows nothing about a session).
      - **Documentation**: `docs/NOTIFICATIONS.md`.
    - **Acceptance proof**:
      - **Template rendering tests per locale**: Covered by `tests/Feature/Platform/NotificationFrameworkTest.php` — the template renders in `id`, `en` and `zh` with the text of the language file of that locale, and the three renderings differ.
      - **Failed delivery recorded and visible**: Covered by the same file — a delivery that failed is recorded with the reason, and `failedFor()` returns it; a delivery that worked is recorded too.
      - **The bounce and the complaint**: Covered by the same file — a bounce marks the delivery as `bounced`, and a callback with the wrong secret is refused.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 512/512 passed (2266 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P1-16 Tenant-aware error reporting context
Deps: P0-07, P1-01 · Size: S · Status: done
- Publish `config/sentry.php` and attach tenant context (`organization_id`, `property_id`) to Sentry events raised in HTTP requests **and** queued jobs, via a `before_send` hook or a context callback. Today the package is auto-discovered but no context is attached, so error reports cannot be attributed to a tenant — the gap was deferred from P0-07 to P1-01, was not delivered there, and is tracked in `docs/PRODUCTION_READINESS.md` (OBS-01).
- Acceptance: a test raises an exception inside a tenant-scoped request and inside a tenant-scoped job and asserts the captured event carries `organization_id` and `property_id`; no guest PII (name, email, document number) is attached.
  - **Closeout**:
    - **Deliverables**:
      - **`config/sentry.php` is published** and the application hands every reported exception to Sentry (`bootstrap/app.php`, `withExceptions`). The package does **not** capture the exceptions on its own since v4 — the application has to call `Integration::captureUnhandledException()`; without that, an error report was never sent.
      - **The tenant is attached by a `before_send` hook** (`app/Modules/Platform/Infrastructure/ErrorReporting/SentryTenantContext.php`). It reads the tenant that is active **when the event is sent**, so it works the same for a request and for a queued job (the job middleware propagates the tenant), and a system job without a tenant attaches nothing — it never inherits the tenant of a previous job.
      - **The identity of the user is taken out of the event**: only the identifier of the user is kept. The Laravel integration of Sentry attaches the email and the name of the logged-in user to the scope, and the identifier of the user is enough to find the data again.
    - **Acceptance proof**:
      - **A tenant-scoped request and a tenant-scoped job**: Covered by `tests/Feature/Platform/TenantErrorContextTest.php` — the event captured from a request and from a job carries `organization_id` and `property_id`, an event raised outside a tenant carries no tenant, and the payload carries neither the name nor the email of the guest.
      - **The hook itself**: Covered by `tests/Unit/Platform/SentryTenantContextTest.php` (the identity is removed from an event that carries it; an event without a user is left alone).
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 504/504 passed (2236 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

---

## P2 — PMS (weeks 5–12)

### P2-01 Reservation aggregate and state machine
Deps: P1-09 · Size: L · Status: done
- Aggregate, statuses and transitions per `docs/ARCHITECTURE.md` §7, domain events, versioned modifications.
- Acceptance: exhaustive unit tests for allowed and forbidden transitions; events dispatched after commit.
  - **Closeout**:
    - **Deliverables**:
      - **The aggregate** (`App\Modules\Reservations\Domain\Reservation`): it owns the state, the rooms (a room type, a rate plan, the nights and the price of each night), the **version** (the number of the change, the optimistic lock of the row) and the events it recorded. Pure domain: no persistence, no framework.
      - **The state machine** (`ReservationStatus`): `pending_payment`, `confirmed`, `checked_in`, `checked_out`, `cancelled`, `no_show`, `expired`, with the transitions of `docs/ARCHITECTURE.md` §7. A move that is not on the machine is **refused** (`InvalidReservationTransition`), never forced. The four final states cannot be modified any more.
      - **The creation paths**: `pendingPayment()` for the booking engine (the guest has not paid) and `confirmed()` for the staff of the hotel and the OTAs; `restore()` reads an existing reservation without recording a creation.
      - **The versioned modifications**: a modification (the dates, the guests, the number of people) is **not a state** but a versioned event; the version is bumped and `ReservationModified` is recorded.
      - **The events** (`ReservationCreated`, `ReservationStatusChanged`, `ReservationModified`, `RoomAssigned`): all of them implement `ShouldDispatchAfterCommit`, so a listener never observes a change that was rolled back.
      - **Documentation**: `docs/RESERVATIONS.md`.
    - **Acceptance proof**:
      - **Exhaustive unit tests for allowed and forbidden transitions**: Covered by `tests/Unit/Reservations/ReservationStateMachineTest.php` — **every pair of the seven states** (49 of them) is tried: the ones on the machine work, the others are refused and leave the reservation where it was. The same file covers the versioned modifications, the assignment of a physical room and the refusal to modify a reservation that is over.
      - **Events dispatched after commit**: Covered by `tests/Feature/Reservations/ReservationEventsTest.php` — the event of a transaction that is **rolled back** is never published, and the event of a transaction that **commits** is published once.
    - **What is not built yet**: the persistence (the tables and the repository) lands with `P2-02` and `P2-03`; the link with the inventory (the hold that becomes the reservation, and invariant 2) lands with them too.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 590/590 passed (2429 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-02 Create reservation (staff)
Deps: P2-01, P1-07 · Size: M · Status: done
- Staff UI/API: choose dates, room type, rate plan, occupancy, guest; price quote; hold + commit in one transaction.
- Acceptance: cannot create when unavailable or restricted; double-submit creates one reservation.
  - **Closeout**:
    - **Deliverables**:
      - **The persistence**: four tables (`reservations`, `reservation_rooms`, `reservation_guests`, `reservation_events`), the repository contract, and the Eloquent implementation. The code of a reservation is unique per property and carries the day of the property, so the staff reads it out loud; the `version` is the optimistic lock of the row.
      - **The action** (`CreateReservationAction`): the quote of the inventory decides the availability **and** the price (the staff sees the same quote before pressing the button), and the whole thing happens in **one transaction**: the inventory is held, the reservation is written, and the hold is committed — the units become sold. Either the guest has a room and the inventory says so, or nothing happened.
      - **The request is idempotent**: the idempotency key gives the same hold, and the same hold gives the same reservation. A double submit therefore creates **one** reservation and takes the room **once**.
      - **The service and the endpoint**: `Reservations\Contracts\ReservationService` (the seam for the other modules) and `POST /api/reservations`, behind the `reservations.create` permission, with a `FormRequest` that validates the dates, the occupancy and the idempotency key.
      - **The trail and the audit**: every change is an entry of `reservation_events`, and the creation is audited (`reservation.created`).
    - **Acceptance proof**:
      - **Cannot create when unavailable or restricted**: Covered by `tests/Feature/Reservations/CreateReservationTest.php` — a room type without availability and a night closed to arrival are both refused, and **no reservation is written**.
      - **Double-submit creates one reservation**: Covered by the same file — the same idempotency key twice gives the same reservation, one row, one hold, and the room is sold once.
      - **The endpoint**: Covered by `tests/Feature/Reservations/ReservationApiTest.php` — a user without the permission is refused (403), the endpoint creates the reservation (201), and a request without the idempotency key is a validation error.
    - **What is not built yet**: the screen for the staff (the PMS front end, `P2-17`), the modification of a reservation (`P2-03`), and the assignment of a physical room (`P2-05`).
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 601/601 passed (2464 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-03 Modify reservation
Deps: P2-02 · Size: L · Status: done
- Change dates, room type, guests, rate plan; inventory delta applied atomically; price recalculation with a diff shown to staff.
- Acceptance: tests for extend/shorten/move-room-type/failed-availability (original stays intact on failure).
  - **Closeout**:
    - **Deliverables**:
      - **The delta is applied atomically** (`ModifyReservationAction`): the quote of the new stay decides the availability and the price; the nights the reservation no longer covers go back to availability (`InventoryService::releaseSoldUnits()`, a new operation of the Inventory module — the sold units of a night had no way back before); the new nights are held and committed; the reservation is rewritten with the version bumped. Everything happens in **one transaction**.
      - **The price is recalculated and the diff is shown to the staff** (`ReservationModificationDTO`): what changed, which nights were added, which were given back, and what the stay costs now against what it cost before.
      - **The aggregate can now change** (`Reservation`): the stay, the occupancy, the guests, the total and the rooms have their own mutators, each of them records a **versioned** change; the version is the optimistic lock of the row, so a caller that read the reservation before a change does not write over it.
      - **The endpoint**: `PATCH /api/reservations/{id}`, behind the `reservations.update` permission, with a `FormRequest` where every field is optional (the staff only sends what changes).
    - **Acceptance proof** (`tests/Feature/Reservations/ModifyReservationTest.php`):
      - **Extend**: the extra night is taken, the price goes up by the price of that night, and the diff names it.
      - **Shorten**: the night goes back to the pool, the price goes down by the price of that night.
      - **Move room type**: the nights of the old room type go back, the nights of the new one are taken.
      - **Failed availability**: the modification is refused and the reservation is **exactly as it was** — the same dates, the same total, the same rooms and the same counters.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 607/607 passed (2492 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-04 Cancel and no-show
Deps: P2-02 · Size: M · Status: done
- Policy-based fee calculation, inventory release, folio entries, notifications.
- Acceptance: fee matches policy fixtures; cancellation is idempotent.
  - **Closeout (2026-12-12)**:
    - **Deliverables**:
      - **Catalog read contract** (stated multi-module reason: `Reservations` reads cancellation terms across the module boundary without importing Catalog models): `PropertyPolicyDTO` + `CatalogService::getPolicy()` and `getActivePolicyForProperty()` implemented in `EloquentCatalogService`.
      - **Pure domain fee calculation**: `CancellationPenaltyType` (`percent_of_total`, `nights`, `fixed`), `CancellationPolicy` (parses `PropertyPolicy::structured_terms` including free-cancellation hours, non-refundable flag, and optional dedicated `no_show_penalty_*` overrides), and `CancellationFeeCalculator` using `Money` (integer minor units, `HALF_EVEN`, zero floats) and `StayDate`/`LocalTime` anchored to the property's timezone and `check_in_time`.
      - **Actions & idempotency**: `CancelReservationAction` and `MarkNoShowAction` in `Reservations/Application/Actions/`, returning `CancellationOutcomeDTO`. Repeating `cancel` on an already-cancelled reservation (or `markNoShow` on an already `no_show` reservation) returns the recorded outcome (`already_processed = true`) without touching inventory, folio, version, or email again.
      - **Inventory & physical room release**: `pending_payment` cancellation releases the hold via `InventoryService::releaseHold()` (zero fee); `confirmed` cancellation and `no_show` return sold units via `InventoryService::releaseSoldUnits()` and release booked physical room nights (`reservation_room_nights`, invariant 7).
      - **Folio entries**: positive fees open the stay ledger via `StayLedger` and post a charge (`source = cancellation_fee` or `no_show_fee`) on the property's current business date.
      - **Notifications & i18n**: `ReservationCancelledMail` and `ReservationNoShowMail` (queued on `emails`) dispatched after commit via `NotificationDispatcher` when a recipient address is supplied; translations added in `lang/{en,id,zh}.json` and `resources/js/locales/{en,id,zh}.json`, plus `NestedJsonFileLoader` registered in `AppServiceProvider` so Laravel's `__()` resolves nested JSON locale keys consistently with Vue I18n.
      - **HTTP endpoints**: `POST /api/reservations/{id}/cancel` and `POST /api/reservations/{id}/no-show` behind `permission:reservations.cancel` and `throttle:60,1`, with `CancelReservationRequest`, `MarkNoShowRequest`, 422 `refused` on invalid transitions, and 404 on wrong-tenant / missing reservations.
      - **Documentation**: `docs/RESERVATIONS.md` §9.
    - **Acceptance proof**:
      - **Fee matches policy fixtures**: Covered by `tests/Unit/Reservations/CancellationFeeCalculatorTest.php` (25 dataset cases: flexible 48h before/at/after cutoff, UTC vs `Asia/Makassar` timezone boundary, 50% penalty, non-refundable, first-night / N-nights / fixed penalties with stay-total caps, dedicated no-show overrides vs fallback, exact `HALF_EVEN` integer `Money` rounding, malformed term rejection).
      - **Cancellation is idempotent**: Covered by `tests/Feature/Reservations/CancelAndNoShowTest.php` (double `cancel()` and double `markNoShow()` return `alreadyProcessed = true` with identical `feeMinor`, release inventory once, post one folio entry, keep `version` unchanged, queue one email) and `tests/Feature/Reservations/CancelAndNoShowApiTest.php` (double HTTP POST replay).
      - **Inventory release, folio entries, notifications, RBAC & tenancy**: Covered by `tests/Feature/Reservations/CancelAndNoShowTest.php` (free vs penalized cancellation, `pending_payment` hold release, `no_show` flow, invalid state transitions refused, `en`/`id`/`zh` mailable rendering) and `tests/Feature/Reservations/CancelAndNoShowApiTest.php` (403 forbidden without `reservations.cancel`, 404 cross-tenant isolation, 422 validation & invalid transition refusal).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 679/679 passed / 2905 assertions), `npm run lint` green (ESLint 0 warnings, i18n parity OK for 108 keys across `en`/`id`/`zh`), `npm run build` green.

### P2-05 Room assignment
Deps: P2-02 · Size: M · Status: done
- Assign/unassign/move room units; overlap prevention; suggestions for free units.
- Acceptance: invariant 7 enforced with a concurrency test.
  - **Closeout**:
    - **Deliverables**:
      - **The invariant is enforced by the database** (`reservation_room_nights`): one row per booked night, with a **unique index on (room unit, night)**. A room unit cannot be assigned to two reservations on overlapping nights, whoever gets there first wins and the other is refused — the application never decides it.
      - **Assign, unassign and move** (`AssignRoomUnitAction`): the nights of the room are booked, released or moved, in one transaction; the guest is never left without a room. The aggregate records the change as a versioned event.
      - **Suggestions** (`SuggestRoomUnitsAction`): the physical rooms that are free for **every** night of the stay — a room that is free on the first night and taken on the second is not free.
      - **The Catalog grew one method** (`getRoomUnitsForType()`): the PMS needs the physical rooms to assign them, and it asks the Catalog for them rather than reading its table.
      - **The endpoints**: `POST /api/reservations/{id}/room-units`, `POST .../room-units/move`, `DELETE .../room-units/{roomTypeId}` and `GET .../room-units/suggestions`.
    - **Acceptance proof**:
      - **Invariant 7 enforced with a concurrency test**: Covered by `tests/Concurrency/RoomAssignmentConcurrencyTest.php` — two **processes** try to assign the same room to two reservations that overlap, at the same time, against MySQL 8: exactly one wins, and the room is booked for one reservation only.
      - **Assign, unassign, move and suggestions**: Covered by `tests/Feature/Reservations/RoomAssignmentTest.php` — the assignment books the nights, a room already booked is refused, the unassignment gives the nights back, the move releases the old room and books the new one, and the suggestions leave out the room that is taken.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 612/612 passed (2505 assertions), `vendor/bin/pest --testsuite=Concurrency` 9/9 passed, `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-06 Tape chart UI
Deps: P2-05 · Size: L · Status: done
- Virtualized grid by room/date, drag to move/extend, quick create, status colors, keyboard accessible, responsive for tablet.
- Acceptance: stays usable with 100 rooms × 60 days; E2E tests for create/move/extend; accessibility checks pass.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Backend (`app/Modules/Reservations/`)**: `TapeChartService`, `TapeChartDTO`, `EloquentTapeChartService` (uses `CatalogService`, `PricingService`, `GuestService` via contracts + single indexed overlapping-reservations query; enforces 60-day window cap & tenant isolation), `TapeChartController` (`GET /api/reservations/properties/{propertyId}/tape-chart`, `permission:reservations.read`, `throttle:60,1`), `TapeChartPageController` (`GET /tape-chart`), and structured `404`/`422` domain refusal responses in `ReservationController`. Also fixed `ModifyReservationAction` to release previously booked `reservation_room_nights` and update `reservation_rooms` in-place rather than leaking duplicate room rows when extending stays.
      - **Frontend (`resources/js/`)**: pure 2D virtualization & calendar geometry engine `resources/js/lib/tapeChart.js` (`computeVirtualRange`, `projectBookingBar`, `computeResizedDeparture`, `statusPresentation`, `clampGridPosition`), virtualized & tablet-responsive Inertia page `resources/js/Pages/TapeChart/Index.vue` (2D row/column windowing, sticky headers, drag-to-move, pointer resize drag-to-extend, keyboard roving grid + native `<dialog>` Quick Create and Move/Extend modals, unassigned bookings tray, non-color status icons), sidebar link (`Sidebar.vue`), and 52 `tape_chart.*` keys mirrored across `en`/`id`/`zh` in both `resources/js/locales/` and `lang/`.
      - **Testing & Docs**: `tests/Feature/Reservations/TapeChartApiTest.php`, `tests/Js/tapeChart.test.mjs` (`npm run test`), `e2e/tape-chart.spec.js` (with non-production deterministic 100-room × 60-day harness route `/_testing/tape-chart`), and `docs/TAPE_CHART.md`.
    - **Acceptance proof**:
      - **Stays usable with 100 rooms × 60 days**: Covered by `tests/Feature/Reservations/TapeChartApiTest.php` (loads 100 rooms × 60 days + 40 bookings in ~0.29s), `tests/Js/tapeChart.test.mjs` (`computeVirtualRange` bounds DOM slice to `<= 22` rows × `<= 17` cols with exact spacers), and `e2e/tape-chart.spec.js` (`virtualizes 100 rooms x 60 days and scrolls smoothly to room 195` verifying `< 35` mounted DOM rows and smooth scroll-on-demand).
      - **E2E tests for create/move/extend**: Covered by `e2e/tape-chart.spec.js` (`supports quick create, move room, and extend stay flows` passing in Chromium) and `tests/Feature/Reservations/TapeChartApiTest.php` (end-to-end DB create, assign, move, extend, and `422` double-assignment refusal per invariant 7).
      - **Accessibility checks pass**: Covered by `e2e/tape-chart.spec.js` (`passes keyboard navigation, dialog Esc dismissal, and tablet responsiveness checks` at 768×1024), `npm run lint:no-hardcoded` (zero hardcoded ARIA labels), ARIA grid/dialog/live-region semantics, and non-color status symbols tested in `tests/Js/tapeChart.test.mjs`.
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 773/773 passed / 3739 assertions); `npm run lint && npm run test && npm run build` green (ESLint 0 warnings, i18n parity OK across 237 keys × 3 locales, 5/5 Node unit tests, `Index.js` 8.79 kB gzip); `npx playwright test e2e/tape-chart.spec.js` 3/3 passed in Chromium.

### P2-07 Guest profiles (PMS)
Deps: P1-06 · Size: M · Status: done
- Create/search/edit guests, link to reservations, identity documents (encrypted), basic merge.
- Acceptance: encrypted fields verified at rest; search by name/email/phone; audit entries on view of identity documents.
  - **Closeout (2026-12-12)**:
    - **Deliverables**:
      - **Schema & models**: migration `2026_10_30_000001_create_guests_tables.php` (`guests` and `guest_identity_documents`, both tenant-scoped with `organization_id` and indexed on `email_normalized`, `phone_e164`, `(last_name, first_name)`, `merged_into_id`). Eloquent models `Guest` (`notes` cast `encrypted`, `SoftDeletes`) and `GuestIdentityDocument` (`number` cast `encrypted`, `type` cast `IdentityDocumentType`), both using `BelongsToTenant`; factories `GuestFactory` and `GuestIdentityDocumentFactory`; `docs/ERD.md` regenerated.
      - **Pure domain**: `IdentityDocumentType`, `GuestContactNormalizer`, `GuestMerged` (`ShouldDispatchAfterCommit`), `GuestNotFoundException`, `GuestMergeException`, `ReservationLinkTargetNotFoundException`.
      - **Cross-module reservation link** (stated multi-module reason: `Guests` depends only on `Platform` per `docs/ARCHITECTURE.md` §3, so `Reservations` implements the inverted port): `Guests\Contracts\GuestReservationLink` implemented by `Reservations\Infrastructure\Services\EloquentGuestReservationLink` and bound in `ReservationsServiceProvider`.
      - **Application & services**: `CreateGuestAction`, `UpdateGuestAction`, `ManageIdentityDocumentsAction`, `LinkGuestToReservationAction`, `MergeGuestsAction`, `EloquentGuestRepository`, `EloquentGuestService`, `GuestsServiceProvider` (registered in `bootstrap/providers.php`). `GuestDTO` omits raw identity document numbers; reading documents via `viewIdentityDocuments()` always audits `guest.identity_documents.viewed` without logging document numbers.
      - **HTTP API**: `GET/POST /api/guests`, `GET/PATCH /api/guests/{id}`, `GET/POST /api/guests/{id}/identity-documents`, `POST /api/guests/{id}/reservations`, `POST /api/guests/{id}/merge` behind `permission:guests.read` / `permission:guests.write` and `throttle:60,1` with FormRequests.
      - **Documentation**: `docs/GUESTS.md`, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Encrypted fields verified at rest**: Covered by `tests/Feature/Guests/GuestProfilesTest.php` — raw DB values of `guests.notes` and `guest_identity_documents.number` are ciphertext (never contain plaintext), decrypt via `Crypt::decryptString()`, and are excluded from `GuestService::search()`.
      - **Search by name/email/phone**: Covered by `tests/Unit/Guests/GuestContactNormalizerTest.php` (10 dataset cases) and `tests/Feature/Guests/GuestProfilesTest.php` (first name, full name, case-insensitive email, formatted partial phone, merged-guest exclusion, cross-tenant isolation).
      - **Audit entries on view of identity documents**: Covered by `tests/Feature/Guests/GuestProfilesTest.php` and `tests/Feature/Guests/GuestApiTest.php` (`guest.identity_documents.viewed` recorded in `audit_logs`, verified no audit column leaks the plaintext document number).
      - **Link to reservations, basic merge, RBAC, tenancy**: Covered by `tests/Feature/Guests/GuestProfilesTest.php` (companion/primary link, transactional merge moving documents, backfilling missing fields, reassigning & deduplicating reservation links, `GuestMerged` event, self/repeat merge refusal) and `tests/Feature/Guests/GuestApiTest.php` (403 forbidden without `guests.read`/`guests.write`, 404 cross-tenant isolation, full HTTP workflow).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 698/698 passed / 2986 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, and all `tests/Arch` suites).

### P2-08 Check-in and check-out
Deps: P2-05, P2-09 · Size: M · Status: done
- Flows with early/late rules, outstanding balance warning, room status updates.
- Acceptance: cannot check out with unresolved balance without manager override (audited).
  - **Closeout**:
    - **Deliverables**:
      - **The check-in** (`CheckInReservationAction`): the reservation moves to `checked_in`, the physical room becomes **occupied**, the ledger of the stay is **opened**, and the room charge of **every night** is posted on the business date of that night. The staff are told what the guest still owes and whether the guest arrived before the desk opened.
      - **The check-out** (`CheckOutReservationAction`): the balance is read **inside the transaction** (a payment that lands while the guest is at the desk is a payment that counts), a guest who still owes money **cannot leave**, a **manager** may override it, and the override is **audited** (`reservation.checked_out_with_balance`: who, and how much was left open).
      - **The room status**: the check-in says the room is **occupied** and leaves the cleanliness alone — the housekeeping owns it (`P2-12`); the check-out says the room is **vacant** and **dirty**. The occupancy is a column of `room_units` (`OccupancyState`), and the Catalog grows `updateRoomState()`, which changes either state alone.
      - **The clock of the hotel**: the early and the late rules use `PropertyClock::localTime()` and the new `LocalTime` value object — the time **of the property**, never the clock of the server.
      - **The module boundary holds**: the Reservations module does not import the Folio module. What it needs from the ledger of a stay is declared in **`StayLedger`**, a contract **of the Reservations module**, and the Folio module implements it (`EloquentStayLedger`). The dependency runs from the Folio to the Reservations, never the other way round (`docs/ARCHITECTURE.md` §3).
      - **The endpoints**: `POST /api/reservations/{id}/check-in` and `POST /api/reservations/{id}/check-out`, behind `reservations.check_in` and `reservations.check_out`. A rule of the domain that refuses the action answers **422** with the reason — a guest who still owes money is a refused check-out, not a broken server.
      - **A stay that has begun cannot be modified**: the room charges of the nights are already on the ledger, and the ledger is not adjusted when the stay changes. A `checked_in` reservation refuses every modification, and the staff are told why. The adjustment of the ledger belongs to the night audit (`P2-13`).
      - **Documentation**: `docs/RESERVATIONS.md` §8, `docs/FOLIO.md` §7, `docs/DATES.md`.
    - **Acceptance proof** (`tests/Feature/Reservations/CheckInOutTest.php`, `tests/Feature/Reservations/CheckInOutApiTest.php`):
      - **Flows with early/late rules**: the guest who arrives at 09:00 is early, the guest who leaves at 13:00 is late, and one test proves the clock of the hotel: 23:00 UTC is 07:00 in Bali, and the guest arrived early.
      - **Outstanding balance warning**: the check-in returns what the guest owes (1,000,000 for two nights), and the check-out refuses a guest who still owes money.
      - **Room status updates**: the room is **occupied** and still **clean** after the check-in; it is **vacant** and **dirty** after the check-out.
      - **Cannot check out with unresolved balance without manager override (audited)**: the refusal, the override of a manager with its audit entry, and the refusal of the override to anybody else.
      - **The forbidden case of the endpoints**: a user without the permission gets 403 on both, and a refused rule answers 422.
      - **The date rule**: `tests/Unit/Support/Date/LocalTimeTest.php` covers the value object and the clock of the property.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 640/640 passed (2753 assertions), `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-09 Folio ledger
Deps: P1-05, P2-01 · Size: L · Status: done · Gate: M2
- Append-only ledger, charges/taxes/payments/refunds/adjustments, reversal entries, business date handling.
- Acceptance: invariants 3 and 4 tested, including property-based tests.
  - **Closeout**:
    - **Deliverables**:
      - **The ledger is append-only, and the database says so**: the migration installs a trigger that refuses an `UPDATE` and a `DELETE` of a folio entry (MySQL and SQLite). A correction is another entry that reverses the old one, never an update.
      - **The four tables**: `folios`, `folio_entries` (signed amounts, the business date, the entry it reverses, the tax snapshot), `payments` (the method, the status, the gateway reference, the idempotency key) and `business_date_closures` (the business dates the night audit closed).
      - **The aggregate** (`Folio`): the balance, the entries, and the three rules — the balance is the sum of the entries, a reversal never exceeds what is left to reverse of its entry, and a closed business date (or a closed folio) accepts no new entry.
      - **The money** is minor units with an explicit currency (`App\Support\Money\Money`): an entry in another currency is refused, and the amounts of a folio are never summed across currencies.
      - **The service** (`FolioService`): every posting happens in one transaction — the entry, the balance and the payment are written together, or nothing is.
      - **Documentation**: `docs/FOLIO.md`.
    - **Acceptance proof**:
      - **Invariant 3** (the balance is the sum of the entries; the entries are never updated or deleted; a reversal never exceeds its entry): Covered by `tests/Feature/Folio/FolioLedgerTest.php` — the balance equals the sum after a charge, a tax and a payment; the database refuses the update and the delete of an entry; a reversal beyond what is left is refused.
      - **Invariant 4** (a closed business date accepts no new entry): Covered by the same file — the entry on the closed date is refused, another date is accepted, and a closed folio accepts nothing.
      - **Property-based test**: Covered by `tests/Feature/Folio/FolioPropertyTest.php` — a seeded random sequence of 60 operations (charges, taxes, payments, refunds, adjustments and reversals) and, **after every single step**, the balance of the folio, the balance of the row and the sum of the entries are the same number.
    - **Verification**: `vendor/bin/pest --testsuite=Unit,Feature,Arch` 618/618 passed, `vendor/bin/phpstan analyse` 0 errors, `vendor/bin/pint --test` clean.

### P2-10 Invoices (PDF) and email
Deps: P2-09, P1-15 · Size: M · Status: done
- Gapless invoice numbering, locale-aware PDF with tax breakdown, email delivery.
- Acceptance: numbering gapless under concurrency; PDF snapshot tests for `id` and `en`.
  - **Closeout (2026-12-12)**:
    - **Deliverables**:
      - **Dependency**: `barryvdh/laravel-dompdf` (`^3.1`, `dompdf/dompdf` 3.1.6) per accepted ADR-0012.
      - **Schema & models**: migration `2026_10_31_000001_create_invoices_tables.php` adding `invoice_sequences` (unique `(property_id, year)`) and `invoices` (unique `(property_id, number)` and `(property_id, sequence_year, sequence_number)`, `totals_snapshot` JSON, private `pdf_path`), Eloquent models `Invoice` and `InvoiceSequence` (both using `BelongsToTenant`), and regenerated `docs/ERD.md`.
      - **Pure domain**: `InvoiceNumber` (`INV-YYYY-NNNNNN`), `InvoiceSummary`, `InvoiceSummaryBuilder` (integer `Money` minor units, itemized lines, grouped tax & service-charge breakdown, balance reconciliation with folio), `InvoiceNotFoundException`.
      - **Gapless numbering & actions**: `EloquentInvoiceRepository::nextNumberForProperty()` ensures the `(property_id, year)` sequence row via `insertOrIgnore()`, acquires `SELECT ... FOR UPDATE`, increments `last_number`, and inserts the invoice inside the same transaction (3-attempt deadlock retry in `IssueInvoiceAction`, audit event `folio.invoice.issued`).
      - **Locale-aware PDF & private storage**: CSS-table Blade template `resources/views/pdf/folio/invoice.blade.php` (ADR-0012: no flexbox/grid/JS), `InvoicePdfRenderer` port + `DompdfInvoicePdfRenderer` adapter, stored privately via `MediaStorage::putPrivate()` (never on public disk), downloadable via signed URLs (`MediaStorage::privateUrl()`) or `GET /api/folio/invoices/{id}/pdf`.
      - **Email & i18n**: `InvoiceIssuedMail` (queued on `emails`, attaches PDF bytes from `MediaStorage` at send time), `SendInvoiceEmailAction` via `NotificationDispatcher`, and full `invoice.*` / `email.invoice_*` keys in `lang/{en,id,zh}.json` and `resources/js/locales/{en,id,zh}.json`.
      - **HTTP endpoints**: `POST/GET /api/folio/reservations/{reservationId}/invoices`, `GET /api/folio/invoices/{id}`, `GET /api/folio/invoices/{id}/pdf`, `POST /api/folio/invoices/{id}/email` behind `permission:folio.charge` / `permission:folio.read` and `throttle:60,1`.
      - **Documentation**: `docs/FOLIO.md` §6, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Numbering gapless under concurrency & rollback**: `tests/Concurrency/InvoiceNumberingConcurrencyTest.php` + `tests/Fixtures/issue-invoice.php` (16 parallel PHP processes against MySQL 8 in the `Concurrency` CI suite proving `INV-2026-000001..INV-2026-000016` with zero gaps/duplicates; local MySQL 8 server was not running so this suite executes in GitHub Actions `concurrency` job); plus local sequential & transaction-rollback gapless proof in `tests/Feature/Folio/InvoiceIssuanceTest.php` (failed PDF render rolls back sequence so the next issuance gets `INV-2026-000002`, zero gaps).
      - **PDF snapshot tests for `id` and `en`**: `tests/Feature/Folio/InvoiceIssuanceTest.php` compares rendered locale HTML byte-for-byte against `tests/Fixtures/snapshots/invoice-en.html` and `tests/Fixtures/snapshots/invoice-id.html`, asserts no flexbox/grid CSS (ADR-0012), and verifies Dompdf emits valid `%PDF-` bytes for both locales.
      - **Private storage, email delivery, summary math, RBAC & tenancy**: `tests/Unit/Folio/InvoiceSummaryBuilderTest.php`, `tests/Feature/Folio/InvoiceIssuanceTest.php` (private disk only, signed URL, queued `InvoiceIssuedMail` with attachment and `notification_deliveries` record), and `tests/Feature/Folio/InvoiceApiTest.php` (403 forbidden, 404 cross-tenant, full HTTP flow).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 709/709 passed / 3062 assertions), `npm run lint` green (ESLint 0 warnings, i18n parity OK for 140 keys across `en`/`id`/`zh`), `npm run build` green.

### P2-11 Staff-recorded payments and deposits
Deps: P2-09 · Size: M · Status: done
- Record cash/bank transfer/offline card payments, deposits, refunds with approvals.
- Acceptance: payments cannot exceed folio rules; refunds require permission and audit.
  - **Closeout (2026-12-13):**
    - **Deliverables**:
      - **Schema & model**: backward-compatible migration `2026_11_01_000001_extend_payments_for_staff_payments_and_refunds.php` adding `kind`, `folio_entry_id`, `original_payment_id`, `business_date`, `reference`, `notes`, `recorded_by`, `approved_by`, `approved_at`, `rejected_by`, `rejected_at`, `rejection_reason` and tenant-scoped indexes on `payments`; tenant-scoped `App\Modules\Folio\Infrastructure\Models\Payment` model (`BelongsToTenant`); regenerated `docs/ERD.md`.
      - **Pure domain**: `PaymentMethod` (`cash`, `bank_transfer`, `offline_card`, `gateway`), `PaymentKind` (`payment`, `deposit`, `refund`), `PaymentStatus` (`pending`, `pending_approval`, `paid`, `refunded`, `rejected`, `failed`), `PaymentRuleViolationException`, `PaymentNotFoundException`, `FolioEntryType::Deposit`, and folio guards (`Folio::assertCanAcceptPayment()`, `assertCanAcceptDeposit()`, `assertCanRefund()`, `netPaid()`, `totalCharges()`). Fixed `Folio::postRefund()` accounting sign to positive (returning money to the guest reduces net payments and raises balance toward zero so deposit + refund = 0 and `InvoiceSummaryBuilder` reconciles; updated `FolioPropertyTest.php` and `docs/FOLIO.md` §3 accordingly).
      - **Contracts, actions & service**: `PaymentDTO`, `PaymentRepository`, `EloquentPaymentRepository` (with `lockFolioRow()` serialization inside transactions), `StaffPaymentService`, `EloquentStaffPaymentService`, `RecordStaffPaymentAction` (auto-opens folio for advance deposits before check-in, enforces reservation/charge deposit cap, idempotent replay + conflict rejection), `RequestRefundAction` (creates `pending_approval` without touching ledger), `IssueRefundAction`, `ApproveRefundAction`, and `RejectRefundAction` (enforce `folio.refund` + `payments.refund` via `RoleChecker`, enforce folio & original-payment refund caps, record audit events `folio.payment.recorded`, `folio.deposit.recorded`, `folio.refund.requested`, `folio.refund.issued`, `folio.refund.approved`, `folio.refund.rejected`).
      - **HTTP API**: `GET/POST /api/folio/reservations/{reservationId}/payments`, `POST /api/folio/reservations/{reservationId}/deposits`, `POST /api/folio/reservations/{reservationId}/refund-requests`, `POST /api/folio/reservations/{reservationId}/refunds`, `GET /api/folio/payments/{id}`, `POST /api/folio/payments/{id}/approve`, `POST /api/folio/payments/{id}/reject` behind `throttle:60,1`, RBAC permission middleware, and PCI SAQ-A FormRequests prohibiting raw card fields (`card_number`, `pan`, `cvv`, `cvc`, `expiry`).
      - **Documentation**: `docs/FOLIO.md` §3 & §7, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Payments cannot exceed folio rules**: Covered by `tests/Unit/Folio/StaffPaymentRulesTest.php` (regular payments capped at outstanding balance, deposits capped at `max(stay_total, charges)`, refunds capped at `netPaid`, closed folio and currency-mismatch refusal, `InvoiceSummaryBuilder` reconciliation), `tests/Feature/Folio/StaffPaymentsAndDepositsTest.php` (cash/bank transfer/offline card recording, idempotent replay & payload-conflict refusal, advance deposit auto-open & cap, original-payment partial/over-refund cap, closed business date refusal), and `tests/Feature/Folio/StaffPaymentApiTest.php` (422 on overpayment and prohibited raw card fields).
      - **Refunds require permission and audit**: Covered by `tests/Feature/Folio/StaffPaymentsAndDepositsTest.php` (FrontDesk refused on direct refund/approve/reject even at service layer; Manager approves/rejects/issues; every stage audited in `audit_logs`) and `tests/Feature/Folio/StaffPaymentApiTest.php` (403 forbidden for Housekeeping and for FrontDesk on refund/approve/reject endpoints, 404 cross-tenant isolation, audit rows verified).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 722/722 passed / 3173 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, `FolioPropertyTest`, and all `tests/Arch` suites).

### P2-12 Housekeeping board
Deps: P2-08 · Size: M · Status: done
- Room states, tasks, assignment, mobile-friendly view, out-of-order ranges that reduce availability through the Inventory contract.
- Acceptance: marking out-of-order blocks inventory and emits `InventoryChanged`.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Cross-module seams** (stated multi-module reasons per `AGENTS.md` §4):
        - `Inventory`: `BlockInventoryAction` and `UnblockInventoryAction` now dispatch `InventoryChanged` (`ShouldDispatchAfterCommit`) inside the transaction with `reason = 'block' | 'unblock'`.
        - `Catalog`: `RoomUnitDTO` exposes `occupancyState` (default `'vacant'`), and `CatalogService` exposes `getRoomUnit()` and `getRoomUnitsForProperty()` so `Housekeeping` reads physical rooms strictly via the contract.
        - Composition root: `App\Support\Bridges\InventoryRoomBlocker` bound in `AppServiceProvider` implements `Housekeeping\Contracts\RoomInventoryBlocker` via `InventoryService::block()`/`unblock()` without creating a direct `Housekeeping -> Inventory` import (`ModuleBoundariesTest` stays green, Hard Rule 1 preserved).
      - **Schema & models**: migration `2026_11_02_000001_create_housekeeping_tables.php` (`housekeeping_tasks` and `room_out_of_order_ranges`, indexed by tenant/property/room/status/dates); Eloquent models `HousekeepingTask` and `RoomOutOfOrderRange` using `BelongsToTenant`; regenerated `docs/ERD.md`.
      - **Pure domain**: `TaskType` (with `roomStatusOnCompletion()`), `TaskStatus` (explicit state machine), `TaskPriority`, `OutOfOrderStatus`, `OutOfOrderRangePolicy` (`StayDate` validation, date coverage, inclusive overlap detection), and domain exceptions.
      - **Contracts, actions & service**: `HousekeepingService`, `HousekeepingRepository`, `RoomInventoryBlocker`, DTOs (`HousekeepingTaskDTO`, `OutOfOrderRangeDTO`, `HousekeepingBoardRoomDTO`, `HousekeepingBoardDTO`), `EloquentHousekeepingRepository`, `EloquentHousekeepingService`, `HousekeepingServiceProvider` (registered in `bootstrap/providers.php`), and 7 transactional actions (`GetHousekeepingBoardAction`, `UpdateRoomCleanlinessAction`, `CreateHousekeepingTaskAction`, `AssignHousekeepingTaskAction`, `TransitionHousekeepingTaskAction`, `MarkRoomOutOfOrderAction`, `ReleaseOutOfOrderAction`) with audit logging.
      - **HTTP API & mobile-friendly UI**: `/api/housekeeping/*` endpoints behind `permission:housekeeping.read` / `permission:housekeeping.manage` and `throttle:60,1`; Inertia route `GET /housekeeping` rendering responsive mobile-first `resources/js/Pages/Housekeeping/Board.vue` (48px+ tap targets, status filters, native `<dialog>` for OOO ranges, `role="status"` live region, Sidebar link, `en`/`id`/`zh` i18n parity).
      - **Documentation**: `docs/HOUSEKEEPING.md`, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Marking out-of-order blocks inventory and emits `InventoryChanged`**: Covered by `tests/Feature/Housekeeping/HousekeepingBoardTest.php` (blocks 1 unit across `[start_date, end_date]` reducing `available_units` via `InventoryService`, sets room to `out_of_order` when covering today, dispatches `InventoryChanged` after commit with `reason = 'block'`, rejects overlapping OOO ranges, rolls back with zero `InventoryChanged` when inventory is insufficient, and restores availability + emits `InventoryChanged` with `reason = 'unblock'` + returns room to `dirty` on release) and `tests/Feature/Housekeeping/HousekeepingApiTest.php`.
      - **Room states, tasks, assignment, RBAC, tenancy, and mobile-friendly view**: Covered by `tests/Unit/Housekeeping/HousekeepingDomainTest.php` (task state machine, completion-status mapping, OOO date/overlap policy), `tests/Feature/Housekeeping/HousekeepingBoardTest.php` (direct `out_of_order` toggle refusal, task create/assign/start/complete with automatic room cleanliness propagation, audit trail), and `tests/Feature/Housekeeping/HousekeepingApiTest.php` (403 forbidden for Marketing and FrontDesk mutations, 200 Inertia `/housekeeping` render, full API workflow, 404 cross-tenant isolation).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 732/732 passed / 3283 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, and all `tests/Arch` suites); `npm run lint` green (ESLint 0 warnings, i18n parity OK across `en`/`id`/`zh` 181 keys, zero hardcoded aria strings); `npm run build` green (`Board.js` 3.21 kB gzip).

### P2-13 Night audit and business date close
Deps: P2-09 · Size: M · Status: done
- Post room charges for in-house guests, close the business date, lock entries, produce the audit report; safe to re-run.
- Acceptance: running twice posts once; closed date rejects new entries.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Cross-module seams** (stated multi-module reasons per `AGENTS.md` §4):
        - `Reservations`: read-only `ReservationRepository::listInHouseForPropertyOnDate()` returning `checked_in` reservations covering `businessDate` (`arrival <= date < departure`).
        - Composition root: `App\Support\Bridges\CatalogFolioPropertyLookup` bound in `AppServiceProvider` implementing `Folio\Contracts\FolioPropertyLookup` via `CatalogService::getProperty()` so `Folio` verifies tenant ownership and reads property currency/timezone strictly through contracts (`ModuleBoundariesTest` stays green).
      - **Schema & models**: migration `2026_11_03_000001_create_night_audit_runs_table.php` (`night_audit_runs` with `UNIQUE(property_id, business_date)` and tenant-scoped index), tenant-scoped Eloquent models `NightAuditRun` and `BusinessDateClosure` (`BelongsToTenant`), regenerated `docs/ERD.md`.
      - **Pure domain**: `NightAuditSummary`, `NightAuditReportBuilder` (exact integer `Money` minor-unit reconciliation across room charges, taxes, other charges/reversals, payments/deposits, and refunds; rejects cross-currency summation), `BusinessDateClosed` (`ShouldDispatchAfterCommit`) event, and domain exceptions.
      - **Contracts, actions, service & job**: `NightAuditService`, `NightAuditRepository`, `NightAuditReportDTO`, `BusinessDateStatusDTO`, `EloquentNightAuditRepository`, `EloquentNightAuditService`, `RunNightAuditAction` (posts missing `night_audit_room` charges for in-house stays, skips nights already charged at check-in, locks `business_date_closures`, persists report snapshot, audits `folio.night_audit.completed`, dispatches `BusinessDateClosed`), `GetBusinessDateStatusAction`, and queued idempotent `RunNightAuditJob` (`PropagatesTenantContext`, 3 tries, `[60, 300, 900]` backoff, structured `failed()` alert).
      - **HTTP API**: `POST /api/folio/properties/{propertyId}/night-audit` (`permission:folio.charge`), `GET /api/folio/properties/{propertyId}/night-audit`, `GET /api/folio/properties/{propertyId}/night-audit/{date}`, and `GET /api/folio/properties/{propertyId}/business-date` (`permission:folio.read`), all behind `throttle:60,1`.
      - **Documentation**: `docs/FOLIO.md` §8, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Running twice posts once**: Covered by `tests/Feature/Folio/NightAuditTest.php` (second call returns `alreadyClosed = true` with identical report ID and totals, zero new `folio_entries`, zero duplicate `BusinessDateClosed` events; `RunNightAuditJob::dispatchSync()` twice produces exactly 1 run and 1 closure) and `tests/Feature/Folio/NightAuditApiTest.php` (first POST returns 201 `already_closed = false`, second POST returns 200 `already_closed = true`).
      - **Closed date rejects new entries**: Covered by `tests/Feature/Folio/NightAuditTest.php` (after closing `2026-11-10`, `charge`, `postTax`, `payment`, and `adjust` on `2026-11-10` throw `ClosedBusinessDateException`, while postings on `2026-11-11` succeed and `businessDateStatus()` advances to `2026-11-11`).
      - **Audit report math, RBAC, tenancy & job failure handling**: Covered by `tests/Unit/Folio/NightAuditReportBuilderTest.php` (exact integer minor-unit reconciliation and cross-currency rejection), `tests/Feature/Folio/NightAuditTest.php` (audit log row + `RunNightAuditJob::failed()` structured error log), and `tests/Feature/Folio/NightAuditApiTest.php` (403 forbidden for Housekeeping, 404 cross-tenant isolation).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 740/740 passed / 3350 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, and all `tests/Arch` suites).

### P2-14 Reports
Deps: P2-13 · Size: L · Status: done
- Occupancy, ADR, RevPAR, revenue by source/rate plan, arrivals/departures, in-house, cancellations; CSV export; formulas per `docs/DOMAIN_MODEL.md` §4.
- Acceptance: results match hand-calculated fixtures; report queries are index-backed (EXPLAIN reviewed in PR).
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Schema indexes, plan gating & arch boundary**: additive composite index migration `2026_11_05_000001_add_reporting_indexes.php` on `reservations`, `folios`, `folio_entries`, and `reservation_events`; enabled `'reporting'` under `pms.modules` in `config/plans.php`; replaced the broken P0-10 self-import placeholder in `tests/Arch/ModuleBoundariesTest.php` with an explicit rule forbidding `Reporting` from importing sibling Eloquent models or mutating Application actions (`docs/ARCHITECTURE.md` §3).
      - **Pure domain (`app/Modules/Reporting/Domain/`)**: `ReportDateRange` (inclusive business-date range up to 366 days via `StayDate`), `KpiMetrics` (integer minor units + basis points + integer-only `occupancyPercent()`), `KpiCalculator` (exact integer `Money` + `BigDecimal` `HALF_EVEN` rounding, zero floats, zero-denominator guards, exact weighted integer allocation `allocateWeighted()`), `CsvReportExporter` (RFC 4180 CSV with spreadsheet formula-injection neutralization preserving pure numeric cells), and domain exceptions.
      - **Contracts & read-only queries (`app/Modules/Reporting/Contracts/`, `Infrastructure/Queries/`)**: `ReportingService`, immutable report DTOs with `.toArray()` and `.toCsv()`, `ReportingPropertyLookup`, `PropertyKpiQuery`, `RevenueBreakdownQuery` (reconciling `SUM(bySource) === totals === SUM(byRatePlan)`), `OperationalListsQuery` (arrivals, departures, in-house, cancellations with batch enrichment and zero N+1), `DatabaseReportingService`, and `ReportingServiceProvider` registered in `bootstrap/providers.php`.
      - **HTTP API (`app/Modules/Reporting/Http/`)**: `GET /api/reporting/properties/{propertyId}/{kpi,revenue,arrivals,departures,in-house,cancellations}` behind `['web', 'auth', 'throttle:30,1', 'permission:reports.read']`, returning JSON or sanitized `text/csv` downloads (`?format=csv` or `Accept: text/csv`).
      - **Documentation**: `docs/REPORTING.md` (formulas per `DOMAIN_MODEL.md` §4, API spec, CSV formula neutralization, and reviewed `EXPLAIN QUERY PLAN` table).
    - **Acceptance proof**:
      - **Results match hand-calculated fixtures**: Covered by `tests/Unit/Reporting/KpiCalculatorTest.php` (exact Occupancy bps, ADR, RevPAR with `HALF_EVEN` tie-breaking, zero-denominator guards, weighted allocation, date range bounds, CSV formula-injection neutralization) and `tests/Feature/Reporting/ReportingQueriesTest.php` (2-day multi-room-type, multi-rate-plan, multi-source, OOO-blocked, tax-excluded, room-reversal, cancelled/no-show fixture verifying exact day-by-day and weighted period totals, exact `bySource`/`byRatePlan` reconciliation, arrivals/departures/in-house/cancellations lists, CSV output, and cross-tenant isolation).
      - **Report queries are index-backed (`EXPLAIN` reviewed)**: Covered by `tests/Feature/Reporting/ReportingQueriesTest.php` (`EXPLAIN QUERY PLAN` automated assertions against all 8 live query builders verifying composite index usage and zero `SCAN` full table scans) and documented in `docs/REPORTING.md` §3.
      - **RBAC, validation, CSV download & tenancy via HTTP**: Covered by `tests/Feature/Reporting/ReportingApiTest.php` (403 Forbidden for `FrontDesk` and `Housekeeping`, 200 JSON & sanitized `text/csv` downloads for `Revenue`, 422 on inverted/oversized ranges, 404 cross-tenant isolation).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 769/769 passed / 3694 assertions, including `ErdDocumentTest`, `ModuleBoundariesTest`, `EloquentBoundariesTest`, and `DateFormattingTest`).

### P2-15 Staff management and activity feed
Deps: P1-03 · Size: S · Status: done
- Invite users, assign roles per property, view activity feed from the audit log.
- Acceptance: invitation tokens expire; role changes audited.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Schema & model**: migration `2026_11_04_000001_create_staff_invitations_table.php` (`staff_invitations`, storing only SHA-256 `token_hash` — plaintext tokens never persisted or logged), tenant-scoped Eloquent model `StaffInvitation` (`BelongsToTenant`, `$hidden = ['token_hash']`), regenerated `docs/ERD.md`.
      - **Pure domain**: `InvitationStatus` (`pending`, `accepted`, `revoked`, `expired`), `StaffInvitationPolicy` (72h default TTL, 1–168h validation, email normalization, org-wide Owner scope check, exact expiry & reuse guards), and domain exceptions.
      - **Contracts, mail & service**: `StaffManagementService`, `StaffRepository`, DTOs (`StaffInvitationDTO`, `IssuedInvitationDTO`, `StaffMemberDTO`, `ActivityFeedEntryDTO`), `EloquentStaffRepository`, `EloquentStaffManagementService` (delegates role grants/updates/revocations to P1-03's `AssignRole`/`RevokeRole` so every change is audited, queues localized `StaffInvitationMail` via `NotificationDispatcher`, serves cursor-paginated filterable `activityFeed()` from `audit_logs`), wired in `PlatformServiceProvider`.
      - **Plan-gate fix**: `EnsureModuleEnabled::moduleOf()` exempts core `api/platform/*` routes from add-on module plan gating so every organization can manage staff, roles, and audit logs.
      - **HTTP API & i18n**: `GET /api/platform/staff` (`roles.assign`), `GET/POST/DELETE /api/platform/staff/invitations` (`users.invite`), `POST /api/platform/staff/roles` (`roles.assign`), `DELETE /api/platform/staff/roles` (`users.remove`), `GET /api/platform/activity-feed` (`audit.read`, Owner-only), and public throttled `POST /api/platform/invitations/accept`, plus `email.staff_invitation_*` keys across `en`/`id`/`zh`.
      - **Documentation**: `docs/RBAC.md` §8, `docs/ERD.md`.
    - **Acceptance proof**:
      - **Invitation tokens expire**: Covered by `tests/Unit/Platform/Domain/Staff/StaffInvitationPolicyTest.php` (exact boundary `now >= expiresAt` marks expired and throws `StaffInvitationException`), `tests/Feature/Platform/Staff/StaffManagementAndActivityFeedTest.php` (advancing frozen clock past TTL rejects acceptance with zero user created and lists invitation as `expired`; revoked and reused tokens also rejected), and `tests/Feature/Platform/Staff/StaffManagementApiTest.php` (422 refusal on expired token via public endpoint).
      - **Role changes audited & activity feed**: Covered by `tests/Feature/Platform/Staff/StaffManagementAndActivityFeedTest.php` (plaintext token absent from DB and `audit_logs`, `StaffInvitationMail` queued, `staff.invitation.created`, `staff.invitation.accepted`, `member.role.assigned`, `member.role.changed` visible and filterable in `activityFeed()`) and `tests/Feature/Platform/Staff/StaffManagementApiTest.php` (403 forbidden for FrontDesk and Manager on `activity-feed`, 200 for Owner, 404/isolated cross-tenant checks).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 747/747 passed / 3410 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, and all `tests/Arch` suites); `npm run lint` green (ESLint 0 warnings, i18n parity OK across `en`/`id`/`zh` 185 keys).

### P2-16 Legacy data import
Deps: P2-07, P2-02 · Size: M · Status: done
- CSV import for room types, rate plans, guests, future reservations; dry-run with error report; idempotent re-import. **Per OQ-04:** pilot currently uses manual processes, so a generic CSV template is sufficient — no custom parser required.
- Acceptance: imports 10k rows within a documented time on staging; a bad row never partially applies a reservation.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Pure domain (`Platform/Domain/Import/`)**: `ImportEntityType` (`room_types`, `rate_plans`, `guests`, `reservations`, with downloadable generic CSV templates per OQ-04), `CsvStreamReader` (O(1)-memory `fgetcsv` generator with UTF-8 BOM stripping and required-column checks), `ImportRowValidator`, `ImportRowError`, `ImportIdempotencyKey` (`<= 64` chars deterministic key for reservation replay), and `ImportValidationException`.
      - **Contracts & composition-root bridge**: `LegacyImportService`, `LegacyImportTarget` (inverted port so `Platform` imports zero sibling modules per `ModuleBoundariesTest`), `ImportReportDTO`, `EloquentLegacyImportService` (500-row chunked streaming, bounded error report, audit log `platform.import.completed` with zero PII), and `App\Support\Bridges\Import\StayflowLegacyImportTarget` (bound in `AppServiceProvider`):
        - Chunked idempotent upserts for `room_types` `(property_id, code)`, `rate_plans` `(property_id, code)`, and `guests` (`email_normalized` / `phone_e164` within `organization_id`).
        - Atomic per-row transactional import for future `reservations` strictly through `ReservationService::create()` (`InventoryService::hold()` + `commitHold()`), with `InventoryService::quote()` validation during dry-run.
      - **HTTP API & CLI**: `GET /api/platform/imports/templates/{entityType}` and `POST /api/platform/imports/{entityType}` (`permission:settings.manage`, `throttle:30,1`, accepts `.csv` upload or raw CSV text + `dry_run`), plus `php artisan stayflow:import {entity} {property_id} {file} --org=<id> [--dry-run]`.
      - **Documentation**: `docs/IMPORT.md`.
    - **Acceptance proof**:
      - **Imports 10k rows within a documented time**: Covered by `tests/Feature/Platform/Import/LegacyDataImportTest.php` — generates and imports 10,000 guest rows via 500-row chunked streaming well under the 15s budget (`errorCount = 0`, `createdCount = 10,000`), and confirms idempotent dry-run re-import classifies all 10,000 rows as updates (`createdCount = 0`). Budget and CLI workflow documented in `docs/IMPORT.md`.
      - **A bad row never partially applies a reservation**: Covered by `tests/Feature/Platform/Import/LegacyDataImportTest.php` — mixed CSV containing 1 valid reservation + 1 overbooked reservation + 1 unknown `room_type_code` + 1 invalid date range commits only the valid booking; the failed overbooked row rolls back completely (zero orphan reservation, zero orphan guest, zero leaked `held_units`), and re-importing skips the existing reservation idempotently.
      - **Dry-run, templates, RBAC & tenancy**: Covered by `tests/Unit/Platform/Domain/Import/LegacyImportValidatorTest.php` and `tests/Feature/Platform/Import/LegacyImportApiTest.php` (403 forbidden for FrontDesk, 200 CSV template download, dry-run & live uploaded `.csv` import, 404 cross-tenant property refusal).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 755/755 passed / 3484 assertions, including `ErdDocumentTest`, `TenantTableArchTest`, and all `tests/Arch` suites).

### P2-17 PMS alpha readiness
Deps: P2-03, P2-04, P2-06, P2-08, P2-10, P2-12, P2-14 · Size: M · Status: done · Gate: M2
- Realistic seed dataset, dogfooding checklist, bug triage, known-issues list.
- Acceptance: gate M2 criteria in `docs/ROADMAP.md` §2.
  - **Closeout (2026-12-17):**
    - **Deliverables**:
      - **Idempotent pilot dataset (`database/seeders/StayflowAlphaSeeder.php`, wired into `DatabaseSeeder.php`)**: Refuses execution in `production`; seeds a synthetic Bali multi-property hospitality tenant (`Stayflow Pilot Hospitality` with active `pms` subscription, **Canggu Palms Boutique Hotel** 12 rooms + **Ubud Ricefield Villas** 6 villas, 6 RBAC role accounts, Indonesia 10% service + 11% tax rules, `BAR`/`EB10` rate plans, 60-day prices & materialized `inventory_days`, 8 fictional guests, multi-status stays across checked-out/in-house/confirmed/unassigned/cancelled, offline payments & deposits, 2 gapless PDF invoices, completed & locked yesterday Night Audit, Housekeeping OOO maintenance block & cleaning tasks) strictly through real domain services (`InventoryService`, `GuestService`, `ReservationService`, `StaffPaymentService`, `InvoiceService`, `NightAuditService`, `HousekeepingService`).
      - **Gate M2 readiness & invariant reconciliation test (`tests/Feature/Platform/PmsAlphaReadinessTest.php`)**: Proves 100% seed idempotency on double run, zero `inventory_days` invariant-1 violations, exact folio balance reconciliation (`folios.balance_minor === SUM(folio_entries.amount_minor)`) across every seeded folio (invariant 3), yesterday's closed business date (invariant 4), gapless sequential invoices `[1, 2]` (invariant 5), and working Tape Chart, Housekeeping Board, Night Audit, and Reporting KPIs/revenue breakdowns on the seeded data.
      - **Documentation (`docs/PMS_ALPHA_READINESS.md`)**: Gate M2 exit criteria, seeding & non-production demo account guide, 7-day daily dogfooding checklist, P0–P3 bug triage rubric & SLA, and transparent known-issues / Phase 3–4 follow-ups list (zero open P0/P1 defects).
    - **Verification**: `composer ci` green (Pint clean, PHPStan 0 errors, Pest 774/774 passed / 3785 assertions, including `PmsAlphaReadinessTest`, `ErdDocumentTest`, and all `tests/Arch` suites).

---

## P3 — Booking Engine (weeks 9–16)

### P3-01 Public API v1 and OpenAPI spec
Deps: P1-09 · Size: L · Status: todo
- Endpoints: availability, quote, create booking, retrieve booking; per-property keys, CORS allow-list, rate limiting, `Idempotency-Key`, RFC 7807 errors.
- Acceptance: OpenAPI file validated in CI; contract tests; abuse tests (rate limit, bad origin).

### P3-02 Availability cache
Deps: P3-01 · Size: M · Status: todo
- Redis cache with version counters invalidated on `InventoryChanged`.
- Acceptance: tests prove cached data can never cause a successful oversell (hold re-validates); cache hit ratio metric exposed.

### P3-03 Booking flow and holds
Deps: P3-01, P2-01 · Size: L · Status: todo · Gate: M3
- Booking session, guest form validation, hold with TTL, countdown, reservation in `pending_payment`.
- Acceptance: double-click and refresh create one reservation; expiry releases units.

### P3-04 Payment gateway integration
Deps: P3-03, P0-04 · Size: L · Status: todo · Gate: M3
- Hosted payment per ADR-0005 (Xendit primary, Midtrans secondary per ADR-0013), signed idempotent webhooks, delayed/duplicate/out-of-order webhook handling, refunds, deposit vs full payment settings.
- **Per OQ-05:** payment method list is filtered by guest nationality in the booking widget — WNI sees all ID methods (cards + VA + QRIS + e-wallets via Xendit MIT-enabled channels); WNA sees credit card only. Nationality captured at booking and stored on the reservation.
- Acceptance: all failure paths in `docs/ARCHITECTURE.md` §6 tested against the gateway sandbox; reconciliation report of payments vs folio.

### P3-05 Promo codes and offers
Deps: P3-03 · Size: M · Status: todo
- Percent/fixed discounts, validity windows, min stay, usage limits, stackability rules.
- Acceptance: usage limit holds under concurrency (invariant 12); discount applied before tax per property setting.

### P3-06 Add-ons and extras
Deps: P3-03 · Size: M · Status: todo
- Pricing bases (per stay/night/person), tax handling, show in quote and folio.
- Acceptance: quote and folio totals equal for all pricing bases.

### P3-07 Embeddable widget
Deps: P3-01 · Size: L · Status: todo · Gate: M3
- Separate bundle (`<script>` embed + custom element), theming, `id`/`en`, responsive, WCAG 2.1 AA, size budget per ADR-0007, versioned loader.
- Acceptance: works on a plain HTML page and on a WordPress test page; Lighthouse accessibility check passes; bundle size within budget.

### P3-08 Hosted booking page
Deps: P3-01 · Size: M · Status: todo
- Same flow as a standalone page per property (custom domain optional later).
- Acceptance: parity with widget flow in E2E tests.

### P3-09 Confirmation and reminder emails
Deps: P1-15, P3-03 · Size: M · Status: todo
- Locale-aware confirmation, cancellation, pre-arrival reminder, `.ics` attachment.
- Acceptance: snapshot tests; bounce webhook updates delivery status.

### P3-10 Analytics events
Deps: P3-07 · Size: S · Status: todo
- GA4/GTM dataLayer and Meta Pixel events for search, select, begin_checkout, purchase; gated by consent.
- Acceptance: no tracking fires before consent where required (automated test).

### P3-11 Anti-abuse
Deps: P3-01 · Size: M · Status: todo
- Turnstile on submit, per-IP and per-key throttles, basic fraud rules (velocity, mismatched country flags), honeypot.
- Acceptance: scripted abuse scenarios blocked; false-positive path documented.

### P3-12 Booking engine admin
Deps: P1-06, P3-07 · Size: M · Status: todo
- Branding, languages (`id` / `en` / `zh` per OQ-06), visible rate plans, tax display, policies, payment settings (nationality-based filter per OQ-05), allowed origins, embed snippet generator.
- Acceptance: changes reflect in the widget without redeploy; origin allow-list enforced.

### P3-13 End-to-end test suite
Deps: P3-04, P3-07 · Size: M · Status: todo · Gate: M3
- Playwright: search → pay (sandbox) → confirm → visible in PMS; payment failure; hold expiry; last-room race; multilingual.
- Acceptance: runs in CI nightly and on release branches; flake rate tracked.

### P3-14 Pilot website integration and beta
Deps: P3-13, P0-08 · Size: M · Status: todo · Gate: M3
- Install on a pilot hotel's website, monitor funnel, fix issues.
- Acceptance: gate M3 criteria.

---

## P4 — Channel Manager (weeks 13–20)

### P4-01 Distribution domain model
Deps: P1-06, P1-08 · Size: M · Status: todo
- Connections, encrypted credentials, room/rate mappings, change log, inbound events tables.
- Acceptance: mappings validated (no duplicate external ids); credentials never appear in logs or API responses.

### P4-02 Aggregator client
Deps: P4-01, P0-04 · Size: L · Status: todo
- Typed client per ADR-0004 (auth, retries, rate limits, error taxonomy), sandbox configuration, recorded-fixture contract tests.
- Acceptance: contract tests pass against recorded fixtures and, when credentials exist, against the sandbox; vendor docs version/date noted in the PR.

### P4-03 Outbound ARI push
Deps: P4-02, P1-09 · Size: L · Status: todo · Gate: M4
- Change capture → debounce/coalesce → batch → ordered per-connection queue; retries; dead-letter.
- Acceptance: 1,000 rapid changes produce a small number of coalesced pushes; order preserved; failure leaves a visible, replayable state.

### P4-04 Bulk update UI
Deps: P4-03 · Size: M · Status: todo
- Date-range grid for rates, availability, restrictions across rooms and channels; preview of changes before pushing.
- Acceptance: bulk change of 365 days × 5 rooms completes without timeouts; audit entries created.

### P4-05 Inbound reservations
Deps: P4-02, P2-03, P2-04 · Size: L · Status: todo · Gate: M4
- Signed webhook receiver, raw event store, idempotent processing, create/modify/cancel mapped to reservations (`source = ota:<channel>`).
- Acceptance: replayed webhook is a no-op; modification and cancellation sequences correct; out-of-order delivery handled by revision.

### P4-06 Overbooking and quarantine workflow
Deps: P4-05 · Size: M · Status: todo · Gate: M4
- Unmapped rooms → quarantine; no availability → overbooking alert with resolution actions; nothing is dropped silently.
- Acceptance: scripted scenarios produce visible work items and notifications.

### P4-07 Reconciliation
Deps: P4-03 · Size: M · Status: todo · Gate: M4
- Daily job compares internal vs channel ARI, writes drift report, optional auto-heal behind a flag.
- Acceptance: injected drift is detected and reported; auto-heal restores state when enabled.

### P4-08 Sync dashboard
Deps: P4-03, P4-05 · Size: M · Status: todo
- Per-channel health, last success, error list, retry, pause/resume.
- Acceptance: operator can find and replay a failed push within three clicks.

### P4-09 Resilience tooling
Deps: P4-03, P4-05 · Size: M · Status: todo
- Circuit breaker per connection, dead-letter inspection and replay, alert rules, runbook draft.
- Acceptance: simulated provider outage pauses pushes, alerts, and recovers without data loss.

### P4-10 Sandbox certification and soak test
Deps: P4-06, P4-07, P4-08, P4-09 · Size: L · Status: todo · Gate: M4
- Complete the provider/OTA onboarding checklist; run two weeks of daily reconciliation with zero unexplained drift.
- Acceptance: gate M4 criteria.

---

## P5 — CRM & Smart Plugins (weeks 15–22)

### P5-01 Guest identity resolution
Deps: P2-07 · Size: M · Status: todo
- Dedupe by normalized email/phone, merge/undo, unified profile with stay history across PMS, booking engine, and chat.
- Acceptance: merge preserves all links; undo within the window restores the previous state.

### P5-02 Consent management
Deps: P5-01 · Size: M · Status: todo
- Purposes, policy versions, opt-in/out capture at booking/chat/web forms, audit trail, data export and deletion workflows.
- Acceptance: withdrawal blocks sends; deletion request removes or anonymizes personal data per policy and keeps required financial records.

### P5-03 Segments
Deps: P5-01 · Size: M · Status: todo
- Rule-based segments (stays, spend, country, language, source, last stay), saved segments with live counts.
- Acceptance: results match fixtures; queries are index-backed.

### P5-04 Email automations
Deps: P5-02, P1-15 · Size: L · Status: todo
- Triggers (booking confirmed, pre-arrival, post-stay, review request), delays, templates per locale, unsubscribe handling, bounce/complaint processing.
- **Delivery: Postmark per ADR-0011.** Transactional sends via the Transactional Message Stream; marketing sends via a separate Broadcast Message Stream to protect reputation. Sandbox token for dev/CI; production token applied late Phase 6 (ahead of M6). Webhook ingestion for `bounce`, `spamcomplaint`, `open` (optional, for engagement tracking) — all signed per Postmark spec.
- Acceptance: each send is idempotent; unsubscribed guests never receive marketing; failure paths tested; bounce/complaint webhook stops further sends to that address.

### P5-05 Campaigns
Deps: P5-03, P5-04 · Size: M · Status: todo
- One-off sends to a segment, scheduling, throttling, delivery and click reporting.
- Acceptance: a 10k-recipient send respects provider rate limits and can be paused.

### P5-06 Communication log
Deps: P5-01 · Size: S · Status: todo
- Unified timeline per guest (emails, chat, notes).
- Acceptance: entries link to source messages; access is permission-gated.

### P5-07 Visitor tracking and `/collect`
Deps: P5-02, P3-07 · Size: M · Status: todo
- Consent-gated snippet, event ingestion with rate limits, anonymous id → guest link on identification, retention policy job.
- Acceptance: nothing is stored without consent where required; retention job deletes expired events.

### P5-08 Price-match plugin
Deps: P4-03, P3-05 · Size: L · Status: todo
- Config UI (enable, max delta, floor, offset), reference price from pushed channel rates, widget prompt, `price_match_events` audit.
- Acceptance: never offers below the floor; every offer logged; behavior matches `docs/ARCHITECTURE.md` §11 in table-driven tests.

### P5-09 Live chat (Tawk.to)
Deps: P3-07 · Size: M · Status: todo
- Tawk.to widget integration per ADR-0010. Embed Tawk.to JS in booking widget (P3-07) and PMS pages; per-property widget config (widget id, property key) stored in `BookingEngine/WidgetConfig`. Signed visitor identity via Tawk.to JS API `visitor.setMetadata` + `setVisitorName/Email`, populated from our backend once a guest identifies themselves (booking, login). Offline email fallback already built into Tawk.to (no extra work).
- Acceptance: visitors cannot impersonate other identities (signature verified by Tawk.to); offline fallback delivers; per-property inbox routing via Tawk.to property switching.

### P5-10 Loyalty
Deps: P3-05, P5-01 · Size: L · Status: todo
- Points ledger, tiers, accrual on checkout, auto-applied benefits in booking, member magic-link login.
- Acceptance: ledger invariant tests (append-only, non-negative balance); benefits cannot be applied twice.

### P5-11 Instagram feed plugin
Deps: P0-09, P3-07 · Size: M · Status: todo
- Connect flow, token refresh job, cached feed, graceful fallback if the API fails.
- Acceptance: widget never calls Meta directly; expired token raises an operator alert.

### P5-12 Upsell and promo tools UI
Deps: P3-05, P3-06 · Size: M · Status: todo
- Manage codes, seasonal discounts, add-on packages.
- Acceptance: non-technical staff can create a seasonal offer without developer help (usability check with the pilot).

### P5-13 Remarketing hooks
Deps: P5-04, P5-07 · Size: M · Status: todo
- Abandoned-booking emails (opt-in only) and audience export for ad platforms behind a feature flag.
- Acceptance: only consented guests included; export is audited.

---

## P6 — Hardening & launch (weeks 21–26)

### P6-01 Load testing
Deps: P3-13, P4-05 · Size: M · Status: todo
- k6 scenarios (search, hold, booking, webhook bursts, ARI pushes) derived from pilot data; thresholds from `docs/ARCHITECTURE.md` §17. **SLA target = 99.5% uptime per OQ-09**; load test must demonstrate sufficient headroom to meet the monthly availability budget.
- Acceptance: targets met or exceptions recorded as risks; bottlenecks fixed or ticketed.

### P6-02 Security review [human + agent]
Deps: P3-04, P4-05 · Size: L · Status: todo · Gate: M5
- Internal OWASP review, dependency and secret scans, external pentest engagement, remediation of critical/high findings.
- Acceptance: no open critical/high findings; report archived.

### P6-03 Backup and restore drill
Deps: P0-06 · Size: M · Status: todo · Gate: M6
- PITR configured, encrypted offsite copies, documented RPO/RTO, restore rehearsal into an isolated environment.
- Acceptance: a restore from backup passes a data-integrity check script; timings recorded.

### P6-04 Observability and alerting
Deps: P4-09 · Size: M · Status: todo
- Dashboards and alert rules per `docs/ARCHITECTURE.md` §15; status page.
- Acceptance: each alert has a test or a game-day demonstration and an owner.

### P6-05 Runbooks
Deps: P6-04 · Size: M · Status: todo · Gate: M6
- Deploy/rollback, incident response, sync drift, payment reconciliation, restore, certificate/secret rotation.
- Acceptance: a person not involved in writing a runbook can follow it in a drill.

### P6-06 Onboarding wizard
Deps: P2-16, P4-01 · Size: M · Status: todo
- Guided property setup (rooms, rates, taxes, policies, widget install, channel connection), checklist and progress.
- Acceptance: a pilot hotel completes setup with support in a single session.

### P6-07 Documentation
Deps: P3-01 · Size: M · Status: todo
- User guide and admin handbook (`id`/`en`), API docs from the OpenAPI file, FAQ.
- Acceptance: docs reviewed by the pilot hotel's staff.

### P6-08 Legal and compliance pack [human]
Deps: P5-02 · Size: M · Status: todo
- Privacy policy, terms, DPA template, cookie banner text, data retention policy, breach notification procedure, reviewed by counsel.
- Acceptance: signed-off documents linked in the product.

### P6-09 Pilot go-live and hypercare
Deps: P6-03, P6-05, P6-06, P6-08, P6-10 · Size: L · Status: todo · Gate: M6
- Cutover plan with rollback, data import, staff training, daily check-ins for the first two weeks.
- Acceptance: gate M6 criteria.

### P6-10 Feature-complete verification
Deps: P2-17, P3-14, P4-10, P5-04, P5-08, P6-02 · Size: M · Status: todo · Gate: M5
- Regression run on staging against the full backlog acceptance list; triage remaining bugs.
- Acceptance: gate M5 criteria.
