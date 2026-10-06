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

Store resource: `{id,company_id,name,code,address,phone,is_active}`.

## Authorization rules
- Every route with `{store}` uses the `store.access` middleware (scope) + a Policy/Gate (permission).
- Permission catalog & role matrix: `backend/app/Support/Authorization/PermissionCatalog.php`.

Tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 43200 = 30 days); expired/revoked ⇒ 401.
