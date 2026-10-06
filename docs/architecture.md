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
- Lists: `ApiResponse::paginated()` → `data: {items: [...], meta: {current_page, per_page, total, last_page}}` (decided TASK-004).
- Company scope: `App\Support\CompanyContext::id($request)` — user's company, or `X-Company-Id` for Super Admin. Never take company_id from the request body. Policies return `Response::denyAsNotFound()` for other companies' records; FormRequests return `Gate::inspect(...)` (a Response, not bool) to keep that 404.
- Money: **integer VND** everywhere — DB unsigned BIGINT, PHP int, JSON int, Dart int (ADR-013). Validate with `integer`; format only in UI (`core/utils/money.dart` `formatVnd`/`parseVnd`). Future percentage maths (discount/tax) must round to whole VND explicitly in one place.
- Status codes: 200/201/204, 401, 403, 404, 409 (conflict, e.g. stock), 422, 429, 500.

## Authorization
`Role → Permission → Policy/Middleware → Controller` (ADR-011).
- Catalog: `App\Support\Authorization\PermissionCatalog` (roles, permissions, matrix) → synced by idempotent `RolesAndPermissionsSeeder`.
- Every permission is a Gate ability (`$user->can('products.create')`, route middleware `can:products.create`). Super Admin bypass only in `Gate::before` (AppServiceProvider).
- Store scope: `User::canAccessStore()` / `accessibleStores()`; routes with `{store}` must use `store.access` middleware (`EnsureStoreAccess`): other company → 404, same company unassigned → 403. Owner gets all company stores via `stores.access_all`.
- Never check role names in feature code; check permissions.
- Catalog (categories, brands, products, variants, units) uses `products.*` permissions — no separate `categories.*` (ADR-012).
- Lookups referenced by products (category/brand/unit) use `HasCatalogProducts` + `Actions\Catalog\DeleteCatalogLookup` (locks row, 409 if used, FK restrict as backstop).
- Catalog building blocks (reuse, don't copy): model trait `Models\Concerns\BelongsToCompanyCatalog` (`forCompany`, `nameContains`), `Policies\CompanyCatalogPolicy` (extend it), `Http\Requests\CatalogIndexRequest` (q / is_active / per_page).

## Products & variants (ADR-014)
- Product = shared data; `ProductVariant` = sellable unit (SKU, price, cost). Every product has exactly one **active default** variant.
- All writes go through `Actions/Products/{CreateProduct,UpdateProduct,ManageVariants}` (transaction + `lockForUpdate` on the product row). Never write `is_default` directly.
- API/admin keep `sku`/`price`/`cost_price` on the product as a shortcut to the default variant.
- Barcode validation: `App\Rules\Barcode` (charset + GTIN check digit via `App\Support\Gtin`); POS lookup: `VariantLookupController` (`/variants/lookup`). Flutter: `ProductRepository.lookupByCode()` (scanner UI comes with POS, TASK-014).
- Tests: `Product::factory()->create(['sku'=>…,'price'=>…])` still works — the factory moves those fields to the default variant.

## Customers (TASK-013)
- `customers.*` permissions: Cashier view + create (at the till), Manager/Owner all. `CustomerPolicy` extends `CompanyCatalogPolicy` with `$permission = 'customers'`.
- Phone: `App\Support\Phone::normalize()` (digits, +84/84 → 0) applied in the request (`prepareForValidation`, so uniqueness checks the stored form) and in the model mutator; `normalizeForSearch()` for partial "+84 …" input.
- Customer code `CUS-000001` is assigned in the model `created` event (`assignCode()`), so API, admin and seeders all get it. DatabaseSeeder no longer uses `WithoutModelEvents`.

## Admin panel (Filament 5, ADR-015)
- Panel: `app/Providers/Filament/AdminPanelProvider.php`, path `/admin`, tenant `Company` (URL `/admin/{company}`), ownership relationship `company`. `User` implements `FilamentUser` (`canAccessPanel`: Super Admin or `admin.access`) and `HasTenants` (own company; Super Admin: all).
- Resources in `app/Filament/Resources/<Plural>/` (Resource, Pages, Schemas/<X>Form, Tables/<X>Table). Filament calls the same Policies as the API.
- Tenant safety: global tenant scope applies inside the panel only. Use `scopedUnique()` / `scopedExists()` (never `unique()`/`exists()` for company data); relationship pickers (CheckboxList/Select) also need a server-side rule that ids belong to `Filament::getTenant()`.
- Product edit page: `VariantsRelationManager` (create/edit/delete via ManageVariants; rule errors → danger notification; no bulk actions). Create/Edit product pages call Create/UpdateProduct (`handleRecordCreation/Update`).
- Stock transfers admin: create = send (source must be accessible, re-checked server-side), view page with Receive (prefilled repeater) / Cancel actions gated by `StockTransferPolicy::receive/cancel`; list shows transfers touching the user's stores. Variant select shared: `Filament/Support/VariantPicker`.
- Stock adjustments admin: list/create(repeater, change or count)/view, no edit; create page re-checks the posted store server-side and turns 409/422 into danger notifications.
- Inventory admin: read-only `Inventories` (Stock) and `InventoryTransactions` (Stock ledger) resources, store-scoped via `Filament/Support/StoreScope` (also used by StoreResource).
- Guarded deletes (category/brand/unit) go through `DeleteCatalogLookup` via `Filament/Support/CatalogLookup::deleteAction()`; no bulk delete for them. Products: soft delete + restore, no force delete.
- Assets: published by `php artisan filament:upgrade` (composer post-autoload-dump), git-ignored.
- Tests: `tests/Feature/Admin/AdminTestCase` (`loginToPanel()` sets tenant + boots panel); Livewire `Livewire::test(Page::class)`.

## Inventory (ADR-016, ADR-017)
- `App\Services\InventoryService::move(Store, InventoryTransactionType, list<StockLine>, ?reference, ?user, ?note)` is the **only** writer of `inventories.quantity`. It: merges duplicate lines → `insertOrIgnore` missing rows → `lockForUpdate` rows ordered by variant id → for decreases checks all lines and throws `InsufficientStockException` (409, all shortages) before writing → updates quantities and writes one immutable `InventoryTransaction` per variant. Joins the caller's DB transaction (checkout).
- Untracked products (`track_inventory=false`) are skipped. Variants of another company → `InvalidArgumentException` (programming error).
- DB backstop: `inventories.quantity` is UNSIGNED (strict mode rejects negatives). Ledger model throws on update/delete.
- Verified with two concurrent processes (stock 1, two sales): the second waits for the lock, then gets 409; final stock 0, one sale row.
- Stock adjustments: `Actions/Inventory/CreateStockAdjustment` (validates tracked company variants → `InventoryService::lockedQuantities()` → counts become deltas under the lock → `move(AdjustmentOut)` then `move(AdjustmentIn)` with the adjustment as reference → item rows from the ledger rows). Same action from API and Filament.
- Stock transfers (ADR-018): `Actions/Inventory/{SendStockTransfer,ReceiveStockTransfer,CancelStockTransfer}`. Send = `transfer_out` at source; receive/cancel lock the transfer row FOR UPDATE and require `in_transit` (409 otherwise) → `transfer_in` at destination (received qty) or back at source (cancel). Verified with two concurrent receives: second → 409, stock added once. Shared variant validation: `Actions/Inventory/Concerns/ValidatesStockVariants`.
- Polymorphic references use `Relation::morphMap` aliases (AppServiceProvider) — register each new reference model there.

## Inventory & checkout
See CLAUDE.md §2. Row locking: `Inventory::where(...)->lockForUpdate()` inside `DB::transaction`, lock in deterministic order (by id) to avoid deadlocks; retry on deadlock (`DB::transaction($fn, 3)`).

## Flutter
- Shared: `core/network/api_request.dart` (`apiRequest<T>()` → envelope data or ApiException), `core/network/paginated.dart`.
- Thin CRUD features may merge DataSource into Repository and skip UseCases. Widgets still only talk to Riverpod.
- Simple catalog resources (categories, brands) share `features/products`: `domain/catalog.dart` (CatalogItem, CatalogInput, CatalogRepository<T>), `data/catalog_api_repository.dart`, `presentation/catalog_controller.dart`, `catalog_list_page.dart`, `catalog_form_dialog.dart`. A new simple resource = model + provider pair + page wrapper in `catalog_pages.dart` (units uses it). Products are richer: `product_remote_data_source` → `product_repository_impl` → `ProductsController` (filters + load-more pagination) → `ProductsPage` / `ProductFormPage` (full-page form, fixed bottom Save). Shared widgets live in `lib/shared/widgets/` (StateMessage).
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
