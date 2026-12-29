# Digital Wallet Transfers

A digital wallet transfer system built with **Laravel 13**, **React (TypeScript + Vite)**, and **PostgreSQL**.

## Architecture Overview
- `backend/`: Standalone Laravel 13 API (thin controllers, `TransferService`, `JwtService`, `CaptchaService`, `FormRequest` validation, `JsonResource` transformers, `TransferPolicy`, custom middleware, queued notification job, scheduled expiry command).
- `frontend/`: Standalone React 19 + TypeScript SPA consuming the Laravel API.

---

## Questions & Assumptions

| Topic | Question | Assumption / Implementation |
| --- | --- | --- |
| Daily transfer limit | What is the daily limit amount, and does it include pending transfers? | Defaulted to **PKR 200,000/day** (configurable via `WALLET_DAILY_LIMIT`). Counts both `completed` and `pending` transfers so users cannot bypass the limit; cancelled/expired transfers automatically free up the daily limit. |
| Instant vs Pending threshold | Does exact PKR 50,000 complete immediately? | Yes (`<= 50,000` completes immediately; `> 50,000` enters `pending` and holds funds for 15 minutes). |
| Expired pending approval | What if an admin tries to approve a pending transfer after 15 minutes before the scheduler runs? | The approve endpoint explicitly checks `expires_at` and rejects expired transfers with `422`. |
| Transfers list visibility | Should `GET /api/transfers` include incoming transfers? | Yes, returns transfers where the authenticated customer is either `sender` or `receiver`. Only the `sender` can cancel a pending transfer (`TransferPolicy::cancel`). |
| CAPTCHA provider | Custom server-side CAPTCHA or third-party keys? | Implemented a server-side math CAPTCHA stored in Laravel Cache (one-time use, 5-minute TTL) triggered after 3 failed login attempts per `(email, IP)`. |

---

## Database Design, Indexes & Constraints

### Relations
- **1-1:** `User` hasOne `Wallet` (`wallets.user_id` UNIQUE FK)
- **1-M:** `Wallet` hasMany `WalletTransaction` (`wallet_transactions.wallet_id` FK); `User` hasMany `Transfer` (`sender_id` / `receiver_id`)
- **M-M:** `User` belongsToMany `User` via `beneficiaries` pivot table (`user_id`, `beneficiary_user_id`, `nickname`)

### Indexes & Constraints Rationale
- `users.email` (UNIQUE) & `users.role` (INDEX): Fast login lookup and role filtering.
- `wallets.user_id` (UNIQUE FK): Enforces strict 1-1 ownership.
- `wallets` `CHECK (balance >= 0)` & `CHECK (held_balance >= 0)`: Database-level safety net preventing negative balances even under bugs.
- `beneficiaries` UNIQUE `(user_id, beneficiary_user_id)` & `CHECK (user_id <> beneficiary_user_id)`: Prevents duplicate beneficiaries and self-beneficiary entries.
- `transfers` UNIQUE `(sender_id, idempotency_key)`: Guarantees idempotent transfer creation (bonus task) while allowing multiple `NULL` keys in PostgreSQL.
- `transfers` INDEX `(sender_id, status, created_at)` & `(receiver_id, status, created_at)`: Optimizes `GET /api/transfers` with status filtering and pagination for both outgoing and incoming transfers.
- `transfers` INDEX `(sender_id, created_at)`: Optimizes daily transfer limit aggregation.
- `transfers` INDEX `(status, expires_at)`: Optimizes the `transfers:expire-pending` scheduled command.
- `transfers` `CHECK (amount > 0)` & `CHECK (sender_id <> receiver_id)`: Enforces positive amounts and prevents self-transfers at the DB level.
- `wallet_transactions` INDEX `(wallet_id, created_at)`: Fast chronological ledger queries per wallet.

---

## Security Notes

### JWT Storage in React
React stores the expiring JWT in **`sessionStorage`** rather than `localStorage`. `sessionStorage` is scoped to the browser tab and cleared automatically when the tab closes, reducing exposure compared to persistent `localStorage`, while keeping the API strictly stateless via `Authorization: Bearer <token>` (no CSRF cookie surface). In a high-security production deployment with a shared parent domain, an `HttpOnly; Secure; SameSite=Strict` cookie with CSRF protection would further mitigate XSS token theft.

### Rate Limiting, CAPTCHA & DDoS
- **Rate Limiting & CAPTCHA** stop credential stuffing, brute-force password guessing, and rapid automated transfer abuse at the application layer (returning `429` on limit breach and requiring server-verified CAPTCHA after 3 failed login attempts).
- **DDoS Protection Outside Laravel:** Application-level throttling cannot stop volumetric network/L7 DDoS attacks because PHP workers would still be exhausted. Production requires edge protection outside Laravel such as a CDN/WAF (e.g., Cloudflare, AWS Shield), network-level rate limiting at the load balancer/Nginx, and auto-scaling.

---

## Setup & Running Locally

### 1. Database (PostgreSQL)
Create an empty PostgreSQL database (e.g., `cobanq_wallet`) and configure `backend/.env`:
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=cobanq_wallet
DB_USERNAME=your_pg_user
DB_PASSWORD=your_pg_password
QUEUE_CONNECTION=database
FRONTEND_URL=http://localhost:5173
ADMIN_ALLOWED_IPS=127.0.0.1,::1
```

### 2. Backend (Laravel 13)
```bash
cd backend
composer install
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```
In separate terminals, run the queue worker and scheduler:
```bash
cd backend && php artisan queue:work
cd backend && php artisan schedule:work
```

### 3. Frontend (React + Vite)
```bash
cd frontend
npm install
npm run dev
```

### 4. Seeded Accounts (Password: `Password123!`)
- **Admin:** `admin@wallet.test`
- **Customer 1:** `ali@wallet.test` (Opening balance: PKR 250,000.00)
- **Customer 2:** `sara@wallet.test` (Opening balance: PKR 120,000.00)
- **Customer 3:** `hamza@wallet.test` (Opening balance: PKR 30,000.00)

### 5. Running Tests
```bash
cd backend && php artisan test
```
