# Coding Conventions

_Observed in the code, checked 2026-12-24._

## General

- English identifiers and comments. User-facing text is English and Vietnamese: add keys to both languages (i18n.md).
- Every non-obvious rule is explained in a short docblock at the class/method that enforces it, often citing the ADR/TASK id.
- Small helpers in `App\Support` (backend) and `core/` (Flutter) are reused instead of re-implemented (money, phone, pagination, API request).

## PHP / Laravel

- PHP 8.3+ syntax (readonly promoted props, enums, match, attributes `#[Fillable]`/`#[Hidden]` on models).
- Pint (Laravel preset) + Larastan level 5 must pass; prefer imports over FQCNs (Pint converts them).
- Models: `casts()` method, typed relations with generics docblocks, `@property` for enum/cast columns Larastan cannot infer.
- Codes for documents/customers are derived from the id after insert: `CUS-000001`, `ADJ-000001`, `TRF-000001`.
- Business writes inside `DB::transaction`; parent rows locked with `lockForUpdate()` when invariants span rows.

## Flutter / Dart

- `dart format` + `flutter analyze` (flutter_lints) must pass.
- Models hand-written with `factory X.fromJson` and `toJson()` on input classes (`ProductInput`, `CustomerInput`, …); blank strings sent as `null`.
- State: `AsyncNotifierProvider` for lists (with `refresh()` using `copyWithPrevious`), `FutureProvider.family` for details, plain `Provider` for repositories; mutations throw `ApiException` for the UI to show.
- Widgets show loading / empty / error (with Retry) via `StateMessage`; permission checks (`user.can(...)`) only hide UI.
- Test keys on important inputs (`Key('product-sku')`, `Key('pos-code')`).

## API

- Routes under `/api/v1`; company resources top-level (`apiResource`), store resources nested under `stores/{store}` behind `store.access`.
- Index endpoints accept `q`, `is_active`, `per_page` (1–100) via `CatalogIndexRequest`-style requests; sort keys are whitelisted.
- Responses through `ApiResponse::success|created|paginated|error` and API Resources (never raw models).
- Product API keeps default-variant shortcut fields; new fields are additive (no breaking changes).

## Validation

- FormRequests; shared rules in traits (`ProductRules`, `CustomerRules`); normalisation in `prepareForValidation` (phone, email).
- Company-bound uniqueness/existence with explicit `where('company_id', …)`; uniques include soft-deleted rows.
- Update requests return `Gate::inspect(...)` from `authorize()` so foreign records stay 404.
- Business-rule failures inside Actions: `ValidationException` (422) or `ConflictHttpException` (409).

## Error Handling

- 401 unauthenticated, 403 permission/store scope, 404 missing or other company, 405 immutable documents, 409 conflicts (stock, in-use lookups, state machine), 422 validation, 429 throttle.
- Never expose SQL/stack traces; `InsufficientStockException` carries `errors.stock[]` shortages.

## Testing

- Backend: PHPUnit feature tests per endpoint group (`tests/Feature/Api/V1/<Area>`), admin Livewire tests (`tests/Feature/Admin`, base `AdminTestCase::loginToPanel`), unit tests for pure helpers (`tests/Unit`). Helper trait `CreatesUsersWithRoles`; `RefreshDatabase` on MariaDB `shopflow_testing`.
- Each feature tests: happy path, validation, permission per role, store scope (403), other company (404), immutability/state rules.
- Concurrency verified manually with two `tinker` processes for stock and transfers (not automated).
- Flutter: fake repositories implementing the domain interface, `ProviderScope` overrides, widget tests per screen; shared vectors for pricing.

## Naming

- PHP: `CreateX`/`UpdateX`/`ManageX` actions, `XController`, `StoreXRequest`/`UpdateXRequest`, `XResource`, `XPolicy`; enums in `App\Enums`.
- DB: snake_case plural tables, `*_id` FKs, explicit short index names when the default exceeds 64 chars.
- Dart: `snake_case.dart` files, `XRepository` (abstract) + `XRepositoryImpl`, `XRemoteDataSource`, `xControllerProvider`, `XPage`, `XDialog`.

## File Structure

- Backend: `app/{Actions/<Area>, Enums, Exceptions, Filament/{Resources/<Plural>/{Pages,Schemas,Tables,RelationManagers}, Support}, Http/{Controllers/Api/V1, Requests/<Area>, Resources, Middleware}, Models/{Concerns}, Policies, Pricing, Rules, Services, Support}`.
- Flutter: `lib/{core, shared/widgets, features/<feature>/{data, domain, presentation}}`; tests mirror under `test/features/<feature>`.
