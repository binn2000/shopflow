# Architecture

Summary lives in [../CLAUDE.md](../CLAUDE.md) §2. This file holds the details and registries.

## Backend layering
```
Request → Middleware → FormRequest → Controller → Action/Service → Eloquent Model → DB
```
- Controller: authorize, call one Action/Service, return Resource via response helper. No business logic.
- Action: one use case (`CheckoutOrderAction`). Service: shared domain logic (`InventoryService`). Repository only when query logic is reused/complex.
- Events fire after commit; listeners/jobs do non-critical work.
- PHP 8.5 / Laravel 13.

## API conventions
- Prefix `/api/v1`. Bearer Sanctum token. JSON only (`Accept: application/json` enforced).
- Envelope: success `{success:true,message,data}`; error `{success:false,message,errors}`.
- Lists: paginated `data` with `meta`/`links` (decide format in TASK-001 and keep consistent).
- Money: integer minor units or `decimal(14,2)` — decide in TASK-006 (one choice for the whole project, record as ADR).
- Status codes: 200/201/204, 401, 403, 404, 409 (conflict, e.g. stock), 422, 429, 500.

## Authorization
`Role → Permission → Policy/Middleware → Controller` (ADR-011).
- Catalog: `App\Support\Authorization\PermissionCatalog` (roles, permissions, matrix) → synced by idempotent `RolesAndPermissionsSeeder`.
- Every permission is a Gate ability (`$user->can('products.create')`, route middleware `can:products.create`). Super Admin bypass only in `Gate::before` (AppServiceProvider).
- Store scope: `User::canAccessStore()` / `accessibleStores()`; routes with `{store}` must use `store.access` middleware (`EnsureStoreAccess`): other company → 404, same company unassigned → 403. Owner gets all company stores via `stores.access_all`.
- Never check role names in feature code; check permissions.

## Inventory & checkout
See CLAUDE.md §2. Row locking: `Inventory::where(...)->lockForUpdate()` inside `DB::transaction`, lock in deterministic order (by id) to avoid deadlocks; retry on deadlock (`DB::transaction($fn, 3)`).

## Flutter
```
Widget → Riverpod (Notifier/AsyncNotifier) → UseCase → Repository → DataSource → Dio → API
```
Core: Dio client + auth interceptor (token from secure storage, 401 → logout), error mapper from envelope, GoRouter with auth redirect.

## Cache registry (add an entry before adding any cache)
| Key | TTL | Invalidation | Task |
|---|---|---|---|
| _(none yet)_ | | | |

## Jobs registry
| Job | Queue | tries/backoff | Idempotency | Task |
|---|---|---|---|---|
| _(none yet)_ | | | | |

## Broadcast events registry
| Event | Channel | Payload | Task |
|---|---|---|---|
| _(none yet)_ | | | |
