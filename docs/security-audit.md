# Security audit (TASK-032, 2026-12-17)

Scope: Laravel API, Filament admin, realtime, exports, Flutter client configuration. Method: dependency audit, route-by-route authentication/store-scope sweep (automated, `tests/Feature/Security/SecurityAuditTest.php`), code search for raw SQL / mass assignment / unescaped output, configuration review.

## Findings and status

| # | Finding | Severity | Status |
|---|---|---|---|
| 1 | `composer audit`: ~100 advisories in laravel/framework (< 13.46), filament (< 5.12.1), symfony/*, guzzle (high), livewire, predis, league/*, pint | High | **Fixed**: `composer update` within constraints (Laravel 13.48, Filament 5.12.6, Guzzle 8.8, Reverb 1.15, Livewire 4.4.13…); `composer audit` now reports none. The earlier Guzzle 8→7 downgrade (ADR-024) is no longer needed. |
| 2 | API responses had no `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, and no `no-store` | Low | **Fixed**: `ApiSecurityHeaders` middleware (not applied to export downloads' cache header). |
| 3 | PHPUnit ran at the 128 MB CLI limit and crashed after the upgrade | Info | **Fixed**: `memory_limit=512M` in `phpunit.xml`. |
| 4 | `.env.example` is development-oriented: `APP_DEBUG=true`, `LOG_LEVEL=debug`, `CORS_ALLOWED_ORIGINS=*` | Medium for production | **Open, deployment checklist (TASK-034)**: set `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `CORS_ALLOWED_ORIGINS=<the web app origin>`, `SESSION_ENCRYPT=true`, HTTPS only. API errors are already sanitised even with debug on (tested). |
| 5 | Flutter dependencies: 15 locked behind newer versions; no automated advisory scan | Low | **Open**: run `flutter pub upgrade` and add a pub scan in CI (TASK-033). |
| 6 | No FCM/Firebase credentials, no `.env`, keys or keystores are tracked in git | — | Verified clean. |

## Verified controls (automated)

- Every `/api/v1` route except `health` and `auth/login` answers 401 to guests; the signed export download is protected by the signature.
- Every `/stores/{store}/…` route answers 403/404 for another company's store and for an unassigned store (Cashier).
- Another company's products are 404 for read/update/delete; `company_id`, `is_active`, `roles` in a profile body are ignored.
- A deactivated user's existing token stops working and is revoked.
- Login: identical answer for unknown email and wrong password, throttled (429 even for the right password while throttled).
- A 500 never leaks SQL, paths, class names or secrets even with `APP_DEBUG=true`; responses never contain password hashes or tokens.
- Malformed input (SQL-ish strings, bad dates, wrong types) → 422/200 without side effects.
- Code search: all raw SQL uses constants or bindings; `forceFill` only on validated or server-built data; no `{!! !!}` in Blade; no `$guarded = []`.

## Residual risks / recommendations

1. Production hardening list in finding 4 must be applied at deployment.
2. Add `composer audit` and a Flutter dependency check to CI so advisories fail the build.
3. Consider token abilities / shorter expiry (30 days today) and a per-device token list if staff devices get lost.
4. Rate-limit more write endpoints (only login/approvals/exports are limited today).

## Accepted advisory (2026-12-24)
`PKSA-fzw3-cjhk-3239` (openspout ≤ 5.16.0, memory exhaustion when reading a crafted XLSX/ODS) is ignored in `backend/composer.json`: ShopFlow reads no spreadsheets (exports are its own CSV writer), and `filament/actions` requires openspout ^4.23, which has no patched release. **Remove the entry** as soon as Filament allows a patched version, and do not add spreadsheet imports before that.
