# 06 — Feature Map

This document maps each user-visible feature to the backend and frontend files that implement it.

---

## 1. Authentication

**What it does:** Email/password login and logout. Session-based.

| Layer | Files |
|---|---|
| Backend | Fortify routes (auto-registered), `app/Actions/Fortify/CreateNewUser.php`, `app/Providers/FortifyServiceProvider.php` |
| Frontend | `resources/js/pages/Login.vue`, `resources/js/pages/Settings.vue`, `resources/js/composables/useAuth.js`, `resources/js/support/authUser.js` |
| Config | `config/fortify.php` |

---

## 1b. Settings

**What it does:** Every authenticated user can view their email, change their password, and toggle a persisted **View all family expenses** preference. Settings is reached from the **Account** bottom-sheet (person icon), not the main tab bar. Closeout Classic / Family pooled lives on **Closeout Rules**, not this page. Family view is a household overlay on Transactions and Month Summary (Dashboard stays personal). On Transactions the viewer can still edit/delete their own rows; **`can_manage_family`** users can also edit/delete other members’ rows; otherwise those rows stay browse-only.

| Layer | Files |
|---|---|
| Backend | `PUT /user/password` (Fortify `UpdateUserPassword`); `PUT /user/settings` → `UserSettingsController`; `GET /user` includes `view_family_expenses` and `closeout_mode` |
| Request | `app/Http/Requests/UpdateUserSettingsRequest.php` |
| Frontend | `resources/js/pages/Settings.vue`, Account menu link in `resources/js/components/AppNav.vue` |
| Tests | `tests/Feature/UserSettingsTest.php`, `tests/Feature/FamilyExpenseViewTest.php` |

---

## 2. Dashboard / Summary

**What it does:** Shows current-month income/expense totals and displays the **viewer-scoped** transaction list from `GET /transactions` (own rows plus split co-participations; Dashboard does **not** use `view=family`). Also displays **This Month's Split Expenses** (per-counterpart net and a View Details sheet); there is no separate aggregate “split balance” card. For users in a family, it also shows a **Bank Account** card that reads/writes `/bank-balance` for enabling tracking and setting a baseline account balance.

| Layer | Files |
|---|---|
| Backend | `GET /transactions` → `TransactionController::index`; `GET /dashboard/monthly-totals` → `DashboardController::monthlyTotals`; `GET /bank-balance` + `PUT /bank-balance` → `BankBalanceController` |
| Frontend | `resources/js/pages/Dashboard.vue` |

**Monthly totals:** `DashboardController::monthlyTotals` calculates income and expense sums for the auth user for the current calendar month (excluding debt-payment transactions and **`is_closeout_initiated` expenses**, including fund-allocation closeout rows). Values are displayed in a two-column card above the stat cards. The **Transactions** stat card shows the count of loaded transactions whose `transaction_date` falls in the **current calendar month** (not lifetime total), excluding closeout fund-allocation rows; the full unfiltered list is still used for family closeout month detection.

---

## 3. Transactions

**What it does:** Record income and expense transactions for a family. Support date filtering, category assignment, split between members, edit, and delete. The index list is **scoped to the signed-in user** by default: their own transactions plus any family transaction where they appear in `transaction_splits` (shared splits created by someone else). When **View all family expenses** is on, the Transactions page requests `?view=family` (household overlay; viewer can still edit/delete their own rows; **`can_manage_family`** can also edit/delete other members’ rows; regular members see those rows as browse-only). **Dashboard still uses the default viewer-scoped list.** **All transactions are included**, including debt payment rows (`is_debt_payment=true`), except the mirrored **expense** leg for a **creditor** who is also on that expense’s splits (same payment as their `debt_id` income row). The month picker is stored in **`useSelectedMonth`** (shared with Month Summary) and also synced to the route query as `month=YYYY-MM`. A valid query wins; a missing query restores the shared month instead of the current calendar month. Refresh/back-forward still follow the query.

| Layer | Files |
|---|---|
| Backend | `TransactionController` (index, store, update, destroy); Plaid routes → `PlaidController`, `PlaidImportController`, `PlaidWebhookController` |
| Service | `app/Services/TransactionService.php`, `app/Services/ClosedMonthGuard.php`, `app/Services/PlaidClient.php`, `app/Services/PlaidCalibrationService.php`, `app/Services/PlaidMatchingService.php`, `app/Services/PlaidMerchantRuleCategorySync.php`, `app/Services/PlaidTransactionSyncService.php` |
| Model | `app/Models/Transaction.php`, `app/Models/TransactionSplit.php`, `app/Models/PlaidItem.php`, `app/Models/PlaidPendingImport.php`, `app/Models/PlaidMerchantRule.php` |
| Request | `app/Http/Requests/StoreTransactionRequest.php` |
| Frontend | `resources/js/pages/Transactions.vue` (calendar-month filter triggers **`GET /month-summary`** for **`member_balances`** only alongside the usual transaction fetches; **Split balances (this month)** card when applicable; other members’ rows use yellow family icon + name and a 4px yellow left bar instead of a yellow card fill), `resources/js/pages/BankConnections.vue` (Plaid Link, pending-import banner, split sync for this month / last month / two months ago, calibrate links), `resources/js/pages/PlaidImportReview.vue`, `resources/js/pages/PlaidCalibrate.vue`, `resources/js/components/TransactionForm.vue`, `resources/js/components/FamilyTransferOptions.vue`, `resources/js/components/SplitEditor.vue` |

**Closed-month guard:** `ClosedMonthGuard` rejects transaction-producing mutations when the family month is hard-closed, or when the **initiating** user (transaction owner / debt payer / fund actor) has soft-closed the month. Soft close does **not** block other open members from splitting with or paying a soft-closed member. Debt payments and fund borrow/repay use the same guard through their controllers.

**Plaid (bank connections & import pipeline):** Users link US institutions via **Plaid Link** on **Bank connections** (`BankConnections.vue`): `GET /plaid/link-token`, `POST /plaid/exchange`, and ongoing `POST /plaid/items/{id}/sync` or webhooks run `PlaidTransactionSyncService::syncItem`, which advances the Plaid cursor and fills `plaid_pending_imports` (and may **auto-create** `transactions` when `PlaidMerchantRule` is auto-eligible — auto-created rows now apply the same **category** defaults as manual entry: family **equal split** when the category has a split template, family **necessity** from `categories.is_necessity_default` (merchant-rule fallback when no category), and per-user **advance fund** / **remaining-exclusion** (classic only) from `category_user_defaults`). **Sync this month** is the main control on each bank and for all banks (`SyncMonthSplitButton.vue`). The chevron on the right offers **Last month** and **Two months ago**. Those call `POST /plaid/items/{id}/sync-month`, `sync-last-month`, and `sync-two-months-ago`, or `POST /plaid/sync-month`, `sync-last-month`, and `sync-two-months-ago` for every linked item (`fetchByDateRange` + `ingestPlaidRowsAsPending`, aggregated counts). **Import review** (`/plaid/import-review`, `PlaidImportReview.vue`) loads `GET /plaid/pending-imports` as **`pending`**, **`transfers`**, **`auto_created`**, **`dismissed`** (auto-ignored), and **`manually_dismissed`** (Recent tab when non-empty). **To Review:** **`POST …/confirm`** accepts the same transaction-shaped options as manual creates (splits, debt payment, **`transfer_to_user_id` family transfer**, advance + remaining-exclusion + necessity, income-debt modes; amount/date from pending); the card form uses a **single** “Advance against fund” control (no separate optional `fund_id` picker). Changing category/type/debt-payment/family-transfer toggles applies **category defaults** from `GET /categories` (split default → equal family split, family necessity default, per-user advance fund + remaining-exclusion; first open also merges Plaid **suggested** advance / remaining-exclusion / necessity when the category does not define an advance). **Split bank charge** (`POST …/confirm-split`): one pending import → multiple ledger rows; each line has amount + the same options as single confirm (income-debt modes, **expense-repayment income**, pay-toward-debt, **sent to a family member**, family split + `SplitEditor`, advance fund + remaining-exclusion + necessity) via `PlaidImportSplitLineOptions.vue`; does not create a merchant rule. Confirm/dismiss new imports, **suggest/link** to the importer’s own ledger row (`ledger-candidates` + `link`; same `transactions.user_id` as the bank-linked user) when Plaid duplicates manual history, and **dismiss-as-transfer** (with optional learn) for card payments that are not new expenses. Manual dismissals surface in **Recent** with **Undo** (`POST …/undo-dismiss`, clears learned `action=dismiss` rule when present). **Transfers** tab: same transfer explainer and dismiss actions for rows flagged `is_transfer`. **Auto-Created** tab: shows `status=auto_created` rows **not yet reviewed** (`reviewed_at` null; same queue filter as `GET /plaid/pending-imports` **auto_created**); tap the **row header** to expand **On your books** — read-only ledger fields (type, date, amount, description, owner, category, split lines / stored `split_data`, tag fund, advance fund, remaining-exclusion / necessity / borrow / debt-payment flags, linked debt summary, paid-by, closeout flag, mirror id, Plaid id + import source). Users can approve (**✓ Looks Correct** → `POST …/approve-auto-created`) to reinforce the rule and mark **`reviewed_at`**, or correct (**Correct It** → inline form → `POST …/correct-auto-created`) to update the transaction and retrain the rule (**also sets `reviewed_at`**). Auto-created **On your books** shows remaining-exclusion and necessity flags. Tab labels are shortened to **Review / Transfers / Auto / Recent** (when needed) / **Ignored** (with `aria-label` for accessibility) to fit mobile tab bars. (`/plaid/calibrate/:itemId`, `PlaidCalibrate.vue`) loads `GET /plaid/items/{id}/calibrate` (two-month window matches) and applies choices via `POST …/calibrate` (`confirmed_pairs`, `import_as_new`). The **Account** menu (`AppNav.vue`) shows a red badge on **Bank connections** when `GET /plaid/pending-imports?count_only=1` reports `count > 0` (refreshed on shell mount and when the menu opens). SPA shells for `/plaid/import-review` and `/plaid/calibrate/{itemId}` are registered in `routes/web.php`. Disconnect uses `DELETE /plaid/items/{id}`. Each connection can have a custom name (`PUT /plaid/items/{id}`, `custom_name`); that name is what the bank list and bank pills show, falling back to the Plaid institution name. **Posted Plaid rows only:** ingest skips `pending: true` until the bank settles. Deduping is still exact Plaid `transaction_id`; `pending_transaction_id` is unused. Leftover confirms of still-pending charges (from before this skip) can re-queue when they post — dismiss the extra Review item. Details: `docs/ai/09-known-decisions.md`, `docs/ai/07-workflows.md` Workflow 11.

**Split sub-feature:** Only for **expense** transactions. When `is_split = true` and `type = expense`, the transaction form shows `SplitEditor`. On save, `TransactionService` creates `TransactionSplit` records and `Debt` records (one per non-owner split participant). Income transactions never carry splits; payloads are normalized server-side.

**Debt repayment sub-feature:** **Debtor** records an **expense** with `debt_id` (“Pay toward a tracked debt”), or **`transfer_to_user_id`** (“Sent to a family member” on create; mutually exclusive with `debt_id`), or **creditor** records **income** with `is_debt_repayment_received` + `debt_repayment_received_id` (“Family member repaying a loan to me”). All create the same mirrored `is_debt_payment` pair and reduce (or find-or-create) in-family running debt. **`transfer_to_user_id`** is create-only: `DebtService::findOrCreatePayableInterFamilyDebt` picks an open personal in-family debt the payer owes that member (`balance > 0`; never `$0` debts) or creates one for the payment amount, then `createDebtRepaymentExpense` runs. Those rows stay out of family closeout math and family totals the same as other inter-member debt payments. Merchant-rule learning from Plaid confirm does **not** store `is_debt_payment` / `debt_id` for family transfers (avoids auto-paying a just-zeroed debt). **`TransactionPayloadValidationRules`** caps payment amount at remaining balance only for **external** debts (`creditor_id` null); in-family debts (`creditor_id` set) allow overpayment so the debt can reverse direction. **`TransactionService`** (`createDebtRepaymentExpense`, `createDebtRepaymentReceivedIncome`) and **`DebtService::payDebt`** apply the same swing: zero the paid debt and apply the excess via **`DebtService::applyInterFamilyPairNet`** (swapped direction; nets/merges so A→B and B→A open balances are not both left active). Optional `debt_id` on `POST/PUT`-validated payloads also supports create and update for payer-side debt-payment expenses. When set, creates/updates a categorized **expense** for the payer, mirrors an **`is_debt_payment` income** for an in-family **creditor** (with `mirror_transaction_id` linkage), and keeps `debts.balance` in sync by rolling back the old payment amount and applying the edited amount. Split is supported on these debt-payment expenses (creating/recreating `transaction_splits` and pending split debts for non-payer participants); advance fund remains disabled for debt-payment expenses. Creditor repayment income remains excluded from `MonthCloseoutService` gross income (same rule as existing `get debts`/`payDebt` flows). **`GET /month-summary`** exposes `debt_repayments.{paid,received}` for viewer-scoped repayment lines (creditor **received** lines stay out of income **category** totals). Payer-side amounts also flow into **`category_totals`** under the expense’s **category** when set, else **Uncategorized Debt Payments**: **`paid` includes any family member listed on payer-side splits**, and **`amount`** is each viewer's **split share** (`transaction_splits.amount`) for split repayments while **`received`** stays the creditor mirror **`transactions.amount`** (full cash-in to that leg).

**Creditor benefit expense:** After an in-family debt repayment creates creditor income, the creditor may record a linked normal **expense** (`is_debt_payment_benefit`, `debt_payment_income_id`) for the same amount/date via `POST/PUT/DELETE /transactions/{income}/debt-payment-benefit` (`StoreDebtPaymentBenefitRequest`). Supports category, description, split (+ pending split debts), advance fund, remaining-exclusion, and necessity. Amount/date follow the income row (synced on debt-payment edit; cascade-deleted with the debt-payment pair). Counts as a normal expense in totals/closeout/bank balance. UI: `DebtPaymentBenefitForm.vue` from Transactions (Record as expense / Also recorded as expense).

**Exclude-from-remaining sub-feature:** Classic closeout only. Expense transactions with `advance_fund_id` can be marked `exclude_from_expense_basis=true` (not allowed on splits, requires an active percentage-of-remaining fund rule targeting the advance fund). These are excluded from classic remaining-after-expenses math; advance settlement still deducts from the fund. **Family pooled ignores this flag in math and UI**; new writes store `false`, existing stored flags are left in place if the row is edited while pooled.

**Necessity sub-feature:** Every expense (including splits and debt payments) has `is_necessity` (default true). Family pooled charity is **income − necessities**. This flag is independent of remaining-exclusion. Category defaults: `is_necessity_default` (default true) is family-shared on the `categories` row.

**Debt association sub-feature (income):** Optional `income_debt_mode` on income payloads:
- `none`: regular income
- `existing`: links income to a debt the user owes, increments `balance`, and records the draw in `debts.income_additions` (principal `amount` unchanged)
- `receipt`: links income to an existing debt as bank proof of receipt (`is_loan_receipt`); balance and principal unchanged
- `new`: creates a debt inline (external creditor name or family-member creditor) and links the income row
These rows remain regular income (`is_debt_payment=false`) and continue to count toward closeout gross-income calculations **unless** `is_external_repayment_mode` is also active (see below). `income_debt_mode` can now be **combined** with `is_external_repayment_mode` on the same income transaction (e.g. loan proceeds used to cover past expenses). When combined: the debt is created/linked immediately, and `is_repayment=true` is set so the income is excluded from closeout gross income and the linked expenses are marked `is_repaid`.

---

## 3b. Expense Repayment Linking

**What it does:** When User B repays User A for expenses User A paid on B’s behalf, an **income** transaction on A’s account links to one or more of A’s **expense** rows and creates mirror **expense** rows on B’s account for closeout/visibility.

| Flag / column | Meaning |
|---|---|
| `is_repayment` | User A’s repayment **income** — excluded from A’s gross income (closeout + month summary + Transactions page totals). |
| `is_repaid` | User A’s original **expense** — excluded from A’s expense basis/totals; grayed out in `Transactions.vue`. |
| `is_repayment_mirror` | Auto-created **expense** on User B — **included** in B’s expense totals (may show “Needs Review” in the UI). |

| Layer | Files |
|---|---|
| Schema | `transaction_repayment_links` (`repayment_transaction_id`, `repaid_transaction_id`, `mirror_transaction_id`, `repaid_user_id`, `amount`, `is_external_repayment`); columns on `transactions` |
| Model | `app/Models/TransactionRepaymentLink.php`; relations on `Transaction` (`repaymentLinks`, `repaidByLink`, `mirrorRepaymentLink`) |
| Service | `app/Services/TransactionRepaymentService.php` — `createRepaymentLinks`, `createExternalRepaymentLinks`, `deleteRepaymentLinks`, `handleRepaymentForTransaction` |
| HTTP | `TransactionController` (store/update/destroy + `GET /transactions/repayable-expenses`); `PlaidImportController` confirm, confirm-split, restore-from-dismiss, correct-auto-created |
| Validation | `TransactionPayloadValidationRules` — `is_repayment_mode`, `is_external_repayment_mode`, `repayment_for_user_id`, `repayment_links` (external mode: auth user's expenses only, no mirror; mutually exclusive with family repayment, debt received, and `income_debt_mode`) |
| Frontend | `TransactionForm.vue` (FAB + Transactions edit/create), `PlaidImportRepaymentOptions.vue`, `PlaidImportSplitLineOptions.vue`, `PlaidImportReview.vue` (all create paths + suggested-group banner), `Transactions.vue` (totals, badges, edit lock) |
| Plaid sync | `PlaidMatchingService::findRepaymentGroupMatch` → `raw_payload.suggested_repayment_group` on pending imports |

**Totals / closeout:** User A’s repaid expenses and repayment income are excluded from remaining-basis math (`MonthCloseoutService`, `MonthSummaryController` `rule_preview.basis`) and from Month Summary **You** / **Family** category totals (hard-closed months included). Month Summary drops a row when **`is_repayment` / `is_repaid` is set or a `transaction_repayment_links` row exists**, so older linked reimbursements still stay out of category totals if only the link was saved. User B’s mirror expenses count normally toward B’s expenses. External reimbursements have no mirror. Plain income/expense pairs that were never linked still count (the only option before external reimbursement existed on 2026-06-02).

**Delete cascade:** Deleting repayment income runs `deleteRepaymentLinks` first (clears `is_repaid` on linked expenses, resets any `plaid_pending_imports` linked to mirror transactions to `pending` with `transaction_id` null, deletes mirror rows and pivot rows), then removes the income row.

---

## 4. Categories

**What it does:** Manage income and expense categories per family; each category is **either** income **or** expense (not both). **Expense** categories can optionally define a family-shared default split template and family-shared necessity default, plus per-user defaults for advance fund and remaining-exclusion. On **Categories**, tap a row to open the edit sheet; **Add Category** creates a new one. Delete remains a separate control per row so it does not trigger edit.

| Layer | Files |
|---|---|
| Backend | `CategoryController` (index, store, update, destroy, syncPlaidMerchantRules) |
| Service | `app/Services/PlaidMerchantRuleCategorySync.php` |
| Model | `app/Models/Category.php` |
| Request | `app/Http/Requests/StoreCategoryRequest.php`, `app/Http/Requests/SyncPlaidMerchantRulesFromCategoriesRequest.php` |
| Frontend | `resources/js/pages/Categories.vue`, `resources/js/components/IconPicker.vue` |

**`split_default` / `advance_fund_id`:** Only honored when `is_expense` is true. `split_default` and `is_necessity_default` are stored on the shared `categories` row; `advance_fund_id` is stored in `category_user_defaults` (per user/category). The transaction form applies these defaults only when the active transaction **type is expense**. If the category enables split (`is_split_default` with `split_default`), the form turns **split** on and fills **equal shares across the current family** (`familyUsers`); the stored `split_default` JSON documents the category for reference but does not pre-fill those percentages in the transaction form.

Expense categories can set family-shared `is_necessity_default` (default true; used for family-pooled charity). Any family member saving the category updates that shared default. Categories with `advance_fund_id` (expense only) can also set `exclude_from_expense_basis_default=true` per user/category. Remaining-exclusion requires the same fund rule constraint as the transaction flag. When set, new transactions in that category auto-default those flags for that user **on classic closeout only** (family pooled does not apply remaining-exclusion defaults). Saving a category copies family necessity onto every member's Plaid merchant rules and copies the **saver's** personal advance / remaining-exclusion onto the saver's rules only (other members' learned advances are left alone). **Apply defaults to bank learning** applies the signed-in user's personal defaults plus family necessity onto **their** merchant rules.

---

## 5. Funds (Personal Savings Buckets)

**What it does:** Each user has personal "funds" — named savings buckets with a running balance. Households can also have **family** funds (`family_id` on the row). `GET /funds` merges the signed-in user’s **personal** funds (`family_id` null) with all **family** funds for their family so a fund the user created as family-scoped appears once (`scope: 'family'`), not again as personal.

| Layer | Files |
|---|---|
| Backend | `FundController` (index, store, update, destroy, showRules, storeRule, updateRule, borrow, sweep, overrideBalance, repayFund) |
| Service | `app/Services/FundService.php` |
| Models | `app/Models/Fund.php`, `app/Models/FundRule.php`, `app/Models/FundMovement.php` |
| Requests | `SweepFundRequest`, `OverrideFundRequest` (used); `StoreFundRequest` / `StoreFundRuleRequest` / `UpdateFundRuleRequest` unused (inline validation) |
| Frontend | `resources/js/pages/Funds.vue` (personal + family cards; delete control; **Override** sheet; fund History modal shows **By {name}** per movement including **Manual Override**; `GET /funds` eager-loads `movements.user`). **Edit Rule** on this page `PUT`s the removed `/fund-rules/{id}` path — use **Closeout Rules** instead. |
| Policy | `app/Policies/FundPolicy.php` |

**Fund Rules:** Define how income is automatically allocated. Each rule has:
- `allocation_type`: `percentage` or `fixed`
- `allocation_base`: `gross_income`, `net_income`, or `remaining`
- `order`: processing priority
- `is_active`: whether the rule runs

**Starting Balance:** Funds can be created with an optional `starting_balance`. If provided and > 0, a `FundMovement` of type `'initial_value'` is created to track the initial funding, and the fund balance is set to that value.

**Advance Fund Settlement:** Funds can be targeted by expense transactions via the `advance_fund_id` field. During month hard-close, `MonthCloseoutService::applyFundAdvances()` sums all advances and decrements the fund balance with an `'advance_settlement'` movement. This happens independently of normal fund rules.

**Manual Override:** `POST /funds/{id}/override` sets `fund.balance` to an explicit value. Creates a `FundMovement` (`type=manual_override`, signed delta, description `Set to $X.XX`) and **no** `Transaction`. No closed-month guard. Month Summary **Fund In/Out** excludes this type (same as `savings_sweep`). History on Funds labels the row **Manual Override**. Tests: `tests/Feature/FundOverrideTest.php`.

**Delete:** `DELETE /funds/{id}` is authorized (`FundPolicy::delete`) then `$fund->delete()` with no detach of `transactions.advance_fund_id`. On Railway MySQL this 500s with SQLSTATE 23000 / 1451 when any transaction still advances against the fund. `Funds.vue` only logs the error. See `docs/ai/09-known-decisions.md`.

---

## 6. Fund Borrowing

**What it does:** A user can borrow money from their fund. This creates an income transaction (tagged `is_borrow=true`), decrements the fund balance, and creates a debt record linking the user to their fund.

| Layer | Files |
|---|---|
| Backend | `POST /funds/{fund}/borrow` → `FundController::borrow` |
| Service | `app/Services/FundService.php::borrowFromFund` |
| Models | `Fund`, `FundMovement`, `Debt`, `Transaction` |
| Frontend | `resources/js/pages/Funds.vue` (borrow form inline) |

---

## 7. Fund Repayment

**What it does:** A user repays a fund debt. This creates an expense transaction (`is_debt_payment=true`), increments the fund balance, creates a `FundMovement` (type=`repayment`), and decrements the debt balance.

| Layer | Files |
|---|---|
| Backend | `POST /debts/{debt}/repay-fund` → `FundController::repayFund` |
| Service | `app/Services/FundService.php::repayFund` |
| Frontend | `resources/js/pages/Funds.vue` (repay form inline) |

---

## 8. Debts

**What it does:** Track money owed between family members. Debts are created automatically from split transactions. They can also be created manually. Payments reduce the `balance` field.

**Monthly interest at closeout:** Debts can opt into interest with `interest_enabled` + `interest_rate` (APR) and optional `loan_received_date`. During hard-close, `MonthCloseoutService` applies interest to eligible debts across the family using a daily-rate model (`APR / 365`) over the closed month, factoring in in-month debt-payment expense transactions so mid-month payments reduce subsequent accrual. `interest_last_applied_at` is stamped to the closed month-end date regardless of when closeout is run. Interest increases `balance` only (not original `amount`) and writes a history entry into `interest_accruals`.

**Split debts & hard-close:** When a split transaction is created, temporary `is_pending_closeout=true` debts are created. These are hidden from the Debts page (GET /debts filters them out). On hard-close, `MonthCloseoutService::consolidatePendingSplitDebts` includes pending rows whose linked transaction is in the closed month **or** whose `transaction_id` is null (orphans left when a split transaction was deleted under the old `nullOnDelete` FK). Those rows are **netted per person-pair** (if A owes B $10 and B owes A $5, only one $5 debt remains from B to A). The resulting net is applied via **`DebtService::applyInterFamilyPairNet`**, which also nets against any **existing confirmed debt in the opposite direction** before increasing/creating same-direction debt (so closeout cannot leave both A→B and B→A with positive balances). All included pending split rows are then deleted. Deleting a split transaction now cascades to remove its linked split-debt rows (`debts.transaction_id` → `cascadeOnDelete`).

**Payment guard:** `DebtService::payDebt` rejects attempts to pay `is_pending_closeout=true` debts, directing users to wait for the month's hard-close.

|| Layer | Files |
||---|---|
|| Backend | `DebtController` (index, store, payDebt, `paymentHistory`), `DebtController::splitDebtSummary` |
|| Service | `app/Services/DebtService.php`, `app/Services/MonthCloseoutService.php::consolidatePendingSplitDebts`, `app/Services/MonthCloseoutService.php::applyMonthlyDebtInterest` |
|| Model | `app/Models/Debt.php` |
|| Request | `app/Http/Requests/PayDebtRequest.php` |
|| Frontend | `resources/js/pages/Debts.vue` |
|| Policy | `app/Policies/DebtPolicy.php` (not actively invoked) |

**Debt creation sources:**
1. Automatic (split transaction, `is_pending_closeout=true`): via `TransactionService`
2. Automatic (fund borrow): via `FundService`
3. Manual: `POST /debts`

**Debt payment (`DebtService::payDebt`):** Creates two transactions — an expense for the debtor, and an income for the creditor (if `creditor_id` is not null / not a fund debt). Rejects pending split debts. External debts (`creditor_id` null) still cap payment at remaining balance; **in-family overpayment** zeros the paid debt and applies the excess via **`applyInterFamilyPairNet`** (swapped direction; merges into an existing reverse debt when present; links new reverse debts via `reversed_from_debt_id` and records `direction_reversals` when merging). Accepts optional `transaction_date` so debt payments use the user-selected date instead of always defaulting to today. **`GET /debts/{debt}/payments`** returns `{ entries, contributions, remaining, remaining_* }`. `entries` is a viewer-scoped timeline (creditor sees income legs; others see expense legs) with `split_breakdown` when applicable. For personal inter-family running debts it **aggregates overpayment reversal lineage**, not every independent loan between the pair. Synthetic `'initial_value'` rows use principal-only origin (`amount - sum(contributions) - incoming direction_reversals`). In `Debts.vue`, loan and payment rows share one layout with `From → To` labels; remaining and closeout additions use the lineage envelope; repayments show as **emerald negative** values; closeout contribution additions stay **red positive**; closeout-tagged payment rows include viewer-direction copy ("paid by you" vs "received by you").

**Initial value history:** Loan starts (and direction-reversal initials after overpayment) appear as `'initial_value'` timeline entries with creditor → debtor flow metadata.

**Debt page inter-family display simplification:** On `Debts.vue`, inter-family debts (`creditor_id` present) hide the inline **Original** amount in debt cards and hide the history modal summary's "original" amount text, showing only the remaining balance summary on that page. Those inter-family cards also hide progress bars and `% paid/% collected` labels.

---
## 9. Family Management (My Family)

**What it does:** Allows `head_of_household` or `admin` to view their family, add/remove members.

| Layer | Files |
|---|---|
| Backend | `GET /my-family`, `POST /admin/families/{family}/users`, `DELETE /admin/families/{family}/users/{user}` → `AdminController` |
| Middleware | `can:manage_family` |
| Frontend | `resources/js/pages/MyFamily.vue` |

---

## 10. Admin — Users

**What it does:** Global admin can view all users, create, update, delete. Update supports optional password reset for the edited user (blank password keeps existing hash).

| Layer | Files |
|---|---|
| Backend | `GET/POST/PUT/DELETE /admin/users` → `AdminController` |
| Middleware | `can:admin` |
| Frontend | `resources/js/pages/admin/Users.vue` |

---

## 11. Admin — Families

**What it does:** Global admin can view all families, create families.

| Layer | Files |
|---|---|
| Backend | `GET /admin/families`, `POST /admin/families` → `AdminController` |
| Middleware | `can:admin` |
| Frontend | `resources/js/pages/admin/Families.vue` |

---

## 12. Admin — Categories (Broken / Incomplete)

**What it does:** Intended to let admins manage categories. Route exists in the Vue router, but `POST /admin/categories` does not exist in `web.php`.

| Layer | Files |
|---|---|
| Backend | `Route::view('/admin/categories', 'app')` (SPA shell only — no JSON endpoint) |
| Frontend | `resources/js/pages/admin/Categories.vue` |
| Status | **Broken** — category writes go to the regular `/categories` endpoints, not admin-specific ones |

---

## 13. Month Summary

**What it does:** Financial overview for a specific past or current month. Shows close status, spending by category (month summary UI lists the top four expense and income categories by amount with an expand control and section totals), **split balances this month** (**`member_balances`** — split expenses including split debt repayments, excluding closeout-generated rows; the split history modal groups transactions by category with a **signed category total** on each header row), monthly fund in/out activity, projected closeout allocations, and (for hard-closed months) title savings with completion toggles. Accessible from the Dashboard (and any deep link). The **View month** selector shares **`useSelectedMonth`** with Transactions. The **Hard Close** action is gated in the UI by **`user.can_manage_family`** (same as the hard-close endpoint), not `is_admin` alone. For already hard-closed months, the same permission gate exposes an **Undo Hard Close** action (with destructive confirmation) that calls `/closeout/undo-hard-close`.

| Layer | Files |
|---|---|
| Backend | `GET /month-summary?year=&month=` → `MonthSummaryController::show` |
| Service | `app/Services/MonthCloseoutService` (read-only `isHardClosed`, `getMonthStatus`) |
| Models | `Transaction`, `TransactionSplit`, `FundRule`, `FamilyCloseoutRule`, `MonthHardClose`, `Debt`, `Fund` (all read-only) |
| Frontend | `resources/js/pages/MonthSummary.vue` (route: `/month-summary/:yearMonth`); **`useSelectedMonth`** shared with Transactions; **`resources/js/pages/Transactions.vue`** shows the same **`member_balances`** as **Split balances (this month)** when a calendar month (not **Custom Range**) is selected |
| Tests | **`tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`** guards **`category_totals`** (**solo expenses exclude `is_closeout_initiated`; viewer income excludes `is_borrow`**) stays aligned with **`rule_preview.basis.total_expenses`** / **`gross_income`**, plus **`member_balances`** (split-expense net includes split debt-payment parents, omits closeout split parents, nets to zero), plus **external reimbursements** excluded from You/Family category totals after hard close (including link-only rows missing flags). **`tests/Feature/FamilyExpenseViewTest.php`** covers household overlay totals and excludes inter-member debt payments from **`family_category_totals`**. **`tests/Feature/MonthCloseoutTransactionDateTest.php`**, **`PreviewHardCloseConsistencyTest.php`**, **`CloseoutSnapshotTest.php`**, **`FamilyPooledCloseoutTest.php`**, **`CloseoutShortfallCarryTest.php`** add further month-summary / closeout coverage |

**Response shape:** `{year, month, is_hard_closed, close_status, category_totals, category_transactions, member_balances, rule_preview, closeout_preview, fund_advance_transactions, fund_movements, debt_repayments, title_savings}` plus optional `family_category_totals` / `family_category_transactions` when `view_family_expenses` is true **or** that month’s closeout mode is `family_pooled`

- `category_totals`: **viewer-scoped** category totals for the authenticated user only (solo incomes **excluding `is_borrow`** so fund borrows align with **`rule_preview.basis.gross_income`**; solo expenses **excluding `is_closeout_initiated`** so hard-close ledger lines align with **`rule_preview.basis.total_expenses`**; viewer’s shares of split expenses; **tracked debt repayments** you pay merge into their **transaction category** when `category_id` is set, otherwise into a synthetic **Uncategorized Debt Payments** row with `category_id=-1`), sorted expenses then income by total descending
- `family_category_totals` / `family_category_transactions`: household overlay (same exclusion flags as viewer totals; split expenses counted **once at full amount**; **inter-member debt payments** — one family member paying another — omitted from family expense totals while viewer `category_totals` still include them; rows include `user_id` / `user_name`). Included when `view_family_expenses` is on **or** the month’s closeout mode is `family_pooled` (so necessity totals can show a family pooled amount without turning on the Settings overlay). Does not change `member_balances`, `rule_preview`, `fund_movements`, or `title_savings`. When the preference is on, `debt_repayments` also includes `family_debt_paid` (not added for family pooled alone).
- `category_transactions`: per-category detail rows for month-summary category buckets, keyed as `{type}_{categoryId}` (uncategorized key uses `null`; synthetic uncategorized debt repayments use `expense_-1`). Each row includes `{id, transaction_date, description, amount, is_split, is_necessity, category_id, category_name, category_icon, user_id, user_name, split_breakdown[]}` and follows the same viewer-scoped inclusion rules as `category_totals` (split rows use viewer share amounts). Month Summary sums expense rows by `is_necessity` for **Total necessities** / **Total non-necessities**.
- `member_balances`: net split-expense IOUs between the auth user and each other family member for **`is_split` expenses dated in that month (**includes** split debt repayments, **excludes** **`is_closeout_initiated`** parents); only members with a non-zero net appear
- `fund_movements`: monthly fund movement summary for funds visible to the auth user, grouped by fund with in/out/net totals and movement lines
- `fund_advance_transactions`: map keyed by fund id (string) → array of viewer expense rows with `advance_fund_id` set in that month (`id`, `transaction_date`, `description`, `amount`, `category_name`, `category_icon`, `exclude_from_expense_basis`, `is_necessity`); same scope as closeout advance netting
- `rule_preview`: viewer slice of the closeout computation (`ClassicCloseoutEngine` or leftover personal remaining rules in family pooled). `{basis: {gross_income, total_expenses, gross_allocations_total, remaining_after_expenses}, expense_closeout_basis: {lines: string[]}, rules: [...]}`. Open months are a live dry-run; hard-closed months read **`results_snapshot`** (or artifact reconstruction). Each rule includes `destination_id` when applicable. **Gross-base rule iteration stops once the gross pool is exhausted** (same **`$grossRemaining <= 0`** stop as **`ClassicCloseoutEngine`**), so oversized **percentage-of-gross-income** projections do not run after earlier rules consumed the pool; **subsequent gross rules still appear with `projected_amount` 0** for ordering parity with saved rules. **`destination_type=debt`**: **`projected_amount`** is the **nominal** rule allocation (before cap); **`net_after_advances`** is the **capped** payoff using a running preview debt balance across rules (**matches `CloseoutAllocationWriter`**); **`gross_allocations_total`** uses the capped amount. **`remaining_after_expenses`** is **signed**. It is the allocation pool (income minus non-advance expenses minus shortfall brought forward) after full gross-base deposits. Basis also includes **`advances`**, **`shortfall_brought_forward`**, and **`shortfall_carried_forward`**. A negative value carries on `results_snapshot.shortfall`. **`non_advance_expenses`** and **`gross_taken_from_pool`** are what the classic closeout summary row subtracts (spending no fund covered, and the full gross deposits). **`gross_allocations_total`** remains the net-of-advances figure (fund deposits minus advances already inside **`total_expenses`**). **`total_expenses`** stays aligned with category totals, which still include advances. Family basis adds **`non_advance_necessary_expenses`** for the charity-base line. Remaining itself subtracts the full deposits from the allocation pool. **`expense_closeout_basis.lines`** documents which transactions count toward **`basis.total_expenses`** (same rules as **`MonthCloseoutService::expenseTotalTowardRemainingBasis`**). Fund-destination rows include **`net_after_advances`** (subtracts month **`advance_fund_id`** totals against that destination fund, applied in rule order across multiple rules targeting the same fund; **negative net allowed**) plus **`fund_advance_outstanding_before`** for captioning **projected − advances**
- `closeout_preview`: `{mode: classic|family_pooled, source: live|snapshot|reconstructed, family}` — family pipeline (surplus, remaining after charity, leftover split) when mode is family pooled; `family` is null in classic mode
- `debt_repayments`: `{paid, received}` arrays for repayment rows in the selected month (shown in a dedicated section in `MonthSummary.vue`); **`paid[].amount`** is the viewer's share for split payer-side repayments (**`received[].amount`** remains the creditor income line total); **`paid[].is_family_debt`** flags family-shared debts. When **`view_family_expenses`** is on, **`family_debt_paid`** lists each family-shared debt with **`you_amount`** / **`family_amount`** for that month
- `title_savings`: closeout title allocations for the authenticated user in hard-closed months, each with `{id, title, amount, is_completed, completed_at}`; UI can mark complete/incomplete via `/title-savings/{id}/complete`

---

## 14. Fund rules and closeout allocation

**What it does:** Families choose **Classic** (per-user `FundRule`s) or **Family pooled** (`families.closeout_mode`) from **Closeout Rules** (not Settings). The Classic / Family pooled toggle is shown when `GET /family/closeout-settings` returns `can_manage` (head of household or system admin). Users define personal `FundRule` rows (percentage/fixed, gross vs remaining, destination fund/debt/title) on the **Closeout Rules** page (`GET`/`POST`/`PUT`/`DELETE /closeout-rules`). Family pooled adds family-level `FamilyCloseoutRule` rows (`GET`/`POST`/`PUT`/`DELETE /family/closeout-rules`; surplus + remaining-after-charity). **`POST`/`PUT`** reject a duplicate **`destination_title`** when **`destination_type=title`** and **`is_active`**, scoped to that user — one active title bucket name per closeout-rule set (UI + **`CloseoutAllocationWriter`** both avoid ambiguous **`CloseoutTitleSaving.rule_id`**). Rules can also set optional `closeout_expense_category_id` for generated closeout movement rows. Rules are applied when a month is **hard-closed** (`MonthCloseoutService` + closeout engines), not when each income transaction is posted. Hard close can pass `carry_excess_forward` so charity or gross-income rules still run and the rest is stored as excess for next month. Hard close stores `settings_snapshot` + `results_snapshot` so closed months do not re-run live rules.

| Layer | Files |
|---|---|
| Trigger | `MonthCloseoutService` during hard-close (not `TransactionService::createTransaction`) |
| Per-income helper | `app/Services/FundService.php::processIncome` — **not invoked** from `TransactionService` today |
| Models | `FundRule`, `FamilyCloseoutRule`, `Fund`, `FundMovement`, `Debt`, `CloseoutTitleSaving`, `MonthHardClose` (as applicable) |
| Tests | `tests/Feature/FundAllocationTest.php` — asserts **no** immediate allocation on income create (no `fund_movements`), plus fund **borrow** success and insufficient-balance failure (see `docs/ai/09-known-decisions.md`, heading *Fund rules are not applied on income save*). **`tests/Feature/PreviewHardCloseConsistencyTest.php`** — **`GET /month-summary` `rule_preview`** debt-rule basis (`gross_allocations_total`, **`remaining_after_expenses`**) aligns with capped paydown vs hard-close. **`tests/Feature/MonthCloseoutTransactionDateTest.php`** covers closeout dates and broader preview parity. **`tests/Feature/UndoHardCloseTest.php`** covers endpoint guards and full artifact reversal. **`tests/Feature/CloseoutSnapshotTest.php`**, **`FamilyCloseoutModeTest.php`**, **`FamilyPooledCloseoutTest.php`**, **`CloseoutLegacyDataBackfillTest.php`**, **`CloseoutExcessCarryTest.php`** cover history freeze, mode toggle, family-pooled math, legacy snapshot backfill, and passing excess to the next month. |

**Debt destination date behavior:** If a closeout rule allocates to a debt, the generated debt-payment transaction is dated:
- today's date when closing the current month
- month-end of the closed month when closing a non-current month

**Closeout movement transactions:** Hard-close now records user-visible closeout movement expenses in Transactions:
- `destination_type=fund`: creates closeout-tagged expense + `FundMovement(closeout_allocation)`; family-pooled family-rule rows set `closeout_scope=family` and appear under **Family closeout fund movements**
- `destination_type=debt`: creates closeout-tagged debt-payment expense (with optional rule category)
- `destination_type=title`: no transaction at hard-close; completion creates a closeout-tagged expense when marked done
- Closeout-tagged expense rows are excluded from closeout expense-basis math so they do not affect the same closeout run’s remaining-pool calculations

**Fund movement month scoping:** In `GET /month-summary`, closeout movement types (`closeout_allocation`, `advance_settlement`) are scoped by their tagged closeout month in movement descriptions, while non-closeout movement types still use transaction date or movement month as appropriate. This keeps late-run closeouts (e.g., April closeout executed in May) in the April summary.

**Remaining percentage basis:** During hard-close and month-summary preview, each `allocation_base='remaining'` + `allocation_type='percentage'` rule uses the same shared remaining basis (post-expense and post-gross-allocation) rather than a cascading percentage-on-percentage reduction.

---

## 15. Bank Account Balance Tracking

**What it does:** An opt-in per-user feature that tracks the user's real bank account balance in real time. The user sets an anchor balance from the Dashboard (their current bank statement amount). The app then computes a running expected balance by applying all subsequent transactions the user owns as debits or credits. Split expense payers are debited the FULL transaction amount (they fronted the whole bill — the split participants' portions come back when debts are paid). After a month is hard-closed, any title savings that were generated by closeout rules appear in the MonthSummary page with a "Mark Done" toggle; completing a title saving signals the user transferred/spent that reserved money and reduces the computed bank balance.

| Layer | Files |
|---|---|
| Backend controller | `app/Http/Controllers/BankBalanceController.php` |
| Form request | `app/Http/Requests/UpdateBankBalanceRequest.php` |
| Models updated | `app/Models/User.php` (3 new columns), `app/Models/CloseoutTitleSaving.php` (2 new columns) |
| Controller updated | `app/Http/Controllers/MonthSummaryController.php` (adds `title_savings` to response) |
| Frontend — Dashboard | `resources/js/pages/Dashboard.vue` (bank balance card with inline edit) |
| Frontend — MonthSummary | `resources/js/pages/MonthSummary.vue` (title savings completion section) |

**Computed balance formula:**

```
computed_balance = bank_balance (anchor)
+ SUM(income transactions WHERE user_id = user.id AND transaction_date >= bank_balance_set_at) − SUM(expense transactions WHERE user_id = user.id AND transaction_date >= bank_balance_set_at) − SUM(completed CloseoutTitleSavings WHERE user_id = user.id AND completed_at::date >= bank_balance_set_at)
```

**Key design rule — split expense payers:** Because split expense transactions have `user_id = payer`, the full `amount` field is included in the expense sum above. Non-paying participants' share creates a `Debt`; their bank balance is not affected until they make a debt payment expense (which IS on their `user_id`).

**API surface:**

| Method | Route | Purpose |
|---|---|---|
| GET | `/bank-balance` | Returns enabled state, anchor, set date, computed balance, and delta breakdown |
| PUT | `/bank-balance` | Sets/updates anchor balance (resets `bank_balance_set_at` = today) and/or toggles feature |
| POST | `/title-savings/{id}/complete` | Marks a CloseoutTitleSaving as completed |
| DELETE | `/title-savings/{id}/complete` | Reverses completion of a CloseoutTitleSaving |

**`GET /bank-balance` response shape:**
```json
{
  "enabled": true,
  "bank_balance": 5000.00,
  "bank_balance_set_at": "2026-05-06",
  "computed_balance": 4650.00,
  "delta": {
    "income": 200.00,
    "expense": 550.00,
    "title_savings_completed": 0.00
  }
}
```

When feature is disabled or no anchor set, `computed_balance` and `delta` are null.
