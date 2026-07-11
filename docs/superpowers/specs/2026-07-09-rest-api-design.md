# REST API v1 — Design

**Date:** 2026-07-09
**Status:** Approved
**Goal:** Expose the full fintrax feature set over a versioned REST API so native Android/iOS apps can integrate. Web (Livewire) app behavior unchanged.

## Decisions

| Question | Decision |
|---|---|
| Auth mechanism | Laravel Sanctum personal access tokens (new dependency — approved) |
| Scope | Full parity: accounts, categories, transactions (incl. transfers), loans + payments + date extensions, budgets, dashboard |
| Business logic | Extract shared `app/Actions/*` classes; Livewire components and API controllers both call them |
| Auth scope | Full auth via API: register, login, logout, forgot-password, verification resend |
| 2FA | TOTP challenge flow in login. Dormant today (`Features::twoFactorAuthentication()` not enabled in `config/fortify.php`) but correct if enabled later |
| Passkeys | Web-only, out of scope for API v1 |

## Architecture

```text
routes/api.php                        /api/v1 group, throttling + auth:sanctum
app/Http/Controllers/Api/V1/          thin controllers: Auth*, Account, Category,
                                      Transaction, Loan, LoanPayment,
                                      LoanExtension, Budget, Dashboard
app/Http/Requests/Api/V1/             Form Requests (validation)
app/Http/Resources/                   API Resources (JSON shape)
app/Actions/                          extracted domain actions (see below)
```

- Only new composer dependency: `laravel/sanctum`.
- Bearer tokens via `auth:sanctum`. One token per `device_name`; re-login with same device name replaces the old token. Logout revokes current token only.
- Policies reused as-is for ownership authorization.
- Observers keep running (account balance sync, loan auto-settle) — API writes go through the same models.
- Versioned from day one (`/api/v1/...`). Responses via Eloquent API Resources; errors as standard Laravel JSON.
- `Accept: application/json` forced by middleware on the api group so exceptions always render JSON.

## Auth

### Endpoints (public, throttled)

| Method | URI | Purpose |
|---|---|---|
| POST | `/api/v1/auth/register` | Reuses Fortify `CreateNewUser` action. Returns 201 + token (email unverified). |
| POST | `/api/v1/auth/login` | `email` + `password` + `device_name`. Returns token, or `two_factor_required` response. |
| POST | `/api/v1/auth/two-factor` | Challenge token + TOTP or recovery code → real token. |
| POST | `/api/v1/auth/forgot-password` | Sends standard reset email; reset form stays on web. |
| POST | `/api/v1/auth/verification/resend` | Resends verification email (authed, unverified allowed). |

### Endpoints (authed)

| Method | URI | Purpose |
|---|---|---|
| GET | `/api/v1/auth/me` | Current user profile + verified status. |
| POST | `/api/v1/auth/logout` | Revokes current token only. |

### Flow rules

- **Tokens:** plain Sanctum tokens, no expiry (personal app; revocable per device).
- **Email verification:** register via API → unverified account → email link opens web verify page. All data endpoints require verified email; until then API returns 403 with `code: email_unverified`.
- **2FA:** login checks `two_factor_confirmed_at`. If set, respond with a short-lived challenge token (5 min TTL, single `two-factor-challenge` ability) instead of a real token; `/auth/two-factor` verifies TOTP/recovery code and swaps it for a real token. Currently dormant since the Fortify feature is disabled — no lockout risk.
- **Password reset:** API only triggers the email. Password change revokes all tokens.
- **Rate limits:** `throttle:5,1` on login, two-factor, forgot-password; `throttle:60,1` on everything else.

## Resource Endpoints

All under `/api/v1`, behind `auth:sanctum` + verified check. Ownership enforced by existing policies. Other users' record IDs return 404 (not 403) to avoid ID probing.

### Accounts
`GET|POST /accounts` · `GET|PUT|DELETE /accounts/{id}`
- Delete blocked when transactions exist → 409 + `code: account_has_transactions` (same rule as web).

### Categories
`GET|POST /categories` · `PUT|DELETE /categories/{id}`
- `?type=income|expense` filter.
- System categories not deletable (403 via policy, same as web).

### Transactions
`GET|POST /transactions` · `GET|PUT|DELETE /transactions/{id}`
- List filters mirror web: `search`, `type`, `category_id`, `account_id`, `date_from`, `date_to`, `sort`, `direction`, `page`, `per_page`. Paginated.
- `POST` with `type=transfer` requires `to_account_id` → `CreateTransfer` action (two-sided balance move).

### Loans
`GET|POST /loans` · `GET|PUT|DELETE /loans/{id}`
- Filters: `?status=active|settled`, `?direction=lent|borrowed`.
- Create supports optional `account_id` disbursement (PR #28 behavior).
- Detail resource includes payments + date extensions (PR #30 parity).
- Nested: `POST /loans/{id}/payments` (auto-settle via observer), `POST /loans/{id}/extensions` (due-date extension).

### Budgets
`GET|POST /budgets` · `GET|PUT|DELETE /budgets/{id}`
- Resource includes computed `spent`, `progress_percent`, `effective_end_date`.

### Dashboard
`GET /dashboard` — single call returning: total balance, month income/expense/net, active loans strip, budget alerts (>80% spent), recent 10 transactions. Matches web dashboard blocks.

### Response shape
`{"data": …}` via API Resources; paginated lists include Laravel default `meta`/`links`.

## Actions Extraction

The only part that touches web code. Move from Livewire SFCs into `app/Actions/*`:

- `Transactions/CreateTransaction`, `UpdateTransaction`, `DeleteTransaction`, `CreateTransfer` (transfer pairing logic moves here; balance side-effects stay in observers)
- `Loans/CreateLoan` (with optional disbursement), `RecordLoanPayment`, `ExtendLoanDueDate`
- `Accounts/DeleteAccount` (transaction-guard rule)

Rules:
- Plain CRUD (categories, budgets, account create/update) stays in controllers/components — no action ceremony where there is no logic.
- Each action: single `handle()` method, typed args, multi-model writes wrapped in `DB::transaction`.
- Livewire components become thin callers. Existing Pest feature tests must stay green **unchanged** — that is the refactor safety net.

## Error Conventions

| Status | Case |
|---|---|
| 422 | Validation (Laravel standard shape) |
| 401 | Unauthenticated / invalid token |
| 403 | `code: email_unverified`, or policy denial (system category delete) |
| 404 | Not found — including other users' record IDs |
| 409 | `code: account_has_transactions` on blocked account delete |

## Testing

Pest feature tests per controller:
- Auth: register, login, 2FA-dormant path, logout, verification gate, throttling.
- CRUD + ownership: user A cannot read/update/delete user B's records (expect 404).
- Transfer balance math; loan payment auto-settle; disbursement on loan create.
- Filters, sorting, pagination on transactions list.
- Dashboard aggregate correctness.
- Existing web tests re-run after Actions refactor with no assertion changes.

## Out of Scope (v1)

- Passkey login over API
- Push notifications
- Multi-currency
- Token expiry / refresh rotation
- Settings/profile update endpoints
