# AI Coding Rules — Digital Wallet Transfers

## Tech Stack
- **Backend:** Laravel 13 (PHP 8.4), PostgreSQL, JWT Auth (`tymon/jwt-auth` or `php-open-source-saver/jwt-auth`)
- **Frontend:** React 19 + TypeScript (Vite)
- **Database:** PostgreSQL (using `DECIMAL(15,2)` for monetary amounts, row-level locking via `lockForUpdate()`)

## Architecture & Coding Conventions
- **Thin Controllers:** Controllers only handle HTTP request/response delegation. All business logic lives in `app/Services/` (e.g., `TransferService`, `WalletService`, `CaptchaService`).
- **Validation:** Every endpoint uses dedicated `FormRequest` classes in `app/Http/Requests/`.
- **Transformers:** Every API response uses Laravel Eloquent `JsonResource` classes in `app/Http/Resources/`.
- **Authorization:** Use Laravel Policies (`app/Policies/`) and dedicated Middleware (`JwtAuthenticate`, `EnsureAdmin`, `EnsureAdminIpAllowed`).
- **Concurrency & Atomicity:** All balance-mutating operations MUST run inside `DB::transaction()` with `lockForUpdate()` on wallet rows ordered by `wallet.id` (to prevent deadlocks).
- **Ledger:** Every balance change (debit, hold, release, credit) MUST write an immutable `wallet_transactions` row.
- **Strict Scope:** Implement ONLY the 6 required API endpoints (+ CAPTCHA challenge and admin pending list needed by React/Bonus). Do NOT add out-of-scope features.

## Commands to Run
- Migrations & Seed: `cd backend && php artisan migrate:fresh --seed`
- Run Tests: `cd backend && php artisan test`
- Run Queue Worker: `cd backend && php artisan queue:work`
- Run Scheduler: `cd backend && php artisan schedule:work`
- Run Backend Server: `cd backend && php artisan serve`
- Run Frontend Dev Server: `cd frontend && npm run dev`

## What AI Must NOT Do
- Never commit `.env`, secrets, API keys, or real credentials.
- Never expose internal exception messages or stack traces to API clients.
- Never allow raw SQL string interpolation (always use Eloquent / parameterized bindings).
- Never skip server-side CAPTCHA verification or rely only on frontend checks.
- Never mutate wallet balances without a corresponding `wallet_transactions` ledger entry inside a DB transaction.
