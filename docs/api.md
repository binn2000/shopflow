# ShopFlow API v1

Base: `http://127.0.0.1:8010/api/v1` (local). JSON only; send `Accept: application/json`. Authenticated routes: `Authorization: Bearer <token>`.

Envelope — success: `{"success":true,"message":"...","data":{}}` · error: `{"success":false,"message":"...","errors":{}}`.

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | /health | no | `{status:"ok",version:"v1"}` |
| POST | /auth/login | no | body `email`, `password`, optional `device_name`. 200 → `data:{token,token_type:"Bearer",user:{id,name,email}}`. 401 bad credentials, 422 validation, 429 after 5 attempts/min per email+IP |
| GET | /auth/me | yes | `data:{user}` |
| POST | /auth/logout | yes | revokes the current token |

Tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 43200 = 30 days); expired/revoked ⇒ 401.
