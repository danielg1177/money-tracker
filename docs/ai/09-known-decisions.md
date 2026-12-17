# 09 — Known Decisions, Gaps & Areas Needing Verification

This document tracks intentional design decisions, known bugs, incomplete features, and areas where the current implementation is unclear.

---

## Confirmed Design Decisions

### Mobile-first UI as the primary client
The product is used **mainly on phones and mobile browsers**. All new or changed UI should assume **narrow viewports and touch** first; wider layouts are optional enhancement. Agents should read `docs/ai/03-frontend-vue.md` (§ Mobile-first UI) before substantial UI changes.

### No API versioning
All routes are in `web.php` under no version prefix. The app uses Laravel's web middleware stack (sessions, CSRF) rather than stateless API tokens. This is intentional for the current SPA-on-same-origin architecture.

### No Eloquent API Resources
Controllers return raw Eloquent model/collection JSON. This keeps code simpler but means the response shape is tightly coupled to the model's `$appends`, `$casts`, and eager-loaded relations.

### No global state management (Vuex/Pinia)
Each page fetches its own data on mount. There is no Vuex/Pinia store. Cross-page client state is limited to module-level composable refs: **`useAuth`** (auth user, also `localStorage`) and **`useSelectedMonth`** (calendar month for Transactions and Month Summary, also `sessionStorage` so a same-tab reload keeps it). This is a deliberate simplicity choice at the cost of potential stale data and redundant API calls.

### Funds: personal vs family-scoped
**Personal** funds belong to one user (`funds.user_id`, `family_id` null) and are private to that user. **Family** funds set `funds.family_id` (creator still has `user_id`); all members of that family see them via `GET /funds`. The index lists personal rows only when `family_id` is null so a family fund is not returned twice (once as “personal” and once as family).

### Manual fund override is fund-history only
`POST /funds/{id}/override` sets `fund.balance` and writes a `manual_override` `FundMovement` (signed delta). It does **not** create a `Transaction`, is not closed-month guarded, and is excluded from Month Summary **Fund In/Out** (same exclusion list as `savings_sweep`). The only UI surface for the movement is the fund History sheet (**Manual Override**).

### Debt `balance` field is never auto-zeroed
Paid debts (balance = 0) remain in the database permanently. There is no "paid" boolean or deletion on full payment. The UI is expected to filter or display them accordingly.

### Soft close locks only the initiating user’s own entries
Soft close signals that a user is done entering **their own** transactions for the month. `ClosedMonthGuard` soft-close checks apply to the transaction **owner** (creates/updates/deletes), the debt **payer**, or the fund actor — not to split co-participants or mirrored debt-payment creditors. An open family member can still create splits that include a soft-closed member, and can still pay debts to a soft-closed creditor. **Hard close** still locks the entire family month for everyone.

### In-family debt overpayment is allowed at transaction validation
`TransactionPayloadValidationRules` rejects payment amounts above the remaining `debt.balance` only for **external** debts (`creditor_id` is null). For **in-family** debts (`creditor_id` is a non-null user id), overpayment is permitted because paying more than the balance reverses the debt direction (the former creditor now owes the former debtor). External creditors and fund debts still enforce the balance cap at validation time.

### In-family debt overpayment via Debts page Pay modal swings balance
`DebtService::payDebt` (used by `POST /debts/pay`) enforces the balance cap only for external debts (`creditor_id` null). When an in-family payment exceeds the remaining balance, the original debt is zeroed and the excess is applied via `DebtService::applyInterFamilyPairNet` in the swapped direction (`description` prefixed with `Reversed from overpayment:` when a new debt is created, with `reversed_from_debt_id` pointing at the paid debt). That helper nets against any existing opposite-direction confirmed debt first and merges into an existing same-direction reverse debt when present (recording `direction_reversals` on both debts), so the Debts page does not accumulate A→B and B→A open balances for the same pair. The same swing path is used by `TransactionService::createDebtRepaymentExpense` and `createDebtRepaymentReceivedIncome`.

### Expense “sent to a family member” reuses the debt-payment pair
Create-only `transfer_to_user_id` on expense payloads (FAB `TransactionForm` and Plaid confirm / confirm-split) is mutually exclusive with `debt_id`. The server find-or-creates an open personal in-family running debt (payer → recipient, `balance > 0`; never `$0` debts) and then runs `createDebtRepaymentExpense`. Closeout math and family totals already omit those `is_debt_payment` legs. Edit of an existing family-transfer row still uses `debt_id`. Plaid `learnFromConfirmation` does not store `is_debt_payment` / `debt_id` from this path so a just-zeroed debt is not auto-applied on later imports.

### Inter-family pair netting is always one open direction
Confirmed in-family running debts between two members are maintained as a single net direction. Hard-close `consolidatePendingSplitDebts` and in-family overpayment both call `applyInterFamilyPairNet`: opposite-direction balances are reduced before creating/increasing the other direction. Undo hard-close restores opposite-direction reductions via negative `contributions` entries for that month. Existing dual-direction rows created before this fix are repaired by migration `2026_07_14_193432_net_bidirectional_inter_family_debts`.

### Inter-family debt original amount is hidden on debt page
For debts between two family members (`creditor_id` present), `resources/js/pages/Debts.vue` intentionally hides the **Original** amount on debt cards and in the payment-history summary line. The page emphasizes current remaining balance for these debts because split repayments can move amounts back and forth; full origin values still exist in debt history data (`initial_value` timeline entry).

### Debt history `initial_value` is principal-only
`DebtController::paymentHistory` computes the synthetic `initial_value` row from principal-only origin (`debt.amount - sum(debt.contributions) - incoming direction_reversals`). This keeps the starting amount stable when month-closeout split consolidations add new contribution entries, or when overpayment excess is merged into an existing reverse debt.

### Inter-family debt history follows overpayment lineage
For confirmed personal in-family running debts, `GET /debts/{id}/payments` aggregates timeline entries along `reversed_from_debt_id` (the paid debt and reverse debts created from it, including later reversals of that reverse). Independent Add Debt loans between the same two people keep separate histories. When overpayment **merges** into an already-open reverse debt, that reverse is not treated as lineage of the paid loan; each side gets a `direction_reversals` timeline row instead. Each entry carries money-flow metadata (`flow_kind` loan vs payment, `flow_from_*` / `flow_to_*`) so the UI can show loan starts (creditor → debtor) and repayments (payer → creditor) with the same row layout. Reverse-from-overpayment debts flag `is_direction_reversal` on their initial row. The envelope also returns lineage `contributions` and `remaining` (open balance in the lineage).

### Closeout debt-payment transaction date policy
When closeout rules allocate to a debt, the generated debt-payment transaction date is:
- **today** if the hard-close month is the same month/year as the current date
- **month-end** (`endOfMonth`) for any non-current closeout month (including past months)

### Closeout-generated movement rows are informational and excluded from closeout basis math
Hard-close now creates closeout-tagged expense rows (`transactions.is_closeout_initiated=true`) for fund/debt allocations, and title-completion creates a similar row when marked done. Closeout engines exclude these rows from expense-basis calculations during closeout so they cannot recursively alter same-run allocations. **Fund-allocation** closeout expenses are not ordinary spending: Transactions shows them under **Closeout fund movements** (or **Family closeout fund movements** when `closeout_scope=family`), and Dashboard / bank-balance / category totals omit them. Fund balance still increases via `CloseoutAllocationWriter` and the matching `FundMovement` (`closeout_allocation`) still appears in Fund In/Out and fund history.

### Gross-base fund rules net month advances for the “remaining” pool (preview + hard close)
When computing **remaining-after-gross** input for **`allocation_base='remaining'`** rules (and **`GET /month-summary` `rule_preview.basis`** in classic mode), **gross/net-base** rules whose **`destination_type`** is **`fund`** contribute only **`max(0, nominal_allocation − advance expenses tagged to that fund before the rule in rule order)`** toward the amount subtracted from gross income alongside **`total_expenses`**. Advance-tagged expenses are already in **`total_expenses`**; this avoids double-counting the overlap. Debt and title destinations do not use advance netting. Nominal closeout allocations to funds (ledger movements) are unchanged.

### Remaining-base percentage closeout rules use a shared basis
For rules with `allocation_base='remaining'` and `allocation_type='percentage'`, each rule calculates from the same remaining-after-expenses basis (after gross/fixed deductions), not from a progressively reduced percentage base. Fixed remaining rules still consume the available pool in rule order.

### Debt interest accrues at closed month-end (not closeout run time)
For debts with `interest_enabled=true` and a configured `interest_rate`, hard-close applies interest using daily accrual (`APR / 365`) bounded by the closed month. In-month debt payments reduce interest from the payment date onward. `interest_last_applied_at` is set to the **closed month's last day**, so accrual timing remains tied to the closed month even if users close early/late in real time.

### Fund rules are not applied on income save
`TransactionService::createTransaction` and `updateTransaction` do **not** call `FundService::processIncome`. Fund rules (`FundRule`) are applied during **month hard-close** (`ClassicCloseoutEngine` / `FamilyPooledCloseoutEngine` via `MonthCloseoutService`), not when posting income. `tests/Feature/FundAllocationTest.php` **passes** and documents the current contract: posting income leaves fund balances and `fund_movements` unchanged (including when multiple active rules exist, e.g. gross-base plus remaining-base); the same file also covers **`POST /funds/{id}/borrow`** (creates debt, reduces balance) and insufficient-balance borrow validation.

### Transaction updates do not re-trigger fund allocation
`TransactionService::updateTransaction` deletes and recreates splits and debts. Changing an income transaction's amount does not retroactively adjust fund balances through the transaction path.

### `net_income` allocation base behaves like `gross_income`
In `ClassicCloseoutEngine`, `net_income` rules are fetched in the same gross-rule query as `gross_income` rules (both use `allocation_base != 'remaining'`). Both use the same `$grossIncome` value because no net deductions are computed. `FundService::processIncome` is not invoked during month close. There is still no separate net-income basis in closeout; `net_income` is a planned distinction only.

### Expense-repayment linking and closeout/month-summary totals
When User B repays User A's expenses via **expense repayment linking**:
- User A's original expenses (`is_repaid`) are **excluded** from User A's expense totals and closeout remaining-basis math (same spirit as not double-counting settled obligations).
- User A's repayment **income** (`is_repayment`) is **excluded** from User A's gross income for closeout rules (like debt repayments received — not new earned income).
- User B's auto-created **mirror** expenses (`is_repayment_mirror`) are **included** normally in User B's totals.

### Debt repayment income/expense asymmetry is intentional (hybrid cash-flow model)
The app uses a deliberate hybrid model for debt transactions:

- **Debt payments made** (`type=expense, is_debt_payment=true`) **are included** in `calculateExpenseTotalTowardRemainingBasis` and therefore reduce the remaining pool available to savings rules. Rationale: the cash genuinely left the user's account and is no longer available for savings allocations.
- **Debt repayments received** (`type=income, is_debt_payment=true`) **are excluded** from `grossIncome` in `ClassicCloseoutEngine` and live month-summary preview. Rationale: receiving a repayment is not new earned income — it converts an existing receivable (money already owed to the user) back into cash. Triggering savings rules on it would effectively double-allocate money that was already accounted for.

This is consistent with zero-based / YNAB-style budgeting: savings rules run on **earned income only**; debt obligations (manual payments or automated via closeout rules targeting a debt) are satisfied as cash-flow expenses before the remaining savings pool is calculated.

**Bank balance** tracks both sides as real cash movements (received repayments increase the balance; payments decrease it). Only the **closeout savings rule basis** treats received repayments as non-income.

**UI implication:** The income category panel and the "Gross Income" figure in Projected Closeout both exclude debt repayments received. The Month Summary "Debt Repayments" section is the authoritative display for those transactions.

### Creditor may record a benefit expense for a debt repayment
When User B pays toward a debt owed to User A, A receives mirrored debt-payment **income**. A can optionally record a linked **benefit expense** (`is_debt_payment_benefit=true`, `debt_payment_income_id` → that income) for the same amount/date — e.g. B covered A's rent and applied it against the debt. The income stays; the expense is a normal expense for totals/closeout/bank math (so bank nets ~0 when no cash hit A's account). Full expense options are supported (category, split, advance fund, non-necessity). Managed via `POST/PUT/DELETE /transactions/{income}/debt-payment-benefit`.

### Session-based auth with CSRF (not API tokens)
Fortify provides session authentication. This means the app cannot be used as a pure API backend without significant changes. The CSRF token is embedded in the Blade shell and sent with every Axios request.

### Family expense view is a household overlay
`users.view_family_expenses` (Settings toggle) does not change closeout math, owed/split balances, Fund In/Out, or Dashboard. `GET /transactions?view=family` is opt-in so Dashboard stays viewer-scoped. While the overlay is on, Transactions still allows edit/delete of the viewer’s own rows (`user_id` matches). **`can_manage_family`** (head of household or system admin in the family) can also edit/delete other members’ family rows (same closeout / repaid / benefit / debt-payment-income locks). Regular members still see other members’ rows as browse-only. Split transactions already visible to the viewer are not duplicated. Month Summary **`debt_repayments.paid` / `received`** stay viewer-scoped; when the overlay is on, **`family_debt_paid`** is added so family-shared debt payments can show You vs Family contribution totals. **Family expense totals** (Transactions period/day **Family** figures and Month Summary **`family_category_totals`**) omit payments from one family member to another (`is_debt_payment` expenses whose debt has `creditor_id` set). Viewer **You** totals still count those payments as expenses. External and fund debt payments still count as family spending. The same household category payload is also returned when the viewed month’s closeout mode is **`family_pooled`**, even if the Settings toggle is off, so Month Summary can show family necessity totals. **`family_debt_paid`** stays tied to the Settings toggle.

### Hard-closed months freeze closeout results
Every new hard close writes `closeout_mode`, `settings_snapshot` (`version` 1 plus rules), and `results_snapshot` on `month_hard_closes`. Allowed mode strings live in `App\Services\Closeout\CloseoutMode` (and `resources/js/support/closeoutMode.js`). Month Summary for a hard-closed month reads that snapshot (label **Closeout Results**). Open months keep a live dry-run from the current `families.closeout_mode`. Existing hard closes that predate snapshots are backfilled once by `LegacyCloseoutDataBackfill` from ledger artifacts (not today’s rules). Any remaining rows without a snapshot still reconstruct on read as **classic**, even if the family later switches to family pooled. Changing the mode toggle or rules does not rewrite `month_hard_closes`, fund balances, or closeout ledger rows. Transactions **Excluded from remaining** pills for a hard-closed month follow that month’s stored `closeout_mode`, not today’s family mode. Undo hard close then re-close uses the **current** mode.

### Family pooled closeout math
`families.closeout_mode=family_pooled` runs `FamilyPooledCloseoutEngine` instead of per-user classic rules. The household pool is income minus expenses that are not advances, minus any shortfall brought forward. Charity (surplus) uses non-advance expenses with **`is_necessity=true`** only. It still allocates when income covers those necessities, even if other spending makes the month short, and that charity increases the carried shortfall. Excess brought forward from last month is added after charity, so it does not increase the charity base. Remaining-after-charity and leftover rules allocate `$0` once the pool after charity is `≤ 0`, and that hole carries to the next month. Advances still settle in full against their fund and are not counted again in that hole. Inter-member debt payments are omitted from **family** closeout income and expenses (internal transfers; cash did not leave the household). Leftover weights use **split shares only**, not solo bills. Personal **gross/net** `FundRule`s are skipped; only remaining-base personal rules run on each member’s leftover `member_pool`. Family-rule allocations are attributed to the user who hits Hard Close (`closeout_scope=family`). Zero income or split-spend ≥ income clamps weight to 0; if all weights are 0, leftover stays unallocated. **`exclude_from_expense_basis` has no effect anywhere in family pooled** (math, leftover preview, or UI). Classic uses the same pool and carry, per person, and adds excess after gross-income rules. `is_necessity` does not change classic remaining. Switching pooled → classic splits the stored family shortfall or excess equally across current members; classic → pooled sums member shortfalls or excesses. Month Summary shows brought-forward and carried shortfall, excess from last month, and **Your Expenses** shows tappable **Total necessities** and **Total non-necessities** above **Total expenses** (personal share, plus the household total when this mode or **View all family expenses** is on).

### Passing excess to next month
Hard close can set `carry_excess_forward`. Charity (family pooled surplus rules) or classic gross-income rules still allocate. The positive money those later rules would have used is stored on `results_snapshot.excess` and is not allocated. The next open month shows it as **Excess from last month** and adds it after charity or gross-income rules. Omitting the flag keeps today’s rule split, and a positive leftover still does not carry on its own. A month that is short after that excess carries a shortfall and passes `$0`. Undo drops the snapshot so later open months no longer see the excess. Already hard-closed later months stay frozen. Single-member **Close Out** sends the flag because soft close hard-closes immediately. Multi-member families choose on **Hard Close**.

### Category defaults overwrite Plaid merchant-rule flags
`plaid_merchant_rules` stay per-user and keep category / split / dismiss / confidence. **Necessity** on those rules follows the family's `categories.is_necessity_default` (also overlaid at suggestion time when the rule has a category). **Advance and remaining-exclusion** follow that user's `category_user_defaults`. Saving a category updates every family member's matching **necessity** flags; personal advance / remaining-exclusion are rewritten only for the member who saved. **Apply defaults to bank learning** updates the signed-in user. That is intentional when moving to family pooled: old remaining-exclusion merchants had `is_necessity=false` and would otherwise keep applying. Confirmed ledger history is not rewritten; closed-month auto-created rows are skipped.

---

## Known Bugs

### Confirmed Plaid imports can reappear in Review after a later pull
**Mostly addressed going forward** by skipping Plaid `pending: true` rows on ingest (posted charges only). The remaining risk is **leftover** imports that were confirmed **while still pending** before that skip, plus rare Plaid payloads that omit `pending_transaction_id` when posting.

**What the user sees (legacy / leftover pending confirms):** Confirm a still-pending bank row. On a later **Sync** / **Sync this month**, the posted charge can show up again in **To Review**. The original ledger row is still there with the bank pill. Confirming the new review item creates a **second** ledger transaction.

**Why leftover rows still duplicate** (`PlaidTransactionSyncService`):
1. Confirm copied the **pending** Plaid id onto `transactions.plaid_transaction_id`.
2. When the bank **posts**, Plaid typically sends the pending id in **`removed`** and a **new** posted id in **`added`**. `pending_transaction_id` is still unused, so the posted id is ingested as new.
3. `processRemovedRow` does not delete confirmed imports. Ledger auto-match / **Link to existing** skip rows that already have a `plaid_transaction_id`.

**Workaround for leftover duplicates:** **Dismiss** the reappeared Review row. Do **not** confirm it.

**New ingest:** `processAddedRow` / calibration ignore `pending: true`. Institutions that keep the same id and send **`modified`** with `pending: false` are ingested at that point. New confirms should only happen after the bank posts.

### Debts page naming inversion
In `resources/js/pages/Debts.vue`, the "You Owe" section uses `debts.owing` and the "Owed to You" section uses `debts.owed`. But in `DebtController::index`:
- `owed` = debts where auth user is the **debtor** (they owe money)
- `owing` = debts where auth user is the **creditor** (others owe them)

The Vue page has these **reversed**. This is a confirmed bug.

### Deleting a fund 500s when transactions advance against it
**What the user sees:** On **Funds**, confirm delete. The card stays. The server returns 500.

**Why:** `FundController::destroy` (line 155) calls `$fund->delete()` with no detach of related rows. Production Railway MySQL constraint `transactions_advance_fund_id_foreign` is **restrict** (no `ON DELETE SET NULL`). Any expense with `advance_fund_id` still set to that fund blocks the delete (`SQLSTATE[23000]` / 1451).

**Migration vs production:** `2026_05_05_201653_add_advance_fund_id_to_transactions_table` chains `nullOnDelete()` **before** `constrained('funds')`. The intended SET NULL did not land on Railway. Other fund FKs (`transactions.fund_id`, `debts.fund_id`, `category_user_defaults.advance_fund_id`) use `constrained()->nullOnDelete()` in the correct order; `fund_movements` / `fund_rules` cascade.

**UI:** `Funds.vue` `deleteFund` only `console.error`s — no toast or inline message.

**Workaround:** Clear or retarget **Advance against fund** on those expenses (or delete the expenses) before deleting the fund.

**No test** covers `DELETE /funds/{id}`.

### Funds page Edit Rule posts to a removed route
`resources/js/pages/Funds.vue` `updateRule` sends `PUT /fund-rules/{id}`. That path is not in `web.php`. Working rule writes are `PUT /closeout-rules/{fundRule}` on **Closeout Rules**.

### `POST /admin/categories` route does not exist
`resources/js/pages/admin/Categories.vue` attempts to `POST /admin/categories` but this route is not defined in `web.php`. The admin categories page is non-functional for writes.

### Legacy `App.vue` is orphaned
`resources/js/components/App.vue` references routes and a component architecture from before the Vue Router migration. It is not imported anywhere. It contains dead references to `GET /admin/categories/{family_id}`. It should not be edited or relied upon.

---

## Known Authorization Gaps

### `CategoryController` has no policy
There is no `CategoryPolicy`. `update`/`destroy` require `$category->family_id === auth user family_id` (cross-family IDs 403). Any member of that family can still edit or delete any of that family’s categories.

### `DebtPolicy` is unused
`app/Policies/DebtPolicy.php` exists and checks family membership + debtor/creditor, but `DebtController` never calls `$this->authorize()`. Anyone in a family can view any debt in that family via the index endpoint.

### `TransactionController` update/destroy are family-scoped, not owner-only
`TransactionController::update` and `destroy` 403 only when the row is neither owned by the auth user **nor** in the same `family_id`. Any family member can therefore mutate another member’s row via the API. The Transactions UI still treats other members’ overlay rows as browse-only **except** for **`can_manage_family`** users (head of household or system admin), who can edit/delete those rows. Closeout, repaid, benefit, and debt-payment **income** rows stay locked in the UI. Soft-close still checks the **transaction owner**, so a family manager cannot change a row whose owner has soft-closed that month.

---

## Incomplete Features

### 2FA
Fortify 2FA is scaffolded (migration, action redirect). No 2FA setup or verification UI exists in the Vue app.

### Admin Categories page
The route and Vue component exist but backend support for admin-specific category management is missing.

### `distributeEqually` in `SplitCalculator`
`SplitCalculator::distributeEqually` exists but is never called from any controller or service. It may have been intended for a "split equally" shortcut in the form.

### `StoreFundRequest`, `StoreFundRuleRequest`, `UpdateFundRuleRequest`, `CreateFamilyRequest`, `CreateUserRequest`
These Form Request classes exist in `app/Http/Requests/` but are not used by their respective controllers (which validate inline instead). They may be outdated or intended for a refactor.

---

## Needs Verification

- **Fortify `home` config:** `config/fortify.php` sets `home => '/home'`. The app navigates to `/dashboard`. It's unclear if this causes any redirect issue after login (Fortify's redirect after login may attempt `/home` which has no Laravel route).
- **`split_default` / `advance_fund_id` in `TransactionForm`:** When type is **expense** and the selected category has these fields set (and the category is expense-capable), the form enables split (**equal shares** across `familyUsers`, not the saved `split_default` percentages) and pre-populates advance fund when set. Income transactions ignore category defaults.
- **`FundMovement` factory:** No factory exists for `FundMovement`. Tests that need fund movement records must create them manually.
- **`TransactionSplit` factory:** No factory exists for `TransactionSplit`.
- **`DebtController::store` family validation:** The store endpoint checks both users are in the same family as the auth user. However, it doesn't prevent creating a debt where the auth user is neither debtor nor creditor.

---

## Files safe to ignore

- `resources/js/components/App.vue` — legacy, orphaned
- `resources/views/welcome.blade.php` — default Laravel welcome page, not in app flow
- `database/seeders/DatabaseSeeder.php` seeds one admin user and one family without factories/fake data (production-safe with `--no-dev`)
- `database/seeders/CloseoutDemoSeeder.php` is a local-only closeout UI demo (`php artisan db:seed --class=CloseoutDemoSeeder`); it is not invoked by `DatabaseSeeder`
- `routes/console.php` — default `inspire` command; **`plaid:daily-sync` is not scheduled** (commented out) until ops re-enables daily sync; the Artisan command still exists for manual `php artisan plaid:daily-sync` / `--item=`. When scheduled again, add `use Illuminate\Support\Facades\Schedule` and a cron/`schedule:run` worker.
