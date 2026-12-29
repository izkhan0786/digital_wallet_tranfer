# AI Usage Log

## Three Most Useful Prompts
1. **Requirements & Scope Analysis:** Asked the AI to read `Practical Test Digital Wallet Transfers.pdf`, extract every core and bonus requirement, and list clarifying questions/assumptions before writing any code so nothing out-of-scope would be built.
2. **Concurrency-Safe Transfer Service:** Directed the AI to implement `TransferService` using `DB::transaction()`, `lockForUpdate()` ordered by wallet ID to prevent deadlocks, integer paisa arithmetic to avoid floating-point drift, immutable `wallet_transactions` ledger rows, and `Idempotency-Key` replay protection.
3. **Security & Test Suite:** Directed the AI to implement `JwtAuthenticate`, `EnsureRole`, `EnsureAdminIpAllowed`, server-side `CaptchaService` (triggered after 3 failed login attempts), IP+email rate limiting, and PHPUnit feature tests covering instant transfers, insufficient balance, unauthorized cancellation, expiry, and idempotency.

## One AI Suggestion Rejected / Corrected
- **Suggestion:** The AI initially named the AI rules file `CLAUDE.md` and considered using `bcmath` functions for monetary arithmetic.
- **Correction & Reason:** Renamed the rules file to `agentrule.md` to match our custom agent rules convention, and replaced `bcmath` with integer paisa arithmetic (`toPaisa` / `fromPaisa`) so the financial calculations remain 100% exact without requiring an optional PHP extension on every host environment.
