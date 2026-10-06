# ShopFlow API v1

Base: `http://127.0.0.1:8010/api/v1` (local). JSON only; send `Accept: application/json`. Authenticated routes: `Authorization: Bearer <token>`.

Envelope — success: `{"success":true,"message":"...","data":{}}` · error: `{"success":false,"message":"...","errors":{}}`.

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | /health | no | `{status:"ok",version:"v1"}` |
| POST | /auth/login | no | body `email`, `password`, optional `device_name`. 200 → `data:{token,token_type:"Bearer",user:{id,name,email}}`. 401 bad credentials, 422 validation, 429 after 5 attempts/min per email+IP |
| GET | /auth/me | yes | `data:{user}` — user = `{id,name,email,company_id,roles[],permissions[],stores[]}` (also returned by login). roles/permissions are UI hints only |
| POST | /auth/logout | yes | revokes the current token |
| GET | /stores | `stores.view` | stores the user may work in (Super Admin: all; `stores.access_all`: all of own company; else assigned via store_user) |
| GET | /stores/{store} | `stores.view` + store scope | 403 same company not assigned · 404 other company/unknown |
| PATCH | /stores/{store} | `stores.update` + store scope | body any of `name`, `code` (unique per company, alpha_dash), `address`, `phone`, `is_active` |

| GET | /categories | `products.view` | query `q` (name contains, literal), `is_active` (0/1), `page`, `per_page` (1–100, default 20). Sorted by sort_order, name |
| POST | /categories | `products.create` | body `name` (required, ≤120, unique per company), `description` (≤500, nullable), `is_active`, `sort_order` (0–65535). 201 |
| GET | /categories/{id} | `products.view` | |
| PATCH | /categories/{id} | `products.update` | any of the create fields |
| DELETE | /categories/{id} | `products.delete` | hard delete (TASK-006 will block when products reference it) |

| GET | /brands | `products.view` | query `q`, `is_active`, `page`, `per_page` (1–100). Sorted by name |
| POST | /brands | `products.create` | body `name` (required, ≤120, unique per company), `description` (≤500, nullable), `is_active`. 201 |
| GET | /brands/{id} | `products.view` | |
| PATCH | /brands/{id} | `products.update` | any of the create fields |
| DELETE | /brands/{id} | `products.delete` | hard delete (TASK-006 will block when products reference it) |

Store resource: `{id,company_id,name,code,address,phone,is_active}`.
Brand resource: `{id,name,description,is_active,created_at,updated_at}`.
Category resource: `{id,name,description,is_active,sort_order,created_at,updated_at}`.

## Lists (pagination)
`data = {"items": [...], "meta": {"current_page", "per_page", "total", "last_page"}}`.

## Company-scoped resources
Catalog resources (categories, later brands/products/...) belong to the user's company; `company_id` in the body is ignored. Super Admin (no company) must send header `X-Company-Id: <id>`, otherwise 403. Another company's record → 404.

## Authorization rules
- Every route with `{store}` uses the `store.access` middleware (scope) + a Policy/Gate (permission).
- Permission catalog & role matrix: `backend/app/Support/Authorization/PermissionCatalog.php`.

Tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 43200 = 30 days); expired/revoked ⇒ 401.
