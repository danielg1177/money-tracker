# 01 — Architecture

## High-level pattern

**Hybrid SPA / JSON API on a single Laravel app.**

There is no separate API server. The frontend Vue SPA and the backend Laravel app are served from the same process. Routes in `routes/web.php` serve either:

1. The `app` Blade view (SPA shell with `<div id="app">`) for browser navigation, OR
2. A JSON response when the request includes `Accept: application/json` (which Axios sends automatically).

This pattern is used for every GET endpoint:

```php
Route::get('/transactions', function (Request $request) {
    return $request->expectsJson()
        ? app(TransactionController::class)->index($request)
        : view('app');
});
```

POST/PUT/DELETE routes always return JSON directly.

## Authentication

Session-based authentication via **Laravel Fortify**. The SPA uses Axios with CSRF token from the `<meta name="csrf-token">` tag in `app.blade.php`. There are no API tokens or JWT.

On login, Fortify sets a session cookie. The Vue app calls `GET /user` (JSON) to fetch the user and stores it in **localStorage** for UI decisions (auth guards, admin menu). The actual auth enforcement is always server-side via the `auth` middleware.

## Request lifecycle (authenticated JSON)

```
Browser (Vue) → Axios (w/ CSRF + session cookie)
  → Laravel web.php route
    → auth middleware (session check)
    → Controller → Service → Eloquent
    → JSON response
  → Vue composable (useApi) updates reactive state
```

## Frontend architecture

**Primary client:** The SPA is intended to be used **mostly on mobile** (phones, small touch screens). Layout, navigation (e.g. bottom bar + FAB in `AppNav.vue`), and Tailwind breakpoints should assume mobile-first; larger screens are progressive enhancement.

```
app.js
  └── createApp(AppShell)
        ├── router (vue-router, createWebHistory)
        └── AppShell.vue
              ├── AppNav.vue (if user is logged in)
              │     ├── bottom nav links
              │     ├── admin menu (if isAdmin)
              │     └── FAB → TransactionForm modal
              └── <router-view> (page components)
```

Shared SPA client state (no Pinia): `useAuth` (user) and `useSelectedMonth` (Transactions / Month Summary calendar month).

The SPA is entirely rendered client-side after the initial `app.blade.php` shell loads. Vue Router uses HTML5 history mode — all paths that should render the SPA are explicitly registered as `Route::view(..., 'app')` in `web.php` so Laravel doesn't 404 on direct navigation or page refresh.

## Backend layer separation

```
routes/web.php
  └── Controllers (thin — validate, call service, return JSON)
        └── Services (business logic — DB transactions, cross-model writes)
              └── Eloquent Models (data access + relationships)
```

**Service classes:**
- `TransactionService` — create/update transactions with splits and debt creation
- `TransactionRepaymentService` — expense-repayment linking (family: mirror expense rows + `transaction_repayment_links`; external: `is_external_repayment` links with no mirror)
- `FundService` — borrow from fund, repay fund debt; includes `processIncome` (not called from `TransactionService` today)
- `MonthCloseoutService` — month hard-close workflow; dispatches `ClassicCloseoutEngine` or `FamilyPooledCloseoutEngine` from `families.closeout_mode`, then advances / split-debt consolidation / interest; writes `settings_snapshot` + `results_snapshot` on `MonthHardClose`; also provides `getMonthStatus` for month summaries
- `App\Services\Closeout\*` — shared closeout engines (`ClassicCloseoutEngine`, `FamilyPooledCloseoutEngine`), `CloseoutEngineResolver`, `CloseoutAllocationWriter`, `CloseoutTotals`, `CloseoutRulePreviewBuilder`, `CloseoutArtifactReconstructor`, `LegacyCloseoutDataBackfill`, plus `CloseoutMode` / `CloseoutScope` allowed-value helpers
- `DebtService` — pay a debt (creates expense + income transactions, reduces balance)
- `SplitCalculator` — pure static utility for percentage validation and amount distribution
- `PlaidClient` / `PlaidTransactionSyncService` / `PlaidCalibrationService` — Plaid HTTP client; `/transactions/sync` pulls + pending/auto-ledger processing; `/transactions/get` date-range fetch + optional **calibration** match/reconcile helpers (`buildCalibrationMatches` / `applyCalibrationResults`)
- `PlaidMatchingService` — merchant-rule suggestions, ledger/sweep/repayment-group matching, and confirm/dismiss learning; used by `PlaidTransactionSyncService`, `PlaidImportController`, and `PlaidCalibrationService`. Ledger auto-match only considers rows with **null** `plaid_transaction_id` (see `docs/ai/09-known-decisions.md` — confirmed pending→posted Plaid ids can re-queue)

**Read-only controllers:**
- `MonthSummaryController::show` — returns comprehensive month overview (close status, category totals including optional synthetic **Uncategorized Debt Payments** for repayments without a category, member balances, rule preview, **`closeout_preview`**) without modifying data; when **`view_family_expenses`** is on **or** the month’s closeout mode is **`family_pooled`**, **`family_category_totals`** / **`family_category_transactions`** are included and omit inter-member debt payments; **`debt_repayments.family_debt_paid`** is only added when the preference is on; **open months** dry-run the current closeout mode; **hard-closed months** read **`results_snapshot`** (or reconstruct from ledger artifacts if the snapshot is missing). **`rule_preview`** is the viewer slice of that computation. **`rule_preview.basis.total_expenses`** aligns with **`MonthCloseoutService::expenseTotalTowardRemainingBasis`** on live classic previews (tracked repayments included; remaining-exclusion advances omitted from the basis and settled via fund advances). **`rule_preview.basis.remaining_after_expenses`** is the **signed** post-allocation figure in classic mode (member leftover pool in family pooled mode).

## Data scoping summary

| Entity | Scope |
|---|---|
| Family | Global (admin creates) |
| User | Global; assigned to one `family_id` |
| Category | Per `family_id`; each row is **either** income **or** expense (`is_income` XOR `is_expense`, enforced in `StoreCategoryRequest`); `split_default` and `is_necessity_default` are family-shared on the category while `advance_fund_id` + `exclude_from_expense_basis_default` (classic remaining-exclusion only) are stored per-user-per-category in `category_user_defaults` and only applied when `is_expense` is true |
| Transaction | Per `family_id`, owned by one `user_id`; optionally linked to `debt_id` if a debt payment; optional `advance_fund_id` marks an expense as advancing against a fund |
| TransactionSplit | Per transaction |

**Transaction list (`GET /transactions`):** default responses include only rows **relevant to the authenticated user**: `user_id` matches them, or they have a `TransactionSplit` on the row (so co-participants see others’ split expenses/income they share, but not unrelated family members’ solo transactions). Optional **`view=family`** returns every family transaction in the date range (same eager loads; splits still appear once). Dashboard does **not** pass that param. On the Transactions page that overlay is browse-only for regular members; **`can_manage_family`** users can edit/delete other members’ unlocked rows. For **split** inter-family debt payments, the payer’s debt-payment **expense** is omitted for the **creditor** when they are both the repayment recipient (`debt.creditor_id`) and a split participant on that expense, so they only see the matching **income** leg (one line per payment).
| Fund | Personal: `user_id` + `family_id` null. Family-shared: `family_id` set (still has `user_id` creator). `GET /funds` returns personal funds (`whereNull('family_id')` on the user’s relation) plus all funds for the user’s `family_id`, each with `scope` so family rows are not listed twice for the creator |
| FundRule | Per `user_id` + `fund_id`; personal closeout rules (classic engine, or leftover remaining-base rules in family pooled) |
| FamilyCloseoutRule | Per `family_id`; family-pooled surplus / remaining-after-charity stages only |
| FundMovement | Per `fund_id` + `user_id`; types include `initial_value` (fund start), `allocation`, `borrow`, `repayment`, `closeout_allocation`, `advance_settlement` (advance fund payout at close), `savings_sweep` (manual sweep to external savings; no transaction), `manual_override` (explicit balance set; signed delta; fund history only — excluded from Month Summary Fund In/Out) |
| Debt | Per `family_id`; links `debtor_id` ↔ `creditor_id` (or `fund_id` for fund borrows); may have linked payment transactions; supports optional closeout interest (`interest_enabled`, `interest_rate`, `interest_last_applied_at`, `loan_received_date`) that accrues at hard-close month-end using daily-rate logic and in-month payment dates; payment history appends an `initial_value` entry (principal-only) and, for inter-family running debts, includes overpayment-reversal lineage (`reversed_from_debt_id`) |

**Advance fund settlement:** When a month is hard-closed, `MonthCloseoutService::applyFundAdvances()` sums all expense transactions with `advance_fund_id` set (per fund, per user, per month) and decrements the fund balance by the total. A `FundMovement` of type `'advance_settlement'` is created to track this. This happens regardless of whether the user has closeout rules or income for that month. Those advances are left out of the closeout allocation pool, so a fund deposit is not also reduced by the same advance. Spending the fund did not cover, plus any shortfall brought forward, is what can carry to the next month (`CloseoutShortfallCarry`, stored on `results_snapshot.shortfall`). A hard close can instead hold the post-charity (family pooled) or post-gross (classic) surplus as excess (`CloseoutExcessCarry`, stored on `results_snapshot.excess`) so the next month adds it after charity or gross-income rules.

## Build pipeline

- `npm run dev` / `npm run build` — Vite compiles `resources/js/app.js` + `resources/css/app.css` to `public/build/`
- `composer run dev` — concurrently runs `php artisan serve`, `npm run dev`, and `php artisan pail`
- Tailwind v4 has no config file; it's wired entirely via `@tailwindcss/vite` plugin and `@import 'tailwindcss'` in `app.css`
- Container deploys use FrankenPHP with repo `Caddyfile`, binding to `:{$PORT:8080}` and serving Laravel from `/app/public`

## Testing environment

- PHPUnit with `RefreshDatabase` trait; test DB values are sourced from environment (`.env.testing` / process env), not hardcoded in `phpunit.xml`
- Repository includes a dedicated `.env.testing` with `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` so test runs do not target the local app MySQL database by default
- MySQL instance also present at `.local/mysql/` for manual testing (`money_tracker_test` database)
- No browser/E2E tests
