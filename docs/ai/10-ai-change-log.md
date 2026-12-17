# 10 — AI Change Log

This file records all significant changes made by AI agents. Add an entry at the top after each session that modifies the codebase.

Format:
```
## YYYY-MM-DD — [Feature/Change Summary]
- Files touched: ...
- Behavioral impact: ...
```

---

## 2026-12-17 — Pass closeout excess to the next month

- Files touched: `app/Services/Closeout/{CloseoutExcessCarry,CloseoutEngine,CloseoutRulePreviewBuilder,ClassicCloseoutEngine,FamilyPooledCloseoutEngine}.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/{MonthCloseoutController,MonthSummaryController}.php`, `resources/js/components/CloseoutExcessSheet.vue`, `resources/js/pages/{MonthSummary,Transactions,Dashboard}.vue`, `tests/Feature/CloseoutExcessCarryTest.php`, `docs/ai/{01-architecture,02-backend-laravel,03-frontend-vue,04-database,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Hard close can pass the money after charity (family pooled) or after gross-income rules (classic) to the next month instead of applying the later closeout rules. Charity and gross-income rules still allocate. Next month adds that excess after charity or gross-income rules, so it is not tithed again. The default close still applies the rules. Month Summary, Dashboard hard close, and single-member Close Out ask when there is a positive amount to pass. A shortfall still carries when the month is short. Undo drops the excess for later open months.

## 2026-12-09 — Custom name for a bank connection

- Files touched: `database/migrations/2026_12_09_222817_add_custom_name_to_plaid_items_table.php`, `app/Models/PlaidItem.php`, `app/Http/Controllers/PlaidController.php`, `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/UpdatePlaidItemRequest.php`, `routes/web.php`, `resources/js/pages/{BankConnections,Transactions,PlaidImportReview}.vue`, `resources/js/support/plaidItemLabel.js`, `tests/Feature/PlaidItemCustomNameTest.php`, `docs/ai/{02-backend-laravel,03-frontend-vue,04-database,06-feature-map,08-api-routes,10-ai-change-log}.md`
- Behavioral impact: On Bank connections, **Add name** / **Rename** stores an optional label (`PUT /plaid/items/{id}`). That name is the title in the connected-banks list and the text on bank pills (Transactions and import review). With no custom name, those places still show the Plaid institution. When the custom name differs, the list and the bank-import sheet also show the institution underneath.

## 2026-12-02 — Sync two months ago from a split button

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `resources/js/pages/BankConnections.vue`, `resources/js/components/SyncMonthSplitButton.vue`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/{02-backend-laravel,03-frontend-vue,06-feature-map,08-api-routes,10-ai-change-log}.md`
- Behavioral impact: Bank connections keeps **Sync this month** (and **Sync all banks this month**) as the main button. A chevron on the right opens **Last month** and **Two months ago**, with the calendar month name under each. `POST /plaid/sync-two-months-ago` and `POST /plaid/items/{id}/sync-two-months-ago` pull that calendar month the same way as the existing month syncs.

## 2026-11-16 — Charity still runs when income covers necessities

- Files touched: `app/Services/Closeout/FamilyPooledCloseoutEngine.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/CloseoutShortfallCarryTest.php`, `docs/ai/{02-backend-laravel,03-frontend-vue,07-workflows,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Family charity is no longer skipped just because other spending makes the month short. If income still covers necessities the funds did not pay for, after any shortfall brought forward, charity allocates from that base. The charity amount is added to the carried shortfall. Rules that run after charity still allocate nothing once that larger hole is negative.

## 2026-11-16 — Closeout summary row matches Remaining

- Files touched: `app/Services/Closeout/{CloseoutRulePreviewBuilder,FamilyPooledCloseoutEngine}.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/{CloseoutShortfallCarryTest,FamilyPooledCloseoutTest,MonthCloseoutTransactionDateTest}.php`, `docs/ai/{03-frontend-vue,06-feature-map,10-ai-change-log}.md`
- Behavioral impact: The classic closeout summary row now subtracts spending no fund covered and the full gross-base deposits, so those figures plus any shortfall brought forward add up to Remaining. Advances stay in **Total expenses** at the top of the month and are listed separately on the closeout row. Each fund rule still shows deposit minus advances. Family pooled **Necessary expenses** in the closeout box is necessities the funds did not cover, so it matches the charity base when the month is not short.

## 2026-11-16 — Closeout shortfall carry and advance pool

- Files touched: `app/Services/Closeout/{CloseoutShortfallCarry,CloseoutTotals,CloseoutRulePreviewBuilder,ClassicCloseoutEngine,FamilyPooledCloseoutEngine}.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/{CloseoutShortfallCarryTest,FamilyPooledCloseoutTest,MonthCloseoutTransactionDateTest}.php`, `docs/ai/{01-architecture,02-backend-laravel,03-frontend-vue,06-feature-map,07-workflows,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Hard close no longer lets rules add money when the household (or classic user) spent more than it earned after advances. The allocation pool is income minus expenses that are not advances, minus any shortfall brought forward from the previous hard-closed month. If that pool is zero or negative, charity, gross, remaining, and leftover rules allocate nothing and the hole carries to the next month. Advances still settle in full against their fund and are not counted again in that hole, so a fund changes by the new deposit minus the full advance. A positive leftover does not carry. Family pooled stores one shortfall; classic stores each member. Switching modes splits or sums that amount. Undo drops the snapshot so later open months no longer see it; already closed later months stay frozen. Month Summary shows the brought-forward and carried amounts.

## 2026-11-16 — Month summary necessity totals

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/{01-architecture,02-backend-laravel,03-frontend-vue,06-feature-map,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: **Your Expenses** shows tappable **Total necessities** and **Total non-necessities** above **Total expenses**. Amounts follow the same category-expense rows, split by `is_necessity`. When the month is family pooled, or **View all family expenses** is on, each row shows **You** and **Family**; otherwise a single personal total. Tapping opens those transactions (Personal / Family switch when both amounts are shown). `GET /month-summary` category transaction rows include `is_necessity`, `category_id`, `category_name`, and `category_icon`. Household category totals and transactions are also returned when the month’s closeout mode is `family_pooled`, even if the Settings overlay is off. `debt_repayments.family_debt_paid` stays limited to that Settings toggle.

## 2026-09-04 — Mark an expense as sent to a family member

- Files touched: `app/Services/DebtService.php`, `app/Services/TransactionService.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `app/Http/Requests/{StoreTransactionRequest,StoreImportConfirmRequest,CorrectAutoCreatedImportRequest,RestoreDismissedImportRequest,ConfirmSplitImportRequest}.php`, `app/Http/Controllers/PlaidImportController.php`, `resources/js/components/{FamilyTransferOptions,TransactionForm,PlaidImportSplitLineOptions}.vue`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/{DebtRepaymentTransactionTest,PlaidImportTest}.php`, `docs/ai/{00-repo-overview,02-backend-laravel,03-frontend-vue,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Creating an expense (FAB or bank review confirm / split line) can mark **Sent to a family member** (`transfer_to_user_id`). That is mutually exclusive with **Pay toward a tracked debt**. The server find-or-creates an open personal in-family debt and records the same `is_debt_payment` expense + mirrored income pair already excluded from closeout rules and family totals. `$0` debts are not reused. Create-only (edit still uses `debt_id`). Plaid confirm does not learn `is_debt_payment` / `debt_id` from this path. Docs also corrected: expense `debt_id` is **not** mutually exclusive with split (only advance is cleared).

## 2026-09-04 — Family managers can edit other members’ transactions

- Files touched: `app/Http/Controllers/TransactionController.php`, `resources/js/pages/Transactions.vue`, `resources/js/pages/Settings.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,05-auth-permissions,06-feature-map,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: With **View all family expenses** on, a **`can_manage_family`** user (head of household or system admin in the family) can tap to edit and delete other members’ Transactions rows (same closeout / repaid / benefit / debt-payment-income locks as own rows). Regular members still see those rows as browse-only. Soft-close still follows the **owner**. Docs also corrected: 66 migrations, 8 factories, duplicate `month_hard_closes` schema, `PUT /funds` family-member update policy, Plaid import `recently_confirmed` / `undo-confirm`, and the family-scoped transaction update/delete API vs UI.

## 2026-09-03 — Fix closeout snapshot backfill running before column rename

- Files touched: `database/migrations/2026_08_24_154237_backfill_legacy_closeout_snapshots_and_scopes.php`, `database/migrations/2026_09_03_202551_backfill_legacy_closeout_snapshots.php`, `app/Services/Closeout/LegacyCloseoutDataBackfill.php`, `tests/Feature/CloseoutLegacyDataBackfillTest.php`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `2026_08_24_154237` no longer reconstructs hard-close snapshots (that query now uses `exclude_from_expense_basis`, which does not exist yet on Railway). It only backfills closeout mode + `closeout_scope`. Snapshot reconstruction runs in `2026_09_03_202551` after the rename migration. Existing snapshots are left alone.

## 2026-09-03 — Necessity default is family-shared

- Files touched: `database/migrations/2026_09_03_172548_move_is_necessity_default_to_categories_table.php`, `app/Models/Category.php`, `app/Models/CategoryUserDefault.php`, `app/Http/Controllers/CategoryController.php`, `app/Services/PlaidMerchantRuleCategorySync.php`, `app/Services/PlaidMatchingService.php`, `app/Services/PlaidTransactionSyncService.php`, `database/factories/CategoryFactory.php`, `database/seeders/CloseoutDemoSeeder.php`, `resources/js/pages/Categories.vue`, `resources/js/components/DebtPaymentBenefitForm.vue`, `tests/Feature/CategoryTest.php`, `tests/Feature/PlaidMerchantRuleCategorySyncTest.php`, `tests/Feature/PlaidMatchingServiceTest.php`, `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Expense category **Default new expenses as a necessity** is stored on the shared `categories` row (like split). Any family member can change it. Saving a category copies that family flag onto every member's Plaid merchant rules for the category, without overwriting other members' personal advance / remaining-exclusion learning. Bank suggestions overlay family necessity from the category when a merchant rule has one. Advance and remaining-exclusion stay per-user. Existing user defaults are backfilled from the HoH row, else the first defaults row, else true. Per-expense `is_necessity` is unchanged.

## 2026-09-03 — Apply category defaults to Plaid merchant rules

- Files touched: `app/Services/PlaidMerchantRuleCategorySync.php`, `app/Http/Controllers/CategoryController.php`, `app/Http/Requests/SyncPlaidMerchantRulesFromCategoriesRequest.php`, `app/Console/Commands/SyncPlaidMerchantRulesFromCategoriesCommand.php`, `routes/web.php`, `resources/js/pages/Categories.vue`, `tests/Feature/PlaidMerchantRuleCategorySyncTest.php`, `docs/ai/{00-repo-overview,02-backend-laravel,03-frontend-vue,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Saving an expense category copies that user's advance / remaining-exclusion / necessity defaults onto their bank merchant rules for that category (and open pending suggestions / unreviewed auto-created rows in open months). Categories has **Apply defaults to bank learning**. Artisan: `plaid:sync-merchant-rules-from-categories`. Does not reset categories, splits, dismiss rules, or confirmation counts.

## 2026-09-03 — Resolve stash conflicts onto main

- Files touched: `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,06-feature-map,10-ai-change-log}.md`
- Behavioral impact: **Docs only.** Merged closeout-mode documentation with `main` updates (manual fund override, Plaid pending skip, family-view edit of own rows). No code behavior change from this resolution.

## 2026-09-03 — Sweep amount defaults to available fund balance

- Files touched: `resources/js/pages/Funds.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Opening **Sweep** pre-fills Amount to Sweep with the fund’s current balance. The user can still lower it (or tap **Sweep All** after editing). Confirm Sweep is enabled immediately for a full sweep.

## 2026-09-03 — Manual fund balance override

- Files touched: `app/Services/FundService.php`, `app/Http/Controllers/FundController.php`, `app/Http/Controllers/MonthSummaryController.php`, `app/Http/Requests/OverrideFundRequest.php`, `routes/web.php`, `resources/js/pages/Funds.vue`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/FundOverrideTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Funds page **Override** sets `fund.balance` to an explicit value. Writes a `manual_override` history row titled **Manual Override** (signed delta, `Set to $X.XX`). No transaction. Not shown in Month Summary Fund In/Out or Transactions. Same authorization as sweep; no closed-month guard.

## 2026-09-03 — Docs: fund delete 500 and other stale `/docs/ai/` facts

- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Docs only.** Production `DELETE /funds/{id}` 500s when `transactions.advance_fund_id` still references the fund (`transactions_advance_fund_id_foreign` is restrict on Railway; `FundController::destroy` does not detach children). Documented as a known bug with workaround. Also corrected: `Fund`/`FundPolicy` family-scope (docs had owner-only); `CategoryController` same-family check (docs claimed any family); missing `income_additions`, month close tables, `ClosedMonthGuard`, used Form Requests; `Funds.vue` Edit Rule still `PUT`s removed `/fund-rules/{id}`.

## 2026-09-03 — Add category totals to split history modal

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The split history modal (opened from Month Summary's "Split Expenses Between Users" section) now shows a signed category total on the right side of each category header row, color-coded green/red like individual amounts.

---

## 2026-09-02 — Skip unsettled Plaid transactions until they post

- Files touched: `app/Services/PlaidTransactionSyncService.php`, `app/Services/PlaidCalibrationService.php`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidIntegrationTest.php`, `tests/Feature/PlaidCalibrationServiceTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Sync, month ingest, and calibration ignore Plaid rows with `pending: true`. Posted `modified` rows with the same id that were never ingested are created then. Bank connections copy notes the wait. Leftover confirms of still-pending charges (before this change) can still duplicate when Plaid issues a new posted id.

## 2026-09-02 — Docs: confirmed Plaid imports can reappear after pending→posted id change

- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Docs only.** Investigated duplicate Review items after a later bank pull: sync/ingest dedupe by exact `plaid_transaction_id`; Plaid `pending_transaction_id` is unused; `processRemovedRow` only deletes still-pending imports; ledger match skips already-linked rows. Documented as a known bug with dismiss-not-confirm workaround. Also corrected model/migration/test counts, PlaidMatchingService “unused by routes”, missing `transactions` Plaid/`is_loan_receipt` columns, unique pending-import Plaid id, and factory coverage.

## 2026-08-31 — Family view still allows editing own transactions

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/Settings.vue`, `docs/ai/00-repo-overview.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: With **View all family expenses** on, the viewer can tap to edit and delete **their own** Transactions rows (same closeout / repaid / benefit locks as before). Other members’ rows stay browse-only. Settings copy no longer calls the overlay fully read-only. Creditor benefit-expense actions remain available on the viewer’s own debt-payment income.

## 2026-08-24 — Closeout mode helpers and tighter family-rule authorization

- Files touched: `app/Services/Closeout/{CloseoutMode,CloseoutScope,CloseoutEngineResolver,CloseoutTotals,CloseoutRulePreviewBuilder,CloseoutAllocationCommand,CloseoutAllocationWriter,ClassicCloseoutEngine,FamilyPooledCloseoutEngine,CloseoutArtifactReconstructor,LegacyCloseoutDataBackfill}.php`, `app/Models/{Family,FamilyCloseoutRule,MonthHardClose,User}.php`, `app/Http/Controllers/{FamilyCloseoutSettingsController,FamilyCloseoutRuleController,MonthSummaryController,CategoryController}.php`, `app/Http/Requests/{UpdateFamilyCloseoutSettingsRequest,StoreFamilyCloseoutRuleRequest,UpdateFamilyCloseoutRuleRequest,DestroyFamilyCloseoutRuleRequest,StoreCategoryRequest,Concerns/TransactionPayloadValidationRules}.php`, `app/Services/{MonthCloseoutService,TransactionService,PlaidTransactionSyncService}.php`, `database/migrations/2026_08_24_182044_add_family_id_order_index_to_family_closeout_rules_table.php`, `resources/js/support/closeoutMode.js`, Vue remaining-exclusion / Closeout Rules pages, `tests/Feature/{FamilyCloseoutModeTest,CategoryTest}.php`, `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Classic / family-pooled strings are centralized (`CloseoutMode` / `closeoutMode.js`). Family closeout rule update/delete is authorized via Form Requests and still 404s across families. Settings toggle requires `family_id` and returns the real `can_manage` flag. Remaining-exclusion validation is skipped while pooled (create still stores `false`; updates still preserve the stored flag, including category defaults). Settings snapshots include `version: 1` and store personal rules as plain attribute arrays. Cross-family rule mutation is tested.

## 2026-08-24 — Mode switch keeps closed-month history labels

- Files touched: `app/Http/Controllers/MonthCloseoutController.php`, `resources/js/pages/Transactions.vue`, `tests/Feature/CloseoutSnapshotTest.php`, `docs/ai/{02-backend-laravel,03-frontend-vue,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Switching Classic ↔ Family pooled still does not rewrite hard-closed snapshots, reconstructed classic months, or fund balances. `GET /closeout/closed-months` now includes each month’s stored `closeout_mode`. Transactions **Excluded from remaining** pills for a hard-closed month follow that stored mode, so classic history still shows remaining-exclusion after a switch to family pooled. Open months still follow the family’s current mode.

## 2026-08-24 — Family pooled leftover UI matches leftover math

- Files touched: `resources/js/pages/{MonthSummary,CloseoutRules}.vue`, `app/Services/Closeout/{FamilyPooledCloseoutEngine,CloseoutTotals,CloseoutRulePreviewBuilder}.php`, `tests/Feature/FamilyPooledCloseoutTest.php`, `docs/ai/{03-frontend-vue,10-ai-change-log}.md`
- Behavioral impact: Family pooled Month Summary no longer presents leftover rules as classic remaining (income − expenses). The family box shows the full equation chain; leftover rules are **your leftover share**. Remaining-exclusion stays classic-only. Classic remaining still uses `exclude_from_expense_basis`. Closeout expense/income filters now use the same repaid/repayment-link scopes as category totals.

## 2026-08-24 — Remaining-exclusion is classic-only

- Files touched: `app/Services/TransactionService.php`, `app/Services/Closeout/{CloseoutTotals,FamilyPooledCloseoutEngine,CloseoutRulePreviewBuilder}.php`, `app/Services/PlaidTransactionSyncService.php`, `app/Models/{Family,User}.php`, `routes/web.php`, `resources/js/{support/authUser.js,pages/{PlaidImportReview,Categories,MonthSummary,Transactions}.vue,components/{TransactionForm,PlaidImportSplitLineOptions,DebtPaymentBenefitForm}.vue}`, `tests/Feature/{FamilyPooledCloseoutTest,FamilyCloseoutModeTest,UserSettingsTest}.php`, `docs/ai/{01-architecture,02-backend-laravel,03-frontend-vue,05-auth-permissions,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: **`exclude_from_expense_basis` has no effect when `closeout_mode=family_pooled`**. Math, leftover preview, Plaid auto-create, and UI (toggles, pills, remaining vs excluded breakdowns) ignore it. New writes store `false`; editing a row while pooled does not wipe an existing stored flag. Classic remaining-after-expenses is unchanged. Family pooled charity still uses **`is_necessity`**.

## 2026-08-24 — Split remaining-exclusion from charity necessity

- Files touched: migration `2026_08_24_165852_split_necessity_and_expense_basis_flags.php`, `app/Models/{Transaction,CategoryUserDefault,PlaidMerchantRule,PlaidPendingImport}.php`, `app/Services/Closeout/CloseoutTotals.php`, `app/Services/TransactionService.php`, category/transaction/Plaid requests and Vue forms (`TransactionForm`, `Categories`, `Transactions`, `MonthSummary`, `PlaidImportReview`, `PlaidImportSplitLineOptions`, `DebtPaymentBenefitForm`), `tests/Feature/{FamilyPooledCloseoutTest,CategoryTest,PlaidMatchingServiceTest}.php`, `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: The old `is_non_necessity` flag is now **`exclude_from_expense_basis`** (advance + remaining-% rule only; classic remaining pool). A new **`is_necessity`** flag (default true) is on every expense and drives family-pooled **income − necessities**. Category defaults: `exclude_from_expense_basis_default` and `is_necessity_default`. Existing remaining-exclusion rows were backfilled to `is_necessity=false`.

## 2026-08-24 — Show closeout mode toggle and Settings for cached sessions

- Files touched: `resources/js/support/authUser.js`, `resources/js/AppShell.vue`, `resources/js/components/AppNav.vue`, `resources/js/pages/CloseoutRules.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/{03-frontend-vue,05-auth-permissions,06-feature-map,10-ai-change-log}.md`
- Behavioral impact: `normalizeAuthUser` now always sets `canManageFamily` / `can_manage_family`. App shell refreshes `/user` on load. Closeout Rules uses `can_manage` from `/family/closeout-settings` for the Classic / Family pooled toggle. Account menu is scrollable and labeled on phones so Settings is reachable. Members see a note that only the head of household can change closeout mode.

## 2026-08-24 — Closeout demo seeder for local UI walkthrough

- Files touched: `database/seeders/CloseoutDemoSeeder.php`, `tests/Feature/CloseoutDemoSeederTest.php`, `docs/ai/{00-repo-overview,04-database,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Optional `php artisan db:seed --class=CloseoutDemoSeeder` creates a **Closeout Demo** household (not part of production `DatabaseSeeder`): Alex/Jordan logins (Alex is admin + head of household), family-pooled rules, a classic hard-closed month, a family-pooled hard-closed month, and a busy open current month for Transactions / Closeout Rules / View month.

## 2026-08-24 — Backfill existing closeout history

- Files touched: `app/Services/Closeout/CloseoutArtifactReconstructor.php`, `app/Services/Closeout/LegacyCloseoutDataBackfill.php`, `database/migrations/2026_08_24_154237_backfill_legacy_closeout_snapshots_and_scopes.php`, `tests/Feature/CloseoutLegacyDataBackfillTest.php`, `docs/ai/{02-backend-laravel,04-database,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Existing families stay on **classic**. Existing closeout-initiated transactions get `closeout_scope=user`. Existing hard closes without snapshots get a reconstructed `results_snapshot` from fund movements / closeout debt payments / title savings — **not** from today’s `FundRule`s. New hard closes are unchanged.

## 2026-08-24 — Dual-mode family closeout (history-safe)

- Files touched: `app/Services/Closeout/*`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthSummaryController.php`, `app/Http/Controllers/FamilyCloseoutSettingsController.php`, `app/Http/Controllers/FamilyCloseoutRuleController.php`, `app/Models/{Family,FamilyCloseoutRule,MonthHardClose,Transaction}.php`, `database/migrations/2026_08_24_12000{0,1,2,3}_*.php`, `routes/web.php`, `resources/js/pages/{CloseoutRules,MonthSummary,Transactions}.vue`, `tests/Feature/{CloseoutSnapshotTest,FamilyCloseoutModeTest,FamilyPooledCloseoutTest}.php`, `docs/ai/{00-repo-overview,01-architecture,02-backend-laravel,03-frontend-vue,04-database,06-feature-map,07-workflows,08-api-routes,09-known-decisions,10-ai-change-log}.md`
- Behavioral impact: Families keep **Classic** per-user closeout (default) and can switch to **Family pooled** on Closeout Rules (HoH; open months only). Hard close snapshots mode + settings + results; Month Summary for closed months reads the snapshot (or reconstructs amounts from ledger artifacts). Family pooled: surplus charity on income − necessary expenses, remaining-after-charity subtracts all expenses including non-necessity, leftover split by inverse split-burden, then personal remaining rules on each share (gross/net skipped). Family-rule fund movements use `closeout_scope=family`.

## 2026-08-21 — Keep reimbursement card fills on locked months

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: On hard-closed or viewer-soft-closed months, regular transaction cards still dim (`opacity-75`). Reimbursement rows keep their usual fills: faded gray for repaid expenses and external reimbursement income, cyan for family repayment income, amber for repayment mirrors.

## 2026-08-21 — View month category totals exclude reimbursement links, not only flags

- Files touched: `app/Models/Transaction.php`, `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Month Summary You/Family **category totals and drill-down lists** skip reimbursement income and reimbursed expenses when **either** `is_repayment`/`is_repaid` is set **or** a `transaction_repayment_links` row exists. That covers older hard-closed months (June 2026 and earlier) where a link was saved without the flags. Hard close itself does not freeze these totals; they are computed live. Debt-payment category merge also skips reimbursed rows. Unlinked plain income+expense pairs still count (they were never marked as external reimbursements).

## 2026-08-21 — Family totals omit inter-member debt payments

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/FamilyExpenseViewTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When **View all family expenses** is on, **Family** expense totals no longer include one family member paying a debt to another (internal transfers). **You** totals still count those payments. External and fund debt payments still count as family spending. Applies to Transactions period/day **Family** figures and Month Summary **`family_category_totals`**. Closeout math is unchanged.

## 2026-08-21 — Other-member rows: yellow name/icon + left bar, not fill

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions paid by another family member no longer use a yellow card background. They keep normal card fills and instead show a yellow family icon + owner name plus a 4px yellow left bar (half the 8px bottom type bar width). Same treatment on Closeout fund movements (family view) and the View month category detail sheet.

## 2026-08-20 — Shared selected month for Transactions and Month Summary

- Files touched: `resources/js/composables/useSelectedMonth.js`, `resources/js/support/yearMonth.js`, `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Changing the calendar month on Transactions or View month stores it in a single SPA state (`useSelectedMonth`, also `sessionStorage`). Navigating away and back restores that month instead of jumping to the current calendar month. Transactions still honors `?month=YYYY-MM` when present. Custom Range does not overwrite the remembered month.

## 2026-08-20 — Overlay-off other-paid splits use yellow fill, not yellow bar

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `resources/js/support/transactionTypeBar.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Splits another member paid (visible with family view off) use the same yellow card fill as family view. The yellow middle third on the type bar is removed; split bars are violet + type color again.

## 2026-08-20 — Overlay-off other-paid splits keep owner label and yellow bar third

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `resources/js/support/transactionTypeBar.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: With **View all family expenses** off, splits another member paid still show the family icon and their name at the bottom left. Those cards use a three-part bottom bar (violet, yellow middle third, type color).

## 2026-08-20 — Split share labels align as You: / Name: columns

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Split cards label the viewer’s share **You:** and other members **{name}:**, with a gap before the amount. Names share one left edge and amounts share one right-aligned column, including the purple **Total:** row.

## 2026-08-20 — Split cards show member names and purple total

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Other family members’ split shares show their name before the amount. **Total:** is purple so it no longer inherits the red/green amount color.

## 2026-08-20 — External reimbursement matches reimbursed-externally fade

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **External reimbursement** income cards now use the same faded gray (`opacity-40`) as **Reimbursed externally** expenses, not the full-opacity gray of a normal income row.

## 2026-08-20 — Split cards stack each member’s share under Total

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Split transaction cards show each member’s share stacked (logged-in user first) with **Total: {amount}** underneath instead of the **Split: Total … by …** pill. Tapping the amount stack still opens the split breakdown sheet.

## 2026-08-20 — Family member pill replaced by family icon before name

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The **Family member** pill is gone. Other members’ rows show the family icon at the bottom left immediately before the owner name (Transactions, Closeout fund movements, and View month category sheet).

## 2026-08-20 — Family-member transaction tint is yellow

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Other family members’ transaction cards and **Family member** pills use yellow instead of orange. Placement and which rows get that tint are unchanged.

## 2026-08-20 — Family-view others stay orange; external reimbursement matches reimbursed-externally fill

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In family view, other members’ cards always use the orange fill (repayment/closeout no longer override it). The viewer’s **External reimbursement** income uses the same gray card fill as **Reimbursed externally** expenses instead of the dark cyan repayment tint.

## 2026-08-20 — Smaller family-solo gap with a centered dot

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The separator before other members’ non-split rows is tighter and shows a small centered gray dot instead of a large empty gap.

## 2026-08-20 — Thicker type bars, diagonal split colors, family-solo gap

- Files touched: `resources/js/support/transactionTypeBar.js`, `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Bottom type bars are 8px. Splits use a diagonal purple-then-green/red bar. Other members’ non-split rows on a day are separated by extra space from the last viewer-associated row (own + splits).

## 2026-08-20 — Transaction type color is a thick bottom border only

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income/expense/split (and closeout fund) cards keep the same type colors but use a thick bottom border instead of a full outline. Applies on Transactions and the View month category sheet.

## 2026-08-20 — Your same-day rows sort income before expenses

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: For transactions you created, each day’s list puts **income** above **expenses** (still before splits and other members’ rows; then category / alphabetical).

## 2026-08-20 — Closeout fund group sorts yours first; others orange

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In **Closeout fund movements**, your rows stay blue and list first; other family members’ closeout fund rows sit at the bottom with the same orange fill as their other family-view transactions.

## 2026-08-20 — Stronger orange for other family members’ rows

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Family-view rows owned by another member use a more visible orange fill and a brighter Family member pill (Transactions and View month category sheet). Type-colored borders are unchanged.

## 2026-08-20 — Same-day splits you paid sort above family-paid splits

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: On a given date, split rows you paid for list above split rows another family member paid for (still after your solo rows and before other members’ solo rows).

## 2026-08-20 — Closeout fund transfers get their own Transactions group

- Files touched: `app/Services/MonthCloseoutService.php`, `app/Models/Transaction.php`, `app/Http/Controllers/TransactionController.php`, `app/Http/Controllers/DashboardController.php`, `resources/js/support/closeoutFundMovement.js`, `resources/js/pages/Transactions.vue`, `resources/js/pages/Dashboard.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Hard-close fund allocations no longer sit on the last calendar day or inflate Transactions period/day totals or Dashboard monthly expenses. They appear in a blue **Closeout fund movements** group titled with the destination fund name. `FundMovement.transaction_id` is now set on `closeout_allocation`. Category totals, closeout basis, bank balance, and Fund In/Out behavior are unchanged aside from Dashboard excluding `is_closeout_initiated` expenses.

## 2026-08-20 — Type-colored transaction borders (income/expense/split)

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transaction cards (viewer and family-member) keep existing fills; borders are **green** for income, **red** for expense, and **violet** for splits. Delete-confirm still uses a full red card. Same border rules in the View month category sheet.

## 2026-08-20 — Other-member split rows keep orange fill with violet border

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In family view, split transactions paid by another member keep the orange card background but use the violet split border (Transactions list and category-detail modal).

## 2026-08-20 — Date-header Family/You alignment and per-day row order

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Family-view date totals put **Family** then **You** on one line (income above expenses when both exist), with those labels column-aligned. Each day’s list is **your rows**, then **splits**, then **other members’** rows.

## 2026-08-20 — Family view orange rows, stacked date totals, and family-debt repayments

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/FamilyExpenseViewTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: With **View all family expenses** on, other members’ Transactions (and category-modal) rows use orange tint plus a **Family member** pill. Date headers show stacked You/Family income then expense totals. View month category rows put **You** large/colored with **Family** smaller underneath. Family-shared debt repayments show You vs Family contribution totals (`debt_repayments.family_debt_paid`).

## 2026-08-20 — Settings page, password change, and family expense view

- Files touched: `database/migrations/2026_08_20_235002_add_view_family_expenses_to_users_table.php`, `app/Models/User.php`, `database/factories/UserFactory.php`, `app/Http/Controllers/UserSettingsController.php`, `app/Http/Requests/UpdateUserSettingsRequest.php`, `app/Http/Controllers/TransactionController.php`, `app/Http/Controllers/MonthSummaryController.php`, `routes/web.php`, `resources/js/pages/Settings.vue`, `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `resources/js/router/index.js`, `resources/js/components/AppNav.vue`, `tests/Feature/UserSettingsTest.php`, `tests/Feature/FamilyExpenseViewTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Account menu **Settings** shows email (read-only), Fortify password change, and a persisted **View all family expenses** toggle. When that toggle is on, Transactions requests `GET /transactions?view=family` and Month Summary adds household category totals; both pages show You vs Family figures. Family view is browse-only (no edit/delete). Split rows are not duplicated. Split balances, closeout, Fund In/Out, and Dashboard stay personal/viewer-scoped.

## 2026-08-19 — Inter-family debt history uses reversal lineage

- Files touched: `database/migrations/2026_08_20_010317_add_reversal_lineage_to_debts_table.php`, `app/Models/Debt.php`, `app/Services/DebtService.php`, `app/Services/TransactionService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/DebtRepaymentTransactionTest.php`, `tests/Feature/TransactionTest.php`, `tests/Feature/UndoHardCloseTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Overpayment-created reverse debts store `reversed_from_debt_id`. History follows that lineage (including later reversals of the reverse) instead of every independent loan between the same pair. Merging excess into an existing reverse debt writes `direction_reversals` on both records so each history gets a **Direction reversed** row without mixing the other loan’s origin. `GET /debts/{id}/payments` is now `{ entries, contributions, remaining, remaining_* }`; the History modal remaining figure and closeout additions come from the lineage, not only the opened card.

## 2026-07-14 — Inter-family debt history spans direction reversals

- Files touched: `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/DebtRepaymentTransactionTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /debts/{id}/payments` for personal in-family running debts now returns the **full pair timeline** (original + reverse after overpayment). Timeline rows include money-flow metadata (`flow_kind`, from/to user). Debts History modal uses one shared row layout for loans and payments with `You → Name` / `Name → You` labels; loan starts and direction-reversal initials are badged distinctly from repayments.

## 2026-07-14 — Creditor benefit expense from debt repayment

- Files touched: `database/migrations/2026_07_14_194817_add_debt_payment_benefit_columns_to_transactions_table.php`, `app/Models/Transaction.php`, `app/Services/TransactionService.php`, `app/Http/Controllers/TransactionController.php`, `app/Http/Requests/StoreDebtPaymentBenefitRequest.php`, `routes/web.php`, `resources/js/components/DebtPaymentBenefitForm.vue`, `resources/js/pages/Transactions.vue`, `tests/Feature/DebtPaymentBenefitTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When an in-family debt repayment creates creditor **income**, the creditor can optionally record a linked **benefit expense** (same amount/date) with full expense options (category, split, advance fund, non-necessity). Debt-repayment income remains and stays excluded from gross income; the benefit expense counts normally toward expenses, closeout basis, and bank balance (so income − expense nets ~0 when someone else paid a bill for the creditor). Amount/date sync when the debt payment is edited; cascade-deleted when the debt-payment pair is removed. Dedicated routes: `POST/PUT/DELETE /transactions/{transaction}/debt-payment-benefit`.

## 2026-07-14 — Data migration: net existing bidirectional inter-family debts

- Files touched: `database/migrations/2026_07_14_193432_net_bidirectional_inter_family_debts.php`, `tests/Feature/NetBidirectionalInterFamilyDebtsMigrationTest.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: One-time repair migration nets confirmed personal in-family running debts (`is_pending_closeout=false`, `is_family_debt=false`, `transaction_id` null) that have open balances in both directions (or duplicate same-direction rows) into a single open direction per member pair. Equal opposite balances cancel to zero; pending split debts and already-single open debts are left alone. Irreversible (`down` is a no-op).

## 2026-07-14 — Fix bidirectional open debts after closeout / overpayment swing

- Files touched: `app/Services/DebtService.php`, `app/Services/TransactionService.php`, `app/Services/MonthCloseoutService.php`, `tests/Feature/DebtRepaymentTransactionTest.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `tests/Feature/UndoHardCloseTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In-family pair settlements now go through `DebtService::applyInterFamilyPairNet`. Hard-close consolidation and overpayment swings reduce any opposite-direction confirmed debt first, then merge/create same-direction — so the Debts page no longer ends up with both A→B and B→A open balances after a role reversal. Undo hard-close restores opposite-direction reductions via negative month `contributions`.

## 2026-07-14 — Soft close no longer blocks others’ splits / debt payments

- Files touched: `app/Services/ClosedMonthGuard.php`, `app/Http/Controllers/DebtController.php`, `tests/Feature/ClosedMonthMutationLockTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Soft close now only locks the **initiating** user’s own writes (transaction owner, debt payer, fund actor). An open family member can create split expenses that include a soft-closed member, and can pay debts to a soft-closed creditor. Soft-closed users still cannot create/edit/delete their own transactions for that month. Family **hard close** is unchanged and still blocks everyone.

## 2026-06-30 — iOS top safe-area inset for notch / Dynamic Island

- Files touched: `resources/css/app.css`, `resources/js/pages/*.vue` (sticky headers + Plaid/Bank pages), `resources/js/pages/Login.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Restored top safe-area handling removed in the May 2026 mobile alignment change. Sticky page headers use **`pt-safe`** (`env(safe-area-inset-top)`) so titles and controls stay below the notch/Dynamic Island in PWA standalone and full-bleed Safari; pages without sticky headers (Bank connections, Plaid import/calibrate) use **`pt-safe-4`**. Login uses **`pt-safe`**. Devices without a notch are unaffected (`env` is 0). Bottom safe-area behavior unchanged.

## 2026-06-30 — Fix: deleting a transaction now resets its linked Plaid pending import

- Files touched: `app/Services/TransactionService.php`, `tests/Feature/RepaymentLinkPlaidCleanupTest.php`
- Behavioral impact: When a transaction that was confirmed from a Plaid pending import is deleted (from the Transactions page or via undo), the associated `plaid_pending_imports` row now has its `status` reset to `pending` and `transaction_id` cleared. This causes the bank transaction to reappear in the **To Review** tab so the user can re-categorize it. Previously, deleting the transaction left the pending import in a confirmed/stuck state and it would silently disappear from the review queue. The fix applies to any transaction deletion path (direct delete, mirrored-pair delete, external repayment income delete).

## 2026-06-30 — Allow combining external reimbursement with income-from-debt

- Files touched: `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `resources/js/components/TransactionForm.vue`, `resources/js/components/PlaidImportRepaymentOptions.vue`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/ExternalRepaymentWithDebtLinkTest.php`
- Behavioral impact: Income transactions can now simultaneously use `income_debt_mode` (link to an existing or new debt) AND `is_external_repayment_mode` (link to repaid expenses). Previously these were mutually exclusive. The resulting transaction has `debt_id` set (debt created/incremented immediately) AND `is_repayment = true` (excluded from closeout gross income, linked expenses marked `is_repaid`). Family repayment mode (`is_repayment_mode`) and debt-repayment-received mode remain mutually exclusive with both. 7 new feature tests added.

## 2026-06-30 — Edit Debt modal: pre-fill loan received date

- Files touched: `resources/js/pages/Debts.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Opening **Edit Debt** now pre-fills the **Loan Received Date** field when the debt already has one. API `loan_received_date` values are ISO datetimes; `dateStringForInput` strips them to `YYYY-MM-DD` for `<input type="date">`.

## 2026-06-30 — Transactions page: external reimbursement income pill modal

- **Files touched:** `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** The **External reimbursement** pill on income rows is now a button that opens a bottom sheet listing the linked expense transaction(s) (category, date, description, amount applied). Uses existing `repayment_links.repaidTransaction` eager loads from `GET /transactions`.

---

## 2026-06-30 — Transactions page: external reimbursement pill modal

- **Files touched:** `resources/js/pages/Transactions.vue`, `app/Http/Controllers/TransactionController.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** The **Reimbursed externally** pill on repaid expenses is now a button that opens a bottom sheet showing the linked income transaction (category, date, amount applied, description). `GET /transactions` eager-loads `repaidByLink.repaymentTransaction.category` for the modal.

---

## 2026-06-30 — Transactions page: violet tint for other members’ rows

- **Files touched:** `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Transaction list cards keep the default gray styling for the signed-in user’s own rows; rows where `transaction.user_id` is another family member (e.g. shared splits) show a light violet background/border. Repayment, mirror, closeout, and delete-confirm states are unchanged.

---

## 2026-06-29 — Transactions page: bank import pill modal + undo

- **Files touched:** `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Plaid institution badge on transaction rows opens a bottom sheet with import summary, sibling linked transactions (client-side from loaded list), and **Undo Import** (`POST …/undo-confirm`) when import status is `confirmed`.

---

## 2026-06-29 — Transactions page: clickable pill detail modals

- **Files touched:** `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Debt payment / Repayment pills and Repayment received / Repaid by status chips open bottom-sheet modals with debt, covered-expense, or repayment details (data from existing `GET /transactions` eager loads; no new API calls).

---

## 2026-06-29 — Plaid undo-confirm for split imports + linked-transactions endpoint

- **Files touched:** `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `POST …/undo-confirm` now handles split-confirmed imports: deletes Plaid-created secondary transactions, unlinks pre-existing linked rows. New `GET …/linked-transactions` returns all ledger rows for a pending import (bank pill modal).

---

## 2026-06-29 — Plaid split UI: match lines to existing transactions

- **Files touched:** `resources/js/components/PlaidImportSplitLineOptions.vue`, `resources/js/pages/PlaidImportReview.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Split import review lines can toggle **Match to existing transaction**, pick from `GET …/split-link-candidates?amount=`, and confirm-split sends `link_to_transaction_id` instead of creating a new row for that line.

---

## 2026-06-29 — Plaid split confirm: link lines to existing ledger transactions

- **Files touched:** `routes/web.php`, `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/ConfirmSplitImportRequest.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** New `GET …/split-link-candidates?amount=` returns unlinked ledger rows matching amount/date for split-line UI. `POST …/confirm-split` lines may set `link_to_transaction_id` to attach an existing transaction instead of creating a new one (e.g. pre-entered expenses or repayment mirrors).

---

## 2026-06-29 — Reset sibling Plaid imports when repayment mirrors are deleted

- **Files touched:** `app/Services/TransactionRepaymentService.php`, `tests/Feature/RepaymentLinkPlaidCleanupTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `deleteRepaymentLinks` now resets any `plaid_pending_imports` row linked to a mirror transaction (`status` → `pending`, `transaction_id` → null) before deleting the mirror. Fixes dangling non-pending imports on User B's review queue when User A undoes a confirmed repayment income or deletes the repayment transaction.

---

## 2026-06-29 — Tests: in-family debt overpayment swing

- **Files touched:** `tests/Feature/DebtRepaymentTransactionTest.php`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Four new feature tests cover `/debts/pay` and `POST /transactions` overpayment swing (reversed debt creation), exact-balance payment without swing, and external-debt overpayment rejection.

---

## 2026-06-29 — Debts Pay modal: allow in-family overpayment input

- **Files touched:** `resources/js/pages/Debts.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Pay Debt modal no longer sets `max` on the amount field. Inter-family debts show a helper hint that overpayment reverses the debt direction; `openPayModal` still pre-fills with remaining balance.

---

## 2026-06-29 — In-family debt overpayment swing in TransactionService

- **Files touched:** `app/Services/TransactionService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `createDebtRepaymentExpense` (expense + `debt_id`) and `createDebtRepaymentReceivedIncome` (income + `is_debt_repayment_received`) now match `DebtService::payDebt` overpayment behavior: external debts still cap at remaining balance; in-family overpayment zeros the paid debt and creates a swapped debtor/creditor debt for the excess.

---

## 2026-06-29 — In-family debt overpayment swing in DebtService::payDebt

- **Files touched:** `app/Services/DebtService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `POST /debts/pay` (Debts page Pay modal) no longer rejects overpayment for in-family debts (`creditor_id` non-null). When payment exceeds remaining balance, the original debt is zeroed and a new debt is created with swapped `debtor_id` / `creditor_id` for the overpayment amount. External debts still enforce the balance cap.

---

## 2026-06-29 — Allow in-family debt overpayment at transaction validation

- **Files touched:** `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `docs/ai/06-feature-map.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `StoreTransactionRequest` / `UpdateTransactionRequest` no longer reject payment amounts above remaining balance for **in-family** debts (`creditor_id` non-null) on expense `debt_id` payments or income `is_debt_repayment_received` flows. External debts (`creditor_id` null) still enforce the balance cap. Overpayment on in-family debts is intended to reverse debt direction.

---

## 2026-06-08 — De-link debt payment: convert expense debt payment back to regular expense

- **Files touched:** `app/Services/TransactionService.php`, `tests/Feature/TransactionTest.php`
- **Behavioral impact:** `PUT /transactions/{id}` now supports removing the debt link from an existing expense debt payment. When `is_debt_payment=true` on the transaction but the submitted payload omits `debt_id` (or sends it as `null`), the new `unlinkDebtPaymentTransaction` path: (1) restores the old debt's balance, (2) deletes the mirror income transaction (if the debt had a creditor), and (3) clears `is_debt_payment`, `debt_id`, `is_loan_receipt`, and `paid_by_user_id`. Normal split/category/amount fields are then applied. The frontend "Pay toward a tracked debt" toggle was already unblocked for expense debt payments; no frontend change required. Two new tests cover simple de-linking and de-linking with mirror cleanup.

---

## 2026-06-04 — Plaid import review: undo confirmed imports (Recent tab)

- **Files touched:** `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `GET /plaid/pending-imports` returns **`recently_confirmed`** (confirmed imports from the last 30 days with linked transactions). Import Review **Recent** tab lists them with **Undo**, calling `POST …/undo-confirm` to delete the ledger transaction (full `TransactionService` teardown + repayment link cleanup) and restore the Plaid row to **Review** (`status=pending`). Blocked when the transaction’s month is closed.

---

## 2026-06-04 — Income debt `receipt` mode (link bank deposit without changing balance)

- **Files touched:** `database/migrations/2026_06_04_194211_add_is_loan_receipt_to_transactions_table.php`, `app/Models/Transaction.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, import/transaction Form Requests, `app/Services/TransactionService.php`, `app/Http/Controllers/DebtController.php`, `app/Http/Controllers/PlaidImportController.php`, `resources/js/pages/Debts.vue`, `resources/js/components/TransactionForm.vue`, `resources/js/pages/PlaidImportReview.vue`, `resources/js/components/PlaidImportSplitLineOptions.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** New `income_debt_mode=receipt` links an income transaction to an existing debt with `is_loan_receipt=true` without changing `amount` or `balance`. Debt payment history shows **Loan Received** (`loan_receipt`) entries. Transaction form and Plaid import review expose a fourth income-debt option.

---

## 2026-06-04 — Debt income additions: preserve principal in history

- **Files touched:** `database/migrations/2026_06_04_193747_add_income_additions_to_debts_table.php`, `app/Models/Debt.php`, `app/Services/TransactionService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** `income_debt_mode=existing` no longer increments `debt.amount` (original principal). Additions are stored in `debts.income_additions` and shown in payment history as `income_addition` timeline rows (violet UI). Rollback/delete of those income transactions removes the addition entry and decrements balance only; legacy transactions without `income_additions` still use the old amount+balance rollback.

---

## 2026-06-04 — Plaid link-to-sweep: legacy fund family guard

- **Fix:** `linkToSweep` family check uses `fund.family_id` with fallback to `fund_movements.user.family_id`, matching `sweepCandidates` / `findSweepMatchWithScore` for old funds without `funds.family_id`.
- **Files touched:** `app/Http/Controllers/PlaidImportController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Users can confirm sweep links for movements on legacy personal funds that are still family-scoped via the movement owner’s `user_id`.

---

## 2026-06-04 — Plaid sweep candidates: family scoping + no date window

- **Fix:** `sweepCandidates` and `findSweepMatchWithScore` now scope sweeps to the family via `funds.family_id` **or** `fund_movements.user_id` in the family (legacy personal funds without `family_id` on the fund row).
- **Files touched:**
  - `app/Http/Controllers/PlaidImportController.php` (`sweepCandidates`)
  - `app/Services/PlaidMatchingService.php` (`findSweepMatchWithScore`)
  - `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** Manual sweep picker lists all unlinked family sweeps (max 30), sorted by date proximity to the import — no ±60 day cutoff. Sync sweep suggestions can match sweeps on older funds that only tie to the family through the movement’s `user_id`.

---

## 2026-06-04 — Plaid import review: Recent tab + undo manual dismiss

- **Feature:** Manually dismissed imports (`dismiss_source=manual`, unreviewed) appear in a **Recent** tab on Import Review; **Undo** restores `status=pending`, clears `dismiss_source`, and deletes a learned `action=dismiss` merchant rule when present.
- **Files touched:**
  - `app/Services/PlaidMatchingService.php` (`deleteDismissRule`)
  - `app/Http/Controllers/PlaidImportController.php` (`index` → `manually_dismissed` + `has_learned_dismiss_rule`; `undoDismiss`)
  - `routes/web.php` (`POST …/undo-dismiss`)
  - `resources/js/pages/PlaidImportReview.vue` (Recent tab, `undoDismiss`, dismiss handlers track Recent)
  - `tests/Feature/PlaidUndoDismissTest.php`
  - `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- **Behavioral impact:** **Always Ignore** / **Dismiss Once** / **Dismiss** no longer hide rows without recourse — they land in **Recent** until undone or the user leaves the page. Undo moves the row back to **Review** or **Transfers** by `is_transfer`. **Ignored** tab remains for sync auto-dismiss (`dismiss_source=auto`) only.

---

## 2026-06-04 — Plaid sweep match (link bank debits to savings sweeps)

- **Feature:** Match a Plaid-imported bank transaction to an existing `savings_sweep` `FundMovement` record, closing the loop between in-app sweeps and bank activity.
- **Files touched:**
  - `database/migrations/2026_06_04_175148_add_sweep_match_columns_to_fund_movements_and_plaid_pending_imports.php`
  - `app/Models/FundMovement.php`, `app/Models/PlaidPendingImport.php`
  - `app/Services/PlaidMatchingService.php` (`findSweepMatchWithScore`)
  - `app/Services/PlaidTransactionSyncService.php` (sweep suggestion on sync when no ledger match)
  - `app/Http/Controllers/PlaidImportController.php` (`sweepCandidates`, `linkToSweep`)
  - `routes/web.php` (`GET/POST …/sweep-candidates`, `…/link-to-sweep`)
  - `resources/js/pages/PlaidImportReview.vue` (emerald banner + picker on Review and Transfers tabs)
  - `tests/Feature/PlaidSweepMatchTest.php`
  - `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/08-api-routes.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/00-repo-overview.md`
- **Behavioral impact:** Users can link a Plaid bank debit to an existing savings sweep instead of creating a duplicate transaction or dismissing. Sync stores `suggested_sweep_match_id` / `sweep_match_score` when a nearby unlinked sweep is found (no auto-link). Manual picker lists family-fund sweeps within ±60 days; confirm sets import `status=confirmed` and links both sides.

---

## 2026-06-04 — Fix: Plaid import debt payment suggestion not pre-populated

- **Bug fixed:** `processAddedRow` in `PlaidTransactionSyncService` was not storing
  `suggested_debt_id` on newly created `PlaidPendingImport` rows, causing silent data loss
  from the merchant rule's debt linkage suggestion.
- **Bug fixed:** `ensureForm` in `PlaidImportReview.vue` always initialized
  `pay_toward_debt: false`, ignoring `row.suggested_is_debt_payment` / `row.suggested_debt_id`.
  Users would confirm Plaid imports without the debt toggle enabled, creating plain expenses
  instead of debt payment transactions.
- **Files touched:**
  - `app/Services/PlaidTransactionSyncService.php`
  - `resources/js/pages/PlaidImportReview.vue`
- **Behavioral impact:** Plaid import cards for merchants with a debt-payment merchant rule
  now open with the "Pay toward debt" toggle pre-enabled and the correct debt pre-selected.

---

## 2026-06-04 — Plaid ledger-match suggestion & auto-link

- **Summary:** Plaid sync now stores the best-matching manually-entered ledger transaction on each new pending import (`suggested_ledger_match_id`, `ledger_match_score`). If the match score is ≥ 0.85, the pending import is immediately auto-linked to the existing transaction (status `auto_linked`) and surfaces in the Auto tab for one-tap confirmation. If score is 0.3–0.84, a "Possible match" banner appears in the Review tab.
- **Files touched:**
  - `database/migrations/2026_06_04_170306_add_ledger_match_columns_to_plaid_pending_imports.php` (new)
  - `app/Models/PlaidPendingImport.php`
  - `app/Services/PlaidTransactionSyncService.php`
  - `app/Http/Controllers/PlaidImportController.php`
  - `resources/js/pages/PlaidImportReview.vue`
  - `routes/web.php` (two new routes: `approve-auto-linked`, `reject-auto-linked` — Plaid import routes live here, not `routes/api.php`)
  - `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/08-api-routes.md`
- **Behavioral impact:** Duplicate manual + bank entries are now automatically reconciled rather than silently queuing as separate pending items.

---

## 2026-06-02 — Hide savings_sweep Movements from Month View Fund In/Out

**Summary:** Excluded `savings_sweep` fund movement type from the Fund In/Out section on the month summary view.

**Files touched:**
- `app/Http/Controllers/MonthSummaryController.php` (`getFundMovements` — added `where('type', '!=', 'savings_sweep')`)

**Behavioral impact:** Savings sweep movements no longer appear in the Fund In/Out section on the month summary page.

---

## 2026-06-02 — Fix External Reimbursement Pill Labels (snake_case)

**Summary:** Fixed the Transactions page pills for repaid/repayment transactions using incorrect camelCase property names to access Laravel relationship data. Laravel serializes relationship names as snake_case, so `repaidByLink` → `repaid_by_link`, `repaymentLinks` → `repayment_links`, `mirrorRepaymentLink` → `mirror_repayment_link`, and nested `repaymentTransaction` → `repayment_transaction`. The "Reimbursed externally" pill was never showing because the `is_external_repayment` check was always evaluating to `undefined`.

**Files touched:**
- `resources/js/pages/Transactions.vue` (template and JS — snake_case relationship names)

**Behavioral impact:** Expenses repaid via an external reimbursement now correctly show "Reimbursed externally" instead of "Repaid by family member". The "Repaid by [name]" label now correctly resolves the repayer's name. "External reimbursement" pill on the income side and the "Needs Review" mirror pill now also reference correct data.

---

## 2026-06-01 — External Expense Reimbursement Feature

**Summary:** Added the ability to mark income as an external reimbursement for an expense the user covered on behalf of a non-family party. Neither the income nor the linked expense(s) count toward monthly budget totals.

**Files touched:**
- `database/migrations/2026_06_02_021010_add_is_external_repayment_to_transaction_repayment_links_table.php` (new)
- `app/Models/TransactionRepaymentLink.php` (fillable + cast)
- `app/Services/TransactionRepaymentService.php` (new method + updated handler)
- `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php` (new field + validation)
- `app/Http/Requests/StoreTransactionRequest.php` (prepareForValidation)
- `resources/js/components/TransactionForm.vue` (new UI toggle + watcher + payload builder)
- `resources/js/pages/Transactions.vue` (badge labels + delete message)

**Behavioral impact:**
- Income linked via external reimbursement gets `is_repayment=true` and is excluded from gross income in month summary and closeout rule calculations.
- The linked expense(s) get `is_repaid=true` and are excluded from expense totals and category breakdowns.
- No mirror transaction is created on any family member's account.
- The `transaction_repayment_links` table stores `is_external_repayment=true` for these links, distinguishing them from family repayment links.
- In the transaction list, external reimbursements display as **Reimbursed externally** (repaid expenses) and **External reimbursement** (income); family repayments keep **Repaid by …** and **Repayment received**. Delete tooltip for external income explains that linked expenses will count toward the budget again.

## 2026-06-02 — External expense reimbursement: TransactionForm UI

- Files touched: `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income transactions can toggle **Outside party reimbursed me for an expense I covered** (`is_external_repayment_mode`), select repayable expenses (same picker as family mode), and submit with `buildExternalRepaymentPayload`. Mutually exclusive with family repayment, debt received, and income debt modes. Edit mode restores mode from `repaymentLinks[0].is_external_repayment`.

## 2026-06-02 — External expense reimbursement: validation

- Files touched: `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `app/Http/Requests/StoreTransactionRequest.php`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income payloads may include `is_external_repayment_mode` (mutually exclusive with `is_repayment_mode`, `is_debt_repayment_received`, and `income_debt_mode`). When set, validates `repayment_links` against the auth user's unrepped expenses (no `repayment_for_user_id`). `StoreTransactionRequest::prepareForValidation` clears conflicting fields. Plaid import requests inherit trait rules via `lines.*` prefix but do not yet normalize external mode in their own `prepareForValidation` (manual store/update only).

## 2026-06-02 — External expense reimbursement: backend foundation

- Files touched: `database/migrations/2026_06_02_021010_add_is_external_repayment_to_transaction_repayment_links_table.php`, `app/Models/TransactionRepaymentLink.php`, `app/Services/TransactionRepaymentService.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Backend only (no HTTP/validation/UI yet).** Adds `is_external_repayment` on `transaction_repayment_links` and `TransactionRepaymentService::createExternalRepaymentLinks` — links income to the user's own repaid expenses without creating mirror rows. `handleRepaymentForTransaction` branches on `is_external_repayment_mode` vs `is_repayment_mode`. Both modes flag income/expenses for budget exclusion via existing `is_repayment` / `is_repaid` flags.

## 2026-06-01 — Bank connections: sync last month (all banks + per bank)

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Bank connections** adds **Sync all banks last month** and per-bank **Sync last month** alongside the existing this-month controls. `POST /plaid/sync-last-month` and `POST /plaid/items/{id}/sync-last-month` use the previous calendar month’s date range with the same Plaid fetch + pending ingest as this-month sync.

## 2026-06-01 — Bank connections: sync all banks this month

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Bank connections** shows **Sync all banks this month** when the user has at least one linked item. `POST /plaid/sync-month` runs the same current-month Plaid fetch + pending ingest as per-item sync for every owned `PlaidItem`, returning aggregated `pending_created` / `auto_created` and per-bank `failed_items` on partial failure.

## 2026-05-17 — Creditor can record loan repayment received (mirror debtor payment)

- Files touched: `app/Services/TransactionService.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `app/Http/Requests/StoreTransactionRequest.php`, Plaid import form requests, `app/Http/Controllers/PlaidImportController.php`, `resources/js/components/DebtRepaymentReceivedOptions.vue` (new), `TransactionForm.vue`, `PlaidImportReview.vue`, `PlaidImportSplitLineOptions.vue`, `tests/Feature/DebtRepaymentTransactionTest.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Creditors (User A) can mark **income** as **Family member repaying a loan to me**, selecting an in-family debt from `GET /debts` `owing` list. Creates the same `is_debt_payment` income + mirrored debtor **expense** and reduces `debts.balance` as if the debtor had used **Pay toward a tracked debt**. Distinct from **expenses I covered** (`is_repayment_mode`). Available on manual create and all Plaid import income paths.

## 2026-05-17 — Repayment income on all Plaid import create paths

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `resources/js/components/PlaidImportRepaymentOptions.vue`, `app/Http/Requests/RestoreDismissedImportRequest.php`, `app/Http/Requests/CorrectAutoCreatedImportRequest.php`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Dismissed** restore and **Auto-created → Correct It** income flows now show **Family member paying me back** (`PlaidImportRepaymentOptions`) and POST the same repayment payload as manual confirm; backend calls `TransactionRepaymentService` (mirror expenses on the repaying member). **Suggested repayment** banner button pre-fills income + repayment links from `raw_payload.suggested_repayment_group`. Repayment is mutually exclusive with income-debt mode on split lines.

## 2026-05-17 — Plaid import review: repayment on single confirm + shared component

- Files touched: `resources/js/components/PlaidImportRepaymentOptions.vue` (new), `resources/js/components/PlaidImportSplitLineOptions.vue`, `resources/js/pages/PlaidImportReview.vue`, `app/Http/Requests/StoreImportConfirmRequest.php`, `tests/Feature/RepaymentLinkTest.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **To Review** single-import confirm (not only split lines) shows **Repayment for expenses I covered** when type is income; payload/validation match `TransactionForm`. Split lines reuse the same component. Plaid confirm/split repayment covered by tests.

## 2026-05-17 — Expense repayment linking: Transactions UI, Plaid banner, feature tests

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/RepaymentLinkTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions page period/day totals exclude `is_repayment` income and `is_repaid` expenses; cards show repayment badges and styling; repaid expenses and repayment income cannot be opened for edit (delete on repayment income warns about cascade). Plaid import cards show a cyan banner when `raw_payload.suggested_repayment_group` is present. PHPUnit covers create/link, validation, delete cascade, closeout/month-summary exclusions, and double-repay guard.

## 2026-05-17 — Expense repayment linking: frontend (TransactionForm + Plaid split)

- Files touched: `resources/js/components/TransactionForm.vue`, `resources/js/components/PlaidImportSplitLineOptions.vue`, `resources/js/pages/PlaidImportReview.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income transactions can be marked as **repayment for expenses I covered**: pick a family member, select repayable expenses (loaded from `GET /transactions/repayable-expenses`), and submit when link totals match the income/line amount. Plaid **split import** income lines support the same flow via `PlaidImportSplitLineOptions` with validation in `buildSplitLinePayload` / `validateSplitLine`.

## 2026-05-17 — Plaid sync: suggest expense-repayment mirror groups on import

- Files touched: `app/Services/PlaidMatchingService.php`, `app/Services/PlaidTransactionSyncService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When syncing Plaid **expense** rows with no single-ledger match, `findRepaymentGroupMatch` may attach `raw_payload.suggested_repayment_group` on `PlaidPendingImport` (repayment income id + mirror expense ids + total). Auto-create is skipped when a group match is present. `GET /plaid/pending-imports` already serializes `raw_payload` for the review UI.

## 2026-05-17 — Expense repayment linking: exclude from closeout and month-summary totals

- Files touched: `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthSummaryController.php`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`is_repaid`** expenses are excluded from remaining-basis expense math, category totals/transactions, split member balances, and advance-fund settlement. **`is_repayment`** income is excluded from gross income (closeout + rule preview) alongside debt repayments received. **`is_repayment_mirror`** rows are unchanged (count normally for the repaying user).

## 2026-05-17 — Expense repayment linking: wire service into transaction + Plaid confirm

- Files touched: `app/Http/Controllers/TransactionController.php`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Creating/updating transactions and confirming Plaid imports (single or split income lines with `is_repayment_mode`) now call `TransactionRepaymentService::handleRepaymentForTransaction`. Deleting a transaction clears repayment links first. `GET /transactions` and create/update/confirm responses eager-load repayment link relations.

## 2026-05-17 — Expense repayment linking: validation + repayable expenses API

- Files touched: `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/ConfirmSplitImportRequest.php`, `app/Http/Controllers/TransactionController.php`, `routes/web.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income payloads may include `is_repayment_mode`, `repayment_for_user_id`, and `repayment_links` (validated in shared trait; cleared on non-income). Plaid split-import lines inherit the same rules via `lines.*` prefix. New **`GET /transactions/repayable-expenses`** lists the auth user's linkable expenses for the repayment picker.

## 2026-05-17 — Expense repayment linking: TransactionRepaymentService

- Files touched: `app/Services/TransactionRepaymentService.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: New service implements `createRepaymentLinks`, `deleteRepaymentLinks`, and `handleRepaymentForTransaction` (repayment income ↔ repaid expenses + mirror expenses for the repaid user). **Not wired to HTTP/TransactionService yet** — callable from a follow-up controller/request integration.

## 2026-05-17 — Expense repayment linking: schema and models (foundation)

- Files touched: `database/migrations/2026_05_17_115724_create_transaction_repayment_links_and_repayment_columns.php`, `app/Models/TransactionRepaymentLink.php`, `app/Models/Transaction.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **No user-facing behavior yet.** Adds `transaction_repayment_links` (repayment income ↔ repaid expense, optional mirror transaction, repaid user, amount) and boolean flags on `transactions` (`is_repayment`, `is_repaid`, `is_repayment_mirror`). `Transaction` and `TransactionRepaymentLink` Eloquent relationships are in place for a follow-up service/UI layer.

## 2026-05-17 — Plaid import split lines: full transaction options per line

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/ConfirmSplitImportRequest.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `resources/js/pages/PlaidImportReview.vue`, `resources/js/components/PlaidImportSplitLineOptions.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Split into multiple transactions** on import review now exposes the same per-line controls as single confirm (family split, debt payment, advance fund + non-necessity, income-debt modes). `POST /plaid/pending-imports/{id}/confirm-split` validates and creates each line through `TransactionService` with shared payload building; merchant rules are still not learned from splits.

## 2026-05-15 — PlaidImportTest: 10 new tests for description/is_debt_payment/split_data learning

- Files touched: `tests/Feature/PlaidImportTest.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: 10 new PHPUnit test methods added (existing 21 preserved). Tests cover: `learnFromConfirmation` persisting `description`, `is_debt_payment`, and `split_data` to the rule; `getSuggestion` returning new fields from the rule and returning nulls/false when no rule exists; auto-create being skipped when `is_debt_payment=true` with no valid debt; auto-create using learned 70/30 `split_data` percentages instead of equal split; auto-create using the rule's stored description over the raw merchant name; pending import rows receiving `suggested_description`, `suggested_is_debt_payment`, `suggested_split_data` from the rule; and the confirm endpoint persisting `description` to the merchant rule via `learnFromConfirmation`.

## 2026-05-15 — PlaidTransactionSyncService: wire new learned fields into sync + auto-create

- Files touched: `app/Services/PlaidTransactionSyncService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Both `PlaidPendingImport::create()` calls (dismiss-branch and normal pending) now populate `suggested_description`, `suggested_is_debt_payment`, and `suggested_split_data` from `getSuggestion()`. Auto-create gate expanded: when `is_debt_payment=true` the learned `debt_id` must resolve to an active debt (`debtor_id=user`, `is_pending_closeout=false`, `balance > 0`) otherwise the row stays pending for manual resolution. `buildAutoCreateTransactionPayload` now prefers `rule->description` for the transaction description; split resolution prefers `rule->split_data` (validated) before falling back to equal family split in both category and non-category branches; expense payload gains `is_debt_payment=true` + `debt_id` when the rule is a validated debt-payment rule.

## 2026-05-15 — Wire description/is_debt_payment/debt_id/split_data into PlaidMatchingService and call sites

- Files touched: `app/Services/PlaidMatchingService.php`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `learnFromConfirmation` whitelist expanded to include `description`, `is_debt_payment`, `debt_id`, `split_data`; `getSuggestion` return shape updated to include all four fields (nulls/false in the no-rule case). Five controller call sites updated: **confirm** passes `description`, `$payTowardDebt` as `is_debt_payment`, `debt_id` from validated input, and `split_data` when split; **approveAutoCreated** passes all four fields off the linked transaction; **correctAutoCreated** adds `description`/`is_debt_payment` to validation and `forceFill`, plus passes `debt_id` and `split_data`; **restoreFromDismiss** passes `description`, `is_debt_payment=false`, `debt_id=null`, `split_data=null`; **linkToLedger** passes all four from the ledger transaction.

## 2026-05-15 — Plaid merchant rule learning: add description, is_debt_payment, debt_id, split_data fields

- Files touched: `database/migrations/2026_05_15_231529_add_full_settings_to_plaid_merchant_rules.php`, `database/migrations/2026_05_15_231529_add_full_settings_to_plaid_pending_imports.php`, `app/Models/PlaidMerchantRule.php`, `app/Models/PlaidPendingImport.php`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `plaid_merchant_rules` now stores four additional learned fields (`description`, `is_debt_payment`, `debt_id`, `split_data`) after `is_split`. `plaid_pending_imports` stores the corresponding suggested fields (`suggested_description`, `suggested_is_debt_payment`, `suggested_debt_id`, `suggested_split_data`) after `suggested_is_non_necessity`. `debt_id` / `suggested_debt_id` are advisory bigint columns with no FK constraint so they survive debt deletion. Both models updated with `$fillable` entries and `casts()` for the boolean and JSON columns.

## 2026-05-15 — Import review Auto tab: expand full ledger transaction

- Files touched: `app/Http/Controllers/PlaidImportController.php` (eager-load `transaction.*` for index + richer `correct-auto-created` JSON), `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Auto** rows use a tappable header (chevron) to expand **On your books** — all major ledger fields for the linked `Transaction` (splits with user/%, funds, debt/payment flags, Plaid metadata). `GET /plaid/pending-imports` now eager-loads the same relation bundle used elsewhere so nested JSON is complete without an extra fetch.

## 2026-05-15 — Plaid auto-created review: persist approval/correction (no re-list)

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **✓ Looks Correct** and **Save Correction** on auto-created rows now set **`reviewed_at`** on `plaid_pending_imports`. `GET /plaid/pending-imports` **auto_created** (and `?count_only=1` **auto_created_count**) only include rows with **`reviewed_at` null**, matching the Ignored-tab pattern — approved/corrected rows no longer reappear after refresh.

## 2026-05-15 — Plaid auto-create: apply category + user default split/advance/non-necessity

- Files touched: `app/Services/SplitCalculator.php` (`equalShareSplitData`), `app/Services/PlaidTransactionSyncService.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When a merchant rule is auto-create eligible and sync creates a ledger row, the payload now merges **family category** settings: default **equal split** across family members when `is_split_default` + non-empty `split_default`; per-user **`category_user_defaults.advance_fund_id`** overrides the rule’s advance; **`is_non_necessity`** when the default is set and an active percentage-of-remaining fund rule targets that advance fund (otherwise falls back to the rule flag). `transactions.fund_id` after auto-create mirrors resolved advance when the rule did not set `fund_id`. Split percentages use the same rounding approach as the Vue equal-split helper.

## 2026-05-15 — Plaid import review: one fund control + category defaults on confirm

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **To Review** card removed the always-visible “Fund (optional)” `fund_id` select (it duplicated **Advance against fund** / `advance_fund_id`). Category changes, switching to expense, and turning off “Pay toward debt” now re-apply category split/advance/non-necessity defaults from `GET /categories`; first expand also applies Plaid **suggested** advance / non-necessity when the category does not set an advance. **`POST …/confirm`**: if the client omits `fund_id`, `transactions.fund_id` and merchant-rule `fund_id` are set from **`advance_fund_id`** for expenses (unless `fund_id` is still sent explicitly).

## 2026-05-15 — Plaid import review: full auto-created & auto-dismissed workflow (Prompts 1–7)

Combined summary of a 7-prompt development series:

- **New columns** on `plaid_pending_imports`: `dismiss_source` varchar(16) nullable (`'auto'` / `'manual'`) and `reviewed_at` timestamp nullable.
- **New relationship** `Transaction::plaidPendingImport(): HasOne`; `TransactionController::index` eager-loads `plaidPendingImport.plaidItem` — adds `institution_name` to `GET /transactions` JSON.
- **Four new API endpoints** in `PlaidImportController`: `approve-auto-created` (204, reinforces rule), `correct-auto-created` (updates transaction + rule, returns JSON), `acknowledge-auto-dismiss` (204, increments `total_seen_count`, sets `reviewed_at`), `restore-from-dismiss` (creates transaction, retrains rule to `categorize`, returns JSON).
- **`GET /plaid/pending-imports`** upgraded: returns `auto_created` array (was integer count) and new `dismissed` array (`dismiss_source=auto`, `reviewed_at` null); `?count_only=1` adds `auto_created_count` and `dismissed_count`.
- **PlaidImportReview.vue** gains two new tabs: **Auto-Created** (approve or inline-correct) and **Ignored** (confirm dismiss or restore with form); tab bar compacted to 4 short labels for mobile. Institution name badge added to "To Review" cards.
- **Transactions.vue** shows blue institution name badge for Plaid-imported transactions.
- Files touched: migration `2026_05_15_164512_add_dismiss_source_reviewed_at_to_plaid_pending_imports`, `app/Models/PlaidPendingImport.php`, `app/Models/Transaction.php`, `app/Services/PlaidTransactionSyncService.php`, `app/Http/Controllers/PlaidImportController.php`, `app/Http/Controllers/TransactionController.php`, `routes/web.php`, `resources/js/pages/PlaidImportReview.vue`, `resources/js/pages/Transactions.vue`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`.

## 2026-05-15 — Show Plaid institution name in To Review cards and Transactions list

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `resources/js/pages/Transactions.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **To Review** tab cards now show a blue institution badge (e.g. "Chase") when `plaid_item.institution_name` is present — the wrapper `v-if` was widened to include `institutionName(row)` so the badge row renders even when category/confidence are absent. **Transactions** list items now show the same blue institution badge inline below the description for any transaction where `import_source === 'plaid'` and the nested `plaid_pending_import.plaid_item.institution_name` is truthy (data comes from the `plaidPendingImport.plaidItem` eager-load added in an earlier session).

## 2026-05-15 — PlaidImportReview: Ignored tab (acknowledge / restore)

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Import Review page gains a fourth **Ignored** tab (loaded from the new `dismissed` array in `GET /plaid/pending-imports` — `dismiss_source='auto'`, `reviewed_at` null). **Correct to Ignore** calls `POST …/acknowledge-auto-dismiss` (204) and removes the row. **Shouldn't Be Ignored** expands an inline restore form (type/category/fund) that calls `POST …/restore-from-dismiss` to create the transaction and retrain the rule. Tab bar refactored to 4 compact tabs with shortened labels (Review / Transfers / Auto / Ignored) and `aria-label` for accessibility.

## 2026-05-15 — PlaidImportReview: Auto-Created tab (approve / correct)

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Import Review page gains a third **Auto-Created** tab. Tab shows all `auto_created` pending imports (loaded from the new `auto_created` array in `GET /plaid/pending-imports`). **✓ Looks Correct** calls `POST …/approve-auto-created` (204) and removes the row; **Correct It** expands an inline form (type/category/fund) that calls `POST …/correct-auto-created` to update the transaction and retrain the rule. Old `recentlyAutoCreated` banner removed.

## 2026-05-15 — Plaid auto-dismissed: acknowledge/restore endpoints + index returns dismissed rows

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /plaid/pending-imports` now includes `dismissed` (auto-dismissed rows with `reviewed_at` null, with `plaidItem`); `?count_only=1` adds `dismissed_count`. Two new endpoints: `POST /plaid/pending-imports/{id}/acknowledge-auto-dismiss` (204 — calls `recordSeen`, sets `reviewed_at`, removes from queue) and `POST /plaid/pending-imports/{id}/restore-from-dismiss` (creates ledger transaction, retrains rule to `categorize`, marks import `confirmed`, returns transaction JSON).

## 2026-05-15 — Plaid auto-created: approve/correct endpoints + index returns full rows

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `routes/web.php`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /plaid/pending-imports` now returns `auto_created` (full rows with `suggestedCategory`, `plaidItem`, `transaction.category`) instead of the `recently_auto_created` integer count; `?count_only=1` now also includes `auto_created_count`. Two new endpoints: `POST /plaid/pending-imports/{id}/approve-auto-created` (204 — reinforces merchant rule) and `POST /plaid/pending-imports/{id}/correct-auto-created` (returns updated transaction — updates transaction fields and retrains merchant rule).

## 2026-05-15 — Transaction model: reverse HasOne to PlaidPendingImport; eager-load institution_name

- Files touched: `app/Models/Transaction.php`, `app/Http/Controllers/TransactionController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `Transaction` now has a `plaidPendingImport()` `HasOne` relationship (FK `transaction_id`). `GET /transactions` eager-loads `plaidPendingImport.plaidItem` so each Plaid-imported transaction includes `plaid_pending_import.plaid_item.institution_name` in the JSON response; non-Plaid transactions have `plaid_pending_import: null`.

## 2026-05-15 — Track dismiss source and reviewed_at on plaid_pending_imports

- Files touched: `database/migrations/2026_05_15_164512_add_dismiss_source_reviewed_at_to_plaid_pending_imports.php` (new), `app/Models/PlaidPendingImport.php`, `app/Services/PlaidTransactionSyncService.php`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: New `dismiss_source` column (varchar 16, nullable) on `plaid_pending_imports` — set to `'auto'` when `PlaidTransactionSyncService` auto-dismisses via merchant rule, and `'manual'` when the user dismisses via `PlaidImportController::dismiss()` or `dismissAsTransfer()`. New `reviewed_at` timestamp column (nullable) reserved for marking an auto-dismissed entry as audited so it can be excluded from a future review queue.

## 2026-05-15 — Month summary: fund advance transaction drill-down on closeout rules

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary`** adds **`fund_advance_transactions`** (per-fund advance expense rows for the viewer) and **`destination_id`** on each **`rule_preview.rules`** entry. On **Projected Closeout / Closeout Results**, fund-destination rules with advances in the month are tappable and open a bottom-sheet listing those transactions plus a total.

## 2026-05-15 — Savings Sweep Feature

**Summary:** Added "Savings Sweep" action to funds, allowing users to record when they move fund balances into their real savings account.

**Files touched:**

- `app/Http/Requests/SweepFundRequest.php` (new)
- `app/Services/FundService.php` — added `sweepToSavings()` method
- `app/Http/Controllers/FundController.php` — added `sweep()` action
- `routes/web.php` — added `POST /funds/{fund}/sweep`
- `tests/Feature/FundSweepTest.php` (new, 8 tests)
- `resources/js/pages/Funds.vue` — added Sweep button, modal, and history display
- `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`

**Behavioral impact:**

- New `FundMovement` type `savings_sweep` (debit, no transaction created)
- Sweep button appears on expanded fund cards only when balance &gt; 0
- Supports full sweep (clear entire balance) or partial sweep (leaves remainder in fund)
- Sweep movements visible in fund history modal with teal badge
- Zero impact on Transactions page, closeout math, or month-close guard

## 2026-05-11 — Ledger link suggestions scoped to importer’s own transactions

- Files touched: `app/Services/PlaidMatchingService.php`, `app/Http/Requests/LinkPlaidPendingImportRequest.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET …/ledger-candidates`** only returns `transactions` where **`user_id`** matches the **pending import owner** (the bank-linked user). **`POST …/link`** validates `transaction_id` the same way, and **`canLinkPendingImportToLedger`** rejects another member’s row even if amount/date/type match. Other matching (`findLedgerMatch` for calibration/tests) is unchanged.

## 2026-05-11 — Disable scheduled `plaid:daily-sync` (manual sync only for now)

- Files touched: `routes/console.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Laravel’s scheduler **no longer** runs `plaid:daily-sync` at 02:00. **`php artisan plaid:daily-sync`** (and UI sync buttons / webhooks) are unchanged. Uncomment the line in `routes/console.php` and re-add `use Illuminate\Support\Facades\Schedule` when daily automation should resume.

## 2026-05-11 — Import confirm: full transaction options (API + Import Review UI)

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/Concerns/TransactionPayloadValidationRules.php`, `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/StoreImportConfirmRequest.php`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Confirming a pending bank import accepts the **same transaction settings** as creating a transaction manually (splits, debt payment, advance fund + non-necessity, income debt association). **Import Review** loads debts and family users and exposes matching controls per expanded row. `learnFromConfirmation` records **`is_split`** from the confirmed payload. Shared validation lives in **`TransactionPayloadValidationRules`**; `description` max length remains on the per-request rules (not duplicated in the shared trait).

## 2026-05-11 — Plaid Link: `financekit_supported` (Apple Card / Wallet)

- Files touched: `config/plaid.php`, `app/Http/Controllers/PlaidController.php`, `.env.example`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Link token creation optionally sends **`financekit_supported: true`** (on by default via `PLAID_FINANCEKIT_SUPPORTED`); Bank Connections includes a short note that Apple Card depends on Plaid/Apple support and is typically completed on a compatible iPhone with Wallet access.

## 2026-05-11 — Import review: link to ledger + card dismiss on “To Review”

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/LinkPlaidPendingImportRequest.php`, `app/Services/PlaidMatchingService.php`, `routes/web.php`, `resources/js/pages/PlaidImportReview.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /plaid/pending-imports/{id}/ledger-candidates`** returns scored family ledger matches (±45 days, same amount/type, no `plaid_transaction_id`). **`POST …/link`** attaches the pending Plaid id to the chosen transaction, runs **`learnFromConfirmation`** from the pending merchant string, marks the pending import **`confirmed`**, and intentionally **skips `ClosedMonthGuard`** so closed-month history can be linked. **To Review** UI adds suggest/link and card-payment dismiss (same **`dismiss-as-transfer`** endpoint as the Transfers tab, including **`?learn=true`**).

## 2026-05-11 — Import review tabs + transfer cards + `plaidItem` on pending JSON

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `resources/js/pages/PlaidImportReview.vue`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Pending-imports index eager-loads `plaidItem` for both `pending` and `transfers` so the SPA can show institution name on transfer cards. Import Review uses separate lists, a two-tab UI (counts on badges; Transfers badge amber), transfer-specific dismiss actions and toast on “Always Ignore”, and defaults to the Transfers tab when there are transfers and nothing to review.

## 2026-05-11 — Pending-imports JSON: `pending` / `transfers` + `learnDismissRule`

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Services/PlaidMatchingService.php`, `resources/js/pages/PlaidImportReview.vue`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /plaid/pending-imports` returns `{ pending, transfers, recently_auto_created }` (non-transfer vs transfer-flagged pending). `POST …/dismiss-as-transfer` sets `dismissed` only; `?learn=true` calls `learnDismissRule` (rule `action=dismiss`, increments `total_seen_count` only). Replaces prior always-on transfer-dismiss learning. Vue import review and bank connections consume the new shape.

## 2026-05-11 — `dismiss-as-transfer` + dismiss merchant rule sync path

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Services/PlaidMatchingService.php`, `app/Services/PlaidTransactionSyncService.php`, `app/Services/PlaidCalibrationService.php`, `routes/web.php`, `tests/Feature/PlaidImportTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Sync/calibration “add pending” paths skip the review queue when a rule has `action=dismiss` (insert `dismissed` row for dedupe). `learnFromConfirmation` / calibration confirm paths pass `action=categorize`; `getSuggestion` forces `is_auto_eligible=false` for dismiss rules. `ingestPlaidRowsAsPending` counts only `pending` + `auto_created` (not auto-dismissed rows). (HTTP `dismiss-as-transfer` + index JSON refined in the `pending` / `transfers` + `learnDismissRule` entry above.)

## 2026-05-11 — Plaid transfer-detection columns + merchant rule `action`

- Files touched: `database/migrations/2026_05_11_220000_add_transfer_detection_to_plaid_tables.php`, `app/Models/PlaidItem.php`, `app/Models/PlaidMerchantRule.php`, `app/Models/PlaidPendingImport.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `plaid_merchant_rules.action` (default `categorize`; intended values `categorize` \| `dismiss`). `plaid_pending_imports` gains `is_transfer`, `plaid_category_primary`, `plaid_category_detailed`. `plaid_items.account_type` nullable (Plaid values e.g. `depository`, `credit`, `investment`, `loan`, `other`). Models’ `$fillable` / casts updated for mass assignment.

## 2026-05-11 — `PlaidImportTest` + ledger amount filter fix in `PlaidMatchingService`

- Files touched: `tests/Feature/PlaidImportTest.php`, `app/Services/PlaidMatchingService.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: New feature tests cover `PlaidMerchantRule::isAutoCreateEligible`, `findLedgerMatch` happy/null paths, pending-import confirm/dismiss/list JSON routes, cross-user confirm `403` (via explicit `Route::bind` in the test to bypass scoped route model binding), and `plaid:daily-sync` with `Http::fake` for `/transactions/sync`. Ledger candidate filtering now uses `whereBetween('amount', … ±0.01)` instead of `whereRaw('ABS(amount - ?) < ?', …)` so SQLite does not mis-associate placeholders (which could match unrelated rows, e.g. `ABS(amount - 0.01) < 99`).

---

## 2026-05-11 — Pending-import `count_only` + AppNav badge

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `resources/js/components/AppNav.vue`, `routes/web.php` (comment grouping), `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /plaid/pending-imports?count_only=1` returns `{ count }` (pending rows only). Account menu **Bank connections** shows a red count badge when `count > 0`; count loads on mount and when the sheet opens. Feature-map Plaid subsection expanded; SPA shell routes for import review / calibrate already documented.

## 2026-05-11 — PlaidCalibrate UI + calibration ledger JSON (`type`, `fund_id`)

- Files touched: `resources/js/pages/PlaidCalibrate.vue`, `resources/js/router/index.js`, `routes/web.php`, `app/Http/Controllers/PlaidImportController.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: SPA route `/plaid/calibrate/:itemId` (shell `{itemId}`) with tabs for matched / unmatched bank / unmatched ledger, local pagination over 100 rows per section, high-score matches pre-selected to **Confirm**, **Apply Calibration** posts `confirmed_pairs` + `import_as_new`, success screen links to Import Review. `GET …/calibrate` ledger JSON now includes `type` and `fund_id` for structured apply payloads.

## 2026-05-11 — Import Review page (confirm / dismiss UI)

- Files touched: `resources/js/pages/PlaidImportReview.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `/plaid/import-review` loads pending imports, categories, and funds; each row expands to confirm (`POST …/confirm`) or dismiss (`POST …/dismiss`) with leave animation; auto-import banner uses `recently_auto_created`.

## 2026-05-11 — Bank Connections + Plaid import/calibrate SPA pages

- Files touched: `resources/js/pages/BankConnections.vue`, `resources/js/pages/PlaidImportReview.vue`, `resources/js/pages/PlaidCalibrate.vue`, `resources/js/router/index.js`, `routes/web.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Bank Connections is production-oriented (no raw JSON preview). Pending count from `GET /plaid/pending-imports`; amber banner + review route; post-link success + Calibrate Now; per-item Sync this month (toast) / Calibrate / Disconnect. New shells `/plaid/import-review` and `/plaid/calibrate/:itemId` with Laravel `view('app')` entries.

## 2026-05-11 — `plaid:daily-sync` Artisan command + scheduler

- Files touched: `app/Console/Commands/PlaidDailySyncCommand.php`, `routes/console.php`, `docs/ai/00-repo-overview.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `php artisan plaid:daily-sync` runs `PlaidTransactionSyncService::syncItem` for every `PlaidItem` (or `--item={id}` only), catches/logs per-item failures, and prints a summary line per item (Plaid `added` count plus how many of those ids ended `pending` vs `auto_created` on that item). Laravel scheduler registers the same command daily at 02:00; production still needs `schedule:run` (cron or equivalent).

## 2026-05-11 — Plaid import HTTP (`PlaidImportController`, form requests, routes)

- Files touched: `app/Http/Controllers/PlaidImportController.php`, `app/Http/Requests/StoreImportConfirmRequest.php`, `app/Http/Requests/ApplyPlaidCalibrationRequest.php`, `routes/web.php`, `tests/Feature/PlaidCalibrationServiceTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Authenticated JSON endpoints under `/plaid/*` for listing pending imports (+ recent auto-create count), confirming/dismissing a pending import, calibration GET/POST (slim ledger JSON on GET), and “sync current month” via `fetchByDateRange` + `ingestPlaidRowsAsPending`. `applyCalibrationResults` tests now fake `/transactions/get` so no real Plaid HTTP is required when that path runs.

## 2026-05-11 — PlaidCalibrationService + `findLedgerMatchWithScore`

- Files touched: `app/Services/PlaidCalibrationService.php`, `app/Services/PlaidMatchingService.php`, `tests/Feature/PlaidCalibrationServiceTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `PlaidCalibrationService::buildCalibrationMatches` pulls the last two full calendar months via `fetchByDateRange`, matches Plaid rows to in-range unlinked ledger transactions, and returns `matched` / `unmatched_plaid` / `unmatched_ledger`. `applyCalibrationResults` applies user-confirmed Plaid↔ledger pairs (`learnFromConfirmation` + `plaid_transaction_id` on ledger) and stages `importAsNew` rows as `PlaidPendingImport`. `PlaidMatchingService::findLedgerMatchWithScore` exposes the match score (threshold unchanged).

## 2026-05-11 — Plaid sync: pending imports, modified/removed handling, `transactions/get`

- Files touched: `app/Services/PlaidTransactionSyncService.php`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: After `/transactions/sync`, `syncItem` calls `processSyncedTransactions` to upsert `plaid_pending_imports` for new Plaid ids (skipping duplicates), optionally auto-create ledger rows via `TransactionService` + `PlaidMatchingService`, update pending/linked ledger amounts on `modified`, delete pending rows on `removed`, and increment merchant `total_seen_count` when a rule matches. New `fetchByDateRange` uses paginated `/transactions/get` for calibration. Auto-create failures leave the pending row; sync does not run `ClosedMonthGuard`.

## 2026-05-11 — PlaidMatchingService (ledger match + merchant suggestions)

- Files touched: `app/Services/PlaidMatchingService.php`, `tests/Feature/PlaidMatchingServiceTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: New service (not wired to HTTP yet) matches Plaid raw rows to existing `transactions` by family, amount, date, type, and merchant/description similarity; reads/updates `PlaidMerchantRule` for suggestions and learning counters. PHPUnit coverage in `PlaidMatchingServiceTest`.

## 2026-05-11 — Plaid import Eloquent models (`PlaidPendingImport`, `PlaidMerchantRule`)

- Files touched: `app/Models/PlaidPendingImport.php`, `app/Models/PlaidMerchantRule.php`, `app/Models/PlaidItem.php`, `app/Models/Transaction.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Models map to `plaid_pending_imports` and `plaid_merchant_rules` with relations, scopes, and helper methods as documented. `PlaidItem::pendingImports()`, `Transaction` fillable includes Plaid import columns. No HTTP or sync behavior change yet.

## 2026-05-11 — Plaid import infrastructure migration (DB schema)

- Files touched: `database/migrations/2026_05_11_210000_add_plaid_import_infrastructure.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: After `migrate`, `transactions` again has nullable `plaid_transaction_id` and `import_source` with composite unique `transactions_family_plaid_unique` on `(family_id, plaid_transaction_id)`. New tables `plaid_pending_imports` and `plaid_merchant_rules` exist for staging and merchant-key rules. No application code reads or writes these yet; Plaid pull remains fetch-only JSON.

## 2026-05-11 — Plaid default API version fix (`INVALID_HEADERS`)

- Files touched: `config/plaid.php`, `.env.example`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Default `Plaid-Version` is now `2020-09-14` (a released Plaid API version). The previous default `2024-06-01` caused Plaid to return `INVALID_HEADERS` / `invalid api version override provided`. If `.env` sets `PLAID_API_VERSION`, it must be a valid released date from Plaid's versioning documentation.

## 2026-05-11 — Plaid fetch-only (no ledger integration)

- Files touched: `app/Services/PlaidTransactionSyncService.php`, `app/Http/Controllers/PlaidController.php`, `app/Http/Controllers/PlaidWebhookController.php`, `app/Models/Transaction.php`, `app/Http/Controllers/TransactionController.php`, `database/migrations/2026_05_11_200000_remove_plaid_columns_from_transactions_table.php`, `resources/js/pages/BankConnections.vue`, `tests/Feature/PlaidIntegrationTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Plaid still links items and calls `/transactions/sync`, but results are returned as JSON (`pull`) only and **do not** create or update `transactions` rows. Webhooks advance the sync cursor via the same fetch helper without ledger writes. `plaid_transaction_id` / `import_source` columns are removed from `transactions` by `2026_05_11_200000_remove_plaid_columns_from_transactions_table` (later re-added for schema-only by `2026_05_11_210000_add_plaid_import_infrastructure`; PHP sync still does not populate them). Link/exchange no longer requires `family_id`. Bank Connections UI shows counts and a small raw JSON preview; it does not dispatch ledger refresh events.

## 2026-05-11 — Plaid bank import (US personal, read-only transactions)

**Superseded** by **Plaid fetch-only** above.

- Files touched: `config/plaid.php`, `database/migrations/2026_05_11_120000_create_plaid_items_and_import_columns_on_transactions.php`, `app/Models/PlaidItem.php`, `app/Models/Transaction.php`, `app/Models/User.php`, `app/Http/Controllers/PlaidController.php`, `app/Http/Controllers/PlaidWebhookController.php`, `app/Http/Requests/ExchangePlaidTokenRequest.php`, `app/Http/Controllers/TransactionController.php`, `app/Services/PlaidClient.php`, `app/Services/PlaidTransactionSyncService.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `routes/web.php`, `resources/js/pages/BankConnections.vue`, `resources/js/router/index.js`, `resources/js/components/AppNav.vue`, `tests/Feature/PlaidIntegrationTest.php`, `.env.example`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact (historical): Initial Plaid scaffolding; ledger import was removed in the fetch-only follow-up.

---

## 2026-05-08 — Closed-month transaction mutation guard

- Files touched: `app/Services/ClosedMonthGuard.php`, `app/Http/Controllers/TransactionController.php`, `app/Http/Controllers/DebtController.php`, `app/Http/Controllers/FundController.php`, `resources/js/components/TransactionForm.vue`, `resources/js/pages/Transactions.vue`, `tests/Feature/ClosedMonthMutationLockTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transaction-producing mutations are now rejected when the family month is hard-closed or an affected user has soft-closed the month. This covers direct transaction create/update/delete, split participants, mirrored debt-payment creditors, debt payments, and fund borrow/repay. Transaction UI now shows closed-date messaging and disables edit/delete interactions for the viewer's locked month.

## 2026-05-08 — Month Summary split source sign fix

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Split balance source rows now sign amounts by source direction instead of final net direction: transactions created by the viewer show as positive receivables, while transactions created by the counterparty show as negative payables. Split source history rows use the same signs/colors.

## 2026-05-08 — Mobile initial page top alignment

- Files touched: `resources/js/app.js`, `resources/js/components/AppNav.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Authenticated mobile pages no longer add a top safe-area offset above each page header, so page content starts flush against the header/viewport edge. Initial load and `pageshow` now force a double animation-frame scroll reset to keep mobile browsers from restoring a slight scrolled-down position on render.

## 2026-05-08 — Undo Hard Close

- Summary: Added ability for head of household to fully revert a month's hard close, restoring fund balances, debt balances, interest accruals, title savings, and split debt state to pre-close condition.
- Files touched:
  - `app/Services/MonthCloseoutService.php` — new `undoHardClose()` method
  - `app/Http/Controllers/MonthCloseoutController.php` — new `undoHardClose()` action
  - `routes/web.php` — new `POST /closeout/undo-hard-close` route
  - `resources/js/pages/MonthSummary.vue` — new `Undo Hard Close` button (head of household only)
  - `tests/Feature/UndoHardCloseTest.php` — 11 feature tests
- Behavioral impact:
  - Head of household can now undo a hard close from the Month Summary page
  - All closeout-generated transactions, fund movements, title savings, and interest accruals are deleted/reversed
  - Split debts are re-pended for reconsolidation at the next hard close
  - Clamped behavior: debt balances cannot go negative if post-closeout payments were made on consolidated debts

## 2026-05-08 — Add undo-hard-close feature test coverage

- Files touched: `tests/Feature/UndoHardCloseTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added a dedicated PHPUnit feature test class for `POST /closeout/undo-hard-close` with 11 scenarios covering auth/authorization/validation guards plus reversal behavior for hard-close records, fund allocations, debt allocations, title savings + completion transactions, interest accrual rollback, advance settlement rollback, and split-debt consolidation reversal with pending-debt recreation.

## 2026-05-08 — Month Summary adds Undo Hard Close action

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Month Summary header now shows an `Undo Hard Close` button for users with `can_manage_family` when the viewed month is already hard-closed. Tapping it requires destructive confirmation and then calls `POST /closeout/undo-hard-close`; on success the month summary reloads and closeout status updates in place.

## 2026-05-08 — Add closeout undo-hard-close controller endpoint

- Files touched: `app/Http/Controllers/MonthCloseoutController.php`, `routes/web.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added `POST /closeout/undo-hard-close` wired to `MonthCloseoutController::undoHardClose`. Endpoint validates `{year, month}`, requires authenticated family membership and `can_manage_family`, calls `MonthCloseoutService::undoHardClose`, returns success JSON on revert and `422` with service validation message when the month cannot be reverted.

## 2026-05-08 — Add month hard-close full undo service method

- Files touched: `app/Services/MonthCloseoutService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/07-workflows.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added `MonthCloseoutService::undoHardClose(Family $family, int $year, int $month)` to fully revert hard-close effects for a month in one DB transaction: restore debt/fund balances from closeout artifacts, remove closeout-generated transactions/fund movements/title savings, reverse consolidated contribution debt changes, recreate pending split debts, reverse month interest accrual entries, and remove soft/hard close records.

## 2026-05-08 — Split balances now include split debt repayments

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `resources/js/pages/Transactions.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `member_balances` now includes `is_split` debt-payment expenses in month net IOU math and in source breakdown/history totals; closeout-generated split rows (`is_closeout_initiated=true`) remain excluded. Split-balances helper text in Month Summary and Transactions was updated to match.

## 2026-05-08 — Global guard: prevent wheel changes on number inputs

- Files touched: `resources/js/app.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added a global capture-phase `wheel` listener that blurs focused `input[type="number"]` controls when wheel scrolling occurs over them, preventing accidental value changes for all existing and future number inputs.

## 2026-05-08 — Month summary selector reload fix

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Changing the **View month** selector now reloads month-summary data immediately from the selected value (before route navigation), so the page data updates even if route-param watchers are skipped or delayed. Route updates still follow via `/month-summary/:yearMonth`.

## 2026-05-08 — Month summary: add top month selector

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Month Summary now includes a top **View month** dropdown that navigates to `/month-summary/:yearMonth` for the selected month and reloads the summary in place, so users can switch months without backing out to Transactions.

## 2026-05-08 — Split source subtotals now show owed direction

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In **Split balances (this month)**, source subtotal rows (**from your created** / **from their created**) now render signed values with direction-aware colors: positive green when that source contributes to money owed to you, negative red when it contributes to money you owe.

## 2026-05-08 — Month summary split balances: source breakdown + grouped history

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `member_balances` now includes per-counterparty source totals split by creator (`from_you_created_amount`, `from_them_created_amount`) and transaction history arrays for each source (including `category_icon`). Month Summary UI shows both subtotals under each split-balance row and adds History buttons that open a bottom sheet grouped by category (with icon header) and then sorted by date within each category. History rows with empty descriptions now display the category name as the label.

## 2026-05-08 — Transactions edit modal restores list scroll position

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When opening an edit form from the Transactions list, the page now records the current `window.scrollY` and restores it after a successful save/reload, so users remain at their prior spot instead of jumping back to the top.

## 2026-05-08 — Transactions: add non-necessity row pill

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transaction cards now include a violet **Non-necessity** pill when `type='expense'` and `is_non_necessity=true`, shown in the same pill row as advance/debt/borrow/closeout tags.

## 2026-05-08 — Category defaults: advance/non-necessity now per user-category

- Files touched: `database/migrations/2026_05_08_122741_create_category_user_defaults_table.php`, `app/Models/Category.php`, `app/Models/User.php`, `app/Models/CategoryUserDefault.php`, `app/Http/Controllers/CategoryController.php`, `tests/Feature/CategoryTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `split_default` remains a shared family-category setting, but `advance_fund_id` and `is_non_necessity_default` are now persisted per (`category`, `user`) in `category_user_defaults`. `GET /categories` resolves those two defaults for the authenticated user only, and category create/update writes shared category fields plus only the caller’s personal defaults. Migration backfills any existing category-level advance/non-necessity values to each family’s `head_of_household` user before dropping those columns from `categories`.

## 2026-05-07 — Non-necessity transaction feature

- Added `is_non_necessity` (boolean) to transactions table and model
- Added `is_non_necessity_default` (boolean) to categories table and model
- `StoreTransactionRequest`: validates `is_non_necessity` (requires expense, `advance_fund_id`, no split, qualifying fund rule)
- `StoreCategoryRequest`: validates `is_non_necessity_default` (same constraints)
- `FundController::index`: now returns `has_non_necessity_rule` per fund
- `MonthCloseoutService`: excludes `is_non_necessity=true` transactions from expense basis in `calculateExpenseTotalTowardRemainingBasis()`
- `MonthSummaryController`: exposes `non_necessity_expenses` in `rule_preview.basis`
- `TransactionForm.vue`: non-necessity toggle in advance fund section (conditional on fund rule)
- `Categories.vue`: non-necessity default checkbox (conditional on fund rule)
- `MonthSummary.vue`: "Expenses" label becomes "Necessity Expenses" when non-necessities exist; adds Total Necessities / Total Non-Necessities rows under Total expenses
- `Transactions.vue`: adds Total Necessities / Total Non-Necessities breakdown in period totals card when applicable
- Behavioral impact: non-necessity advances are excluded from the remaining pool calculation; the advance settlement still deducts them from the fund at closeout, so the fund receives (rule allocation − advance amount) net

## 2026-05-07 — Transactions period totals: necessity vs non-necessity expense breakdown

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions period totals now compute `totalNonNecessityExpenses` from viewer-counted expense rows where `is_non_necessity=true` and `is_closeout_initiated=false`. When that value is positive, the totals card shows conditional sub-rows for **Total Necessities** and **Total Non-Necessities** (violet), and the existing note line removes its own divider to avoid double top borders.

## 2026-05-07 — Month summary: show non-necessity expense partition in UI totals

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `MonthSummary.vue` now reads `rule_preview.basis.non_necessity_expenses` into computed helpers and, when positive, relabels projected-closeout **Expenses** as **Necessity Expenses**. The **Your Expenses** footer now adds conditional sub-rows for **Total Necessities** (`expenseCategoriesTotal - nonNecessityExpenses`) and **Total Non-Necessities** (violet), so the displayed category total is explicitly partitioned without changing existing total math.

## 2026-05-07 — Categories: non-necessity default toggle gated by advance fund rule

- Files touched: `resources/js/pages/Categories.vue`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Category create/edit now carries `is_non_necessity_default` in the local form state and submit payload, but only effectively applies it for expense categories with an `advance_fund_id`. The modal shows **Default transactions as non-necessity** only when the selected advance fund reports `has_non_necessity_rule=true`, auto-clears the flag when the fund is removed or type switches from expense, and category cards now display a **Non-Necessity Default** badge for qualifying expense categories.

## 2026-05-07 — Transaction form non-necessity toggle for qualifying advance funds

- Files touched: `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: In `TransactionForm`, expense rows with an advance fund now show a **Mark as non-necessity** toggle only when the selected fund has `has_non_necessity_rule=true`. Submit includes guarded `is_non_necessity` payload logic (expense + non-split + advance + qualifying fund). The flag auto-clears when split/debt modes or fund/type state make it ineligible, and category selection auto-applies `is_non_necessity_default` when the category and selected fund qualify.

## 2026-05-07 — Add `non_necessity_expenses` to month-summary preview basis

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `getRulePreview()` now exposes `basis.non_necessity_expenses` (month sum of `is_non_necessity=true` advance expenses, non-closeout rows) while keeping `basis.total_expenses` as the necessity-only closeout basis. `expense_closeout_basis.lines` now explicitly states non-necessity advances are excluded from that total and settled against funds at closeout.

## 2026-05-07 — Exclude non-necessity advances from closeout expense basis

- Files touched: `app/Services/MonthCloseoutService.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `MonthCloseoutService::calculateExpenseTotalTowardRemainingBasis` now excludes solo expenses where `is_non_necessity=true`, so those rows no longer reduce remaining-after-expenses during closeout preview/hard-close math. Advance-tagged non-necessity rows are still deducted from fund balances by `applyFundAdvances()` at closeout.

## 2026-05-07 — Persist `is_non_necessity` in TransactionService create/update payloads

- Files touched: `app/Services/TransactionService.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Non-debt `TransactionService::createTransaction` and `updateTransaction` now set `transactions.is_non_necessity` from payload only when the row is an expense, has `advance_fund_id`, is not split, and the incoming flag is truthy; otherwise the stored value is `false`.

## 2026-05-07 — Validate category `is_non_necessity_default` eligibility

- Files touched: `app/Http/Requests/StoreCategoryRequest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added `is_non_necessity_default` boolean normalization/validation for category create/update. The flag is auto-forced to `false` unless the category is expense-type with `advance_fund_id`. When explicitly true, validation now requires an active auth-user closeout `FundRule` targeting that fund with `destination_type='fund'`, `allocation_type='percentage'`, and `allocation_base='remaining'`; otherwise validation fails on `is_non_necessity_default`.

## 2026-05-07 — Validate `is_non_necessity` eligibility in `StoreTransactionRequest`

- Files touched: `app/Http/Requests/StoreTransactionRequest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added `is_non_necessity` boolean request validation/normalization for transaction create/update. The flag is auto-forced to `false` when the transaction is not an eligible expense shape (requires expense, non-split, has `advance_fund_id`, and no `debt_id`). When explicitly true, validation now requires a matching active auth-user closeout `FundRule` targeting that advance fund with `destination_type='fund'`, `allocation_type='percentage'`, and `allocation_base='remaining'`; otherwise validation fails on `is_non_necessity`.

## 2026-05-07 — Add `has_non_necessity_rule` to `GET /funds` rows

- Files touched: `app/Http/Controllers/FundController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /funds` now includes `has_non_necessity_rule` on both personal and family fund rows. The flag is computed from one preloaded set of the auth user’s active remaining-percentage fund-rule destinations and is `true` when a matching rule targets that fund id.

## 2026-05-07 — Add non-necessity boolean columns to categories and transactions

- Files touched: `database/migrations/2026_05_08_020419_add_is_non_necessity_to_transactions_table.php`, `database/migrations/2026_05_08_020419_add_is_non_necessity_default_to_categories_table.php`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added `transactions.is_non_necessity` and `categories.is_non_necessity_default` (both default `false`) via new migrations, and applied them with `php artisan migrate --no-interaction`. No runtime logic changes yet; these columns are now available for future transaction/category behavior.

## 2026-05-07 — Force top-of-page on SPA load/navigation (mobile scroll restore fix)

- Files touched: `resources/js/app.js`, `resources/js/router/index.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The SPA now disables browser scroll restoration (`history.scrollRestoration = 'manual'`) and Vue Router always scrolls to `{ top: 0, left: 0 }` on route navigation, so users start from the top of each page instead of landing partially scrolled down on mobile.

## 2026-05-07 — Respect top safe-area inset in authenticated app shell

- Files touched: `resources/js/components/AppNav.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `AppNav` now applies `padding-top: env(safe-area-inset-top, 0px)` to the main routed-content area so page content does not render under the top header/notch region on mobile; page tops align directly beneath the visible header area.

## 2026-05-06 — Split balances (month): Transactions + month-summary IOU math

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `resources/js/pages/Transactions.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`member_balances`** now counts only **split bill** expenses in the selected month (**excludes `is_debt_payment` and `is_closeout_initiated`**, matching viewer **`category_totals`** split-share rules). **Month Summary** renames/clarifies **Split balances (this month)** and surfaces it earlier (after income, before repayments). **Transactions** loads **`GET /month-summary`** during calendar-month loads and shows the same **`member_balances`** card only when rows exist (**Custom Range** clearing included).

## 2026-05-06 — Month summary viewer category_totals regressions (closeout-initiated expense + borrow income)

- Files touched: `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Tests only.** Finding 4–style: **`getCategoryTotals`** keeps solo expense **`category_totals`** excluding **`is_closeout_initiated`** through single-member hard-close; **`rule_preview.basis.total_expenses`** stays aligned. Finding 5–style: **`is_borrow`** income excluded from **`category_totals`** and **`rule_preview.basis.gross_income`**. Replaced **`test_income_category_totals_exclude_borrow_transactions`** with **`test_income_category_totals_exclude_is_borrow_transactions`**.

## 2026-05-06 — Month summary preview vs hard-close: debt-rule nominal projection + consistency tests

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/PreviewHardCloseConsistencyTest.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/00-repo-overview.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`getRulePreview`** keeps **`basis.gross_allocations_total`** and **`remaining_after_expenses`** aligned with **`MonthCloseoutService::allocateToDebt`** using **capped** paydowns while exposing **nominal** rule math in **`projected_amount`** for **`destination_type=debt`** (**`net_after_advances`** = capped paydown **`MonthSummary.vue`** still shows **`net`** via **`rulePreviewNet()`**, so UI dollars stay capped). New **`tests/Feature/PreviewHardCloseConsistencyTest.php`** guards preview basis vs single-member soft→auto-hard-close parity; existing debt preview assertion in **`MonthCloseoutTransactionDateTest`** updated.

## 2026-05-06 — Docs: FundAllocationTest status + net_income closeout wording

- Files touched: `docs/ai/09-known-decisions.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`, `tests/Feature/TransactionTest.php`
- Behavioral impact: **No app runtime change.** AI docs now state that `tests/Feature/FundAllocationTest.php` **passes** and summarize what it asserts (no per-income allocation; borrow scenarios). The `net_income` decision documents `MonthCloseoutService::processUserCloseoutRules` and explicitly notes `FundService::processIncome` is not used on month close. Feature map fund-rules test row updated to match. **`test_income_transaction_can_create_new_debt`** now asserts the created `Debt` via the **Eloquent model** so `.env.testing` **SQLite** (boolean `1`, datetime `loan_received_date`) does not break `assertDatabaseHas` strict matching.

## 2026-05-06 — Title closeout rules: unique active destination_title + stable CloseoutTitleSaving.rule_id

- Files touched: `app/Http/Controllers/FundController.php`, `app/Services/MonthCloseoutService.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`POST`/`PUT /closeout-rules`** reject **`destination_title`** clashes for **two active `destination_type=title`** rules owned by the same user. **`allocateToTitle`** only assigns **`rule_id`** on **new** **`CloseoutTitleSaving`** rows (belt-and-suspenders if legacy duplicates exist), so **title completion** expenses use the **first** rule’s **`closeout_expense_category_id`**.

## 2026-05-06 — Month summary income category totals omit fund borrows

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`category_totals`** viewer-income query **filters `is_borrow = false`**, so **Total income** matches **`rule_preview.basis.gross_income`** (borrows remain visible via **Fund In/Out**). **Month Summary** income note references borrows alongside debt repayments.

## 2026-05-06 — Month summary category totals omit closeout-initiated solo expenses

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `category_totals`** no longer sums **`is_closeout_initiated`** **solo** viewer expenses into **Your Expenses**, so **Total expenses** matches **`rule_preview.basis.total_expenses`** aside from categorized debt repayments merged into categories (unchanged). **Month Summary** copy directs users to Fund In/Out / Debt Repayments for hard-close ledger lines.

## 2026-05-06 — Month summary preview: debt rules capped at debt balance

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`getRulePreview`** caps **`destination_type=debt`** **`projected_amount`** at the debt’s **current balance** (initial snapshot from **`whereIn`** on rule destination ids, then **running preview balances** across gross and remaining rules), aligning **`gross_allocations_total`**, **`remaining_after_expenses`**, and remaining-base previews with **`MonthCloseoutService::allocateToDebt`**.

## 2026-05-06 — Month summary preview: gross percentage rules halt when gross pool exhausted

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`getRulePreview`** now mirrors **`MonthCloseoutService::processUserCloseoutRules`** gross-base iteration: processing stops once **`$grossRemaining <= 0`**, eliminating bogus positive percentages after the gross pool is used up. **`rule_preview.rules`** still lists skipped gross rules with **`projected_amount` 0** so ordering matches saved **`FundRule` order**.

## 2026-05-06 — Month summary: Hard Close visibility uses can_manage_family

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`MonthSummary.vue`** `canHardClose` now checks **`currentUser.can_manage_family`** instead of **`is_admin`**, so **head_of_household** users who are not admins see **Hard Close** when all members have soft-closed and the month is not hard-closed—aligned with **`MonthCloseoutController`**.

## 2026-05-06 — Closeout: gross fund rules net of advances for remaining pool (preview + hard close)

- Files touched: `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `rule_preview.basis.gross_allocations_total`** and **`remaining_after_expenses`** now treat **gross/net-base rules** whose destination is a **fund** like **`net_after_advances`** for the **remaining** equation—month **advance_fund_id** expenses already in **`total_expenses`** no longer stack with the full nominal gross allocation. **Hard close** uses the same netting when computing the **remaining** rule pool. **`MonthCloseoutService::fundAdvanceOutstandingByFundForUserMonth`** is the shared source for advance totals; **`MonthSummaryController`** delegates to it. Nominal rule amounts and ledger allocations from closeout are unchanged.

## 2026-05-06 — Month summary: debt repayments by category + Uncategorized Debt Payments

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `category_totals`** merges **categorized** debt-repayment expenses into their **expense category**; only **uncategorized** repayments (solo or the viewer’s split share when the parent has no category) roll into the synthetic row, renamed **Uncategorized Debt Payments** (`category_id=-1`). Closeout expense totals are unchanged.

## 2026-05-06 — Month summary: negative remaining warning + expense basis in API/UI

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `rule_preview.basis.remaining_after_expenses`** is now **signed** (may be negative) instead of clamped at zero. New fields: **`basis.gross_allocations_total`**, **`rule_preview.expense_closeout_basis.lines`**. Month summary **Projected Closeout / Closeout Results** shows an **amber alert** when remaining is negative, explains eligible expenses, and shows **gross-base rule** deductions in the basis summary row when non-zero.

## 2026-05-06 — Month summary: debt repayments in categories + closeout expense basis

- Files touched: `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `category_totals`** adds a synthetic **Debt payments** row (`category_id=-1`) for the viewer’s tracked repayments (solo payer amount and split shares; not double-counted in other categories). **`rule_preview.basis.total_expenses`** and **hard-close remaining-base math** now count the same viewer expenses via **`MonthCloseoutService::expenseTotalTowardRemainingBasis`** (includes debt repayments; still excludes `is_closeout_initiated` and `is_borrow`; split query now applies those filters on the parent transaction). Split expense basis no longer includes stray split rows on ineligible parents. Month summary UI explains the link to projected closeout.

## 2026-05-06 — Month summary: top four categories + expand + section totals

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Your Expenses** and **Your Income** on the month summary page now default to the **four largest** category rows (by amount), with a button to show the remainder when applicable. A **Total expenses** / **Total income** row sums **all** categories in that section. Sorting is by total descending on the client.

## 2026-05-06 — Fix native date inputs overflowing viewport on mobile

- Files touched: `resources/css/app.css`, `resources/js/components/TransactionForm.vue`, `resources/js/components/AppNav.vue`, `resources/js/pages/Transactions.vue`, `resources/js/pages/Debts.vue`, `resources/js/pages/Funds.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`input[type=date]`** (and related types) are constrained globally; transaction / debt / fund bottom sheets clip horizontal overflow; **Transactions** custom date range stacks vertically on narrow screens. Prevents the transaction **date** field from widening past the device width on iPhone.

## 2026-05-06 — Safari iPhone: stronger native date width (WebKit fill-available + no 16px on date)

- Files touched: `resources/css/app.css`, `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Touch Safari **≤640px** uses **`-webkit-fill-available`** width for date/time/month inputs; **mobile `font-size: 16px` no longer applies** to those types (was widening WebKit’s picker). **`::-webkit-datetime-edit`** subtree gets flex shrink rules. **`TransactionForm`** date sits in an **`overflow-hidden` + `contain:layout`** bordered wrapper with a borderless input. May cause slight focus-zoom on date fields on iOS vs other fields; tradeoff favors no horizontal scroll.

## 2026-05-06 — Mobile numeric fields use inputmode for digit-first keypads

- Files touched: `resources/js/support/mobileNumericInputAttrs.js` (new), `resources/js/components/TransactionForm.vue`, `resources/js/components/SplitEditor.vue`, `resources/js/components/App.vue`, `resources/js/pages/Dashboard.vue`, `resources/js/pages/CloseoutRules.vue`, `resources/js/pages/Funds.vue`, `resources/js/pages/Debts.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`inputmode="decimal"`** (amounts, APR %, split %) and **`inputmode="numeric"`** (integer-only like rule order) plus **`enterkeyhint="done"`** on **`type="number"`** fields so iOS/Android open appropriate numeric keyboards instead of defaulting to the full QWERTY layout.

## 2026-05-06 — Mobile viewport: no horizontal scroll, reduce iOS zoom-on-focus

- Files touched: `resources/views/app.blade.php`, `resources/css/app.css`, `resources/js/AppShell.vue`, `resources/js/components/AppNav.vue`, `resources/js/pages/Login.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`viewport-fit=cover`**, **`overflow-x: clip`** on root elements, **`min-w-0`** on nav’s main slot, **`100dvh`** min-heights where relevant, nav **safe-area bottom padding**, and **16px minimum** on form controls **at mobile widths** to avoid incidental zoom and sideways panning after login.

## 2026-05-06 — Month summary category totals scoped to authenticated user

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`GET /month-summary` `category_totals`** no longer aggregates the whole household; each member sees **their own income and expenses** plus **their split-share amounts** only. **`MonthSummary.vue`** labels Expenses/Income sections as yours.

## 2026-05-06 — Month summary rule preview nets fund allocations against advances

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /month-summary` **`rule_preview.rules`** now adds **`fund_advance_outstanding_before`** and **`net_after_advances`**. For **fund** destinations, advances are summed from viewer expenses this month with matching **`advance_fund_id`**; each rule consumes the outstanding advance pool in rule order (**same fund, multiple rules** shares one pool—second rule sees reduced outstanding). **`net_after_advances` = projected − outstanding before**, so it **can go negative**. Debt/title rules keep **`fund_advance_outstanding_before`** at 0 and **`net_after_advances` = projected_amount**. **`MonthSummary.vue`** shows the net prominently (amber when negative).

## 2026-05-06 — Month summary split debt repayment shows each member's share

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/DebtRepaymentTransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /month-summary` **`debt_repayments.paid`** now filters payer-side **`is_debt_payment` expense** rows to anyone on **`transaction_splits`**, not only **transaction.owner**; **`amount`** is that viewer's **`transaction_splits`** share for **`is_split`** repayments (solo repayment rows unchanged). Creditor **`received`** lines remain the full mirrored income amount.

## 2026-05-06 — Categories: equal split when enabling split default

- Files touched: `resources/js/pages/Categories.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: On the category add/edit modal, checking **Use as split default** now fills **`split_default` with equal shares** across the family (same helper as transactions). Existing saved distributions still load when editing until the checkbox is turned off/cleared.

## 2026-05-06 — Categories: tap row to edit category

- Files touched: `resources/js/pages/Categories.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The category list opens the edit modal when the **row** is tapped or clicked (plus keyboard Enter/Space when focused); the pencil control was removed. **Delete** stays on the right with a larger touch target and `click.stop` so it never opens edit.

## 2026-05-06 — Transactions page: refetch list after edit so date changes apply immediately

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Saving an edit from the Transactions modal now **reloads the current filter** (same as after create), so moving a transaction out of the viewed month/range removes it from the list without a full page refresh—and moving one in shows it after refetch.

## 2026-05-06 — Default transaction splits equally across family

- Files touched:
  - `resources/js/support/equalFamilySplit.js` (new)
  - `resources/js/components/TransactionForm.vue`, `resources/js/components/SplitEditor.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Turning on **Split** or choosing an expense category with split default fills **equal percentages** across all loaded family members (precise rounding to 100%); users edit from there. Saved category `split_default` templates no longer seed the form—only the category’s “use split” signal is used. **Equal Split** in `SplitEditor` uses the same rounding logic.

## 2026-05-06 — Remove Split title-row pill from Transactions list

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Split expenses no longer show a **Split** pill next to the category title; only the existing amount-column **Split: Total…** control + modal remain.

## 2026-05-06 — Alphabetical category dropdown in TransactionForm

- Files touched: `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: When creating or editing a transaction (FAB or Transactions modal), income and expense category options are listed **A–Z by name** (case-insensitive), instead of API order.

## 2026-05-06 — Add heart icon option to category icon picker

- Files touched: `resources/js/components/IconPicker.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Category icon picker now includes a heart emoji (`❤️`) option under the Other icon group.

## 2026-05-06 — Add family icon option to category icon picker

- Files touched: `resources/js/components/IconPicker.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Category icon picker now includes a family emoji (`👨‍👩‍👧‍👦`) option under the Other icon group.

## 2026-05-06 — Add dog icon option to category icon picker

- Files touched: `resources/js/components/IconPicker.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Category icon picker now includes a dog emoji (`🐶`) option under the Other icon group.

## 2026-05-06 — Fix month-summary fund movements leaking prior closeout month

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `app/Services/MonthCloseoutService.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /month-summary` fund movement filtering now scopes closeout movement types (`closeout_allocation`, `advance_settlement`) by the tagged closeout month instead of movement `created_at`, preventing prior-month closeouts run later from showing in the wrong month (for example, April closeout movements appearing in May). New closeout movement descriptions are normalized to `YYYY-MM` tags, and regression coverage verifies the month separation.

## 2026-05-06 — Fix remaining-percentage closeout rules to use shared basis

- Files touched: `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthSummaryController.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Remaining-base percentage closeout rules now compute from one shared remaining-after-expenses basis (instead of cascading on a shrinking percentage pool). This applies consistently to both hard-close execution and `GET /month-summary` rule preview, so scenarios like two 50% remaining rules now project/apply equal amounts from the same base.

## 2026-05-06 — Closeout-generated movement transactions + rule default expense category

- Files touched: `database/migrations/2026_05_06_161500_add_closeout_transaction_fields.php`, `app/Models/FundRule.php`, `app/Models/CloseoutTitleSaving.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/FundController.php`, `app/Http/Controllers/BankBalanceController.php`, `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/CloseoutRules.vue`, `resources/js/pages/Transactions.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Hard-close rule allocations to **funds** now also create closeout-tagged expense transactions in the ledger; debt-allocation closeout payments can now carry a default category from the rule; closeout rules now support optional `closeout_expense_category_id`. Title savings completion now creates a closeout-tagged expense transaction (and undo completion deletes it). Transactions UI now visually distinguishes closeout-generated rows with a dedicated badge/tint and blocks manual edit/delete for those system-generated entries. Closeout expense-basis math excludes closeout-tagged rows so generated movement entries do not recursively alter same-run allocation results.

## 2026-05-06 — Transactions month dropdown now includes next two months

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Month quick-select now starts two months ahead of the current month and continues in descending order, so users can preselect upcoming months as well as current/past months without losing correct cross-year ordering.

## 2026-05-06 — Fix Transactions month dropdown order across new year

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions month quick-select now renders as a single descending month timeline (latest to oldest) instead of separate current-year/prior-year blocks, so month ordering remains correct around year boundaries (e.g., Jan follows Dec in the expected chronological sequence).

## 2026-05-06 — Fix transaction month-list refresh, live category options, and isolate test DB

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/components/AppNav.vue`, `resources/js/pages/Categories.vue`, `.env.testing`, `docs/ai/01-architecture.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions page now refetches the active filter after create events (including global FAB events), so transactions dated in other months no longer appear in the current month until refresh. Category create/update/delete now broadcasts `categories-changed`, and `AppNav` listens/reloads FAB dependencies so new categories appear immediately in transaction category options. Added repository `.env.testing` using in-memory SQLite so PHPUnit/`RefreshDatabase` does not wipe local MySQL app data by default.

## 2026-05-06 — Monthly debt interest applied at family hard-close month-end

- Files touched: `database/migrations/2026_05_06_133500_add_interest_fields_to_debts_table.php`, `app/Models/Debt.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Debts now support optional interest configuration (`interest_enabled`, `interest_rate`). During `POST /closeout/hard-close`, the service applies one monthly interest accrual to all eligible debts in the family and records `interest_last_applied_at` as the closed month’s last day, so accrual timing is tied to the month being closed (not the day closeout is run). Debts UI now allows enabling/editing APR on create/edit and displays APR on debt cards.

## 2026-05-06 — Add loan received date + daily closeout interest accrual with payment-date impact

- Files touched: `database/migrations/2026_05_06_134200_add_loan_received_date_to_debts_table.php`, `app/Models/Debt.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Debts now support optional `loan_received_date`. Closeout debt interest now uses daily accrual (`APR / 365`) across the closed month window (rather than flat APR/12), and uses debt-payment expense transaction dates to reduce accrual after payments made mid-month. This keeps month-close interest closer to standard lender behavior while still applying accrual through the closed month-end date regardless of when users run closeout.

## 2026-05-06 — Interest accrual now appears in debt history and no longer changes principal

- Files touched: `database/migrations/2026_05_06_140000_add_interest_accruals_to_debts_table.php`, `app/Models/Debt.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Hard-close interest accrual now increases only `debts.balance`; `debts.amount` remains the original principal. Each accrual is appended to `debts.interest_accruals`, and `GET /debts/{debt}/payments` now includes `type='interest_accrual'` entries so the Debts History modal shows monthly interest events in the timeline.

## 2026-05-06 — Income transaction “New Debt” supports debt settings

- Files touched: `resources/js/components/TransactionForm.vue`, `app/Http/Requests/StoreTransactionRequest.php`, `app/Services/TransactionService.php`, `tests/Feature/TransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The income form path (`income_debt_mode='new'`) now accepts debt settings directly when creating a debt from income: `income_new_interest_enabled` and `income_new_interest_rate`. `loan_received_date` for this path is automatically derived from `transaction_date` instead of being manually entered.

## 2026-05-06 — Income transactions can create or expand debt

- Files touched: `app/Http/Requests/StoreTransactionRequest.php`, `app/Services/TransactionService.php`, `resources/js/components/TransactionForm.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Income entries now support optional debt association in the transaction form. Users can mark income as debt-backed by either linking an existing debt they owe or creating a new debt inline (external creditor or family member). The income still behaves as normal month income for closeout/allocation math. When selected, debt amount and balance are increased/created at transaction save time and linked via `transactions.debt_id`. Transaction updates/deletes roll back this linked debt amount so debt totals stay consistent.

## 2026-05-06 — Align fund allocation tests with closeout behavior

- Files touched: `tests/Feature/FundAllocationTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `FundAllocationTest` no longer expects immediate `FundRule` allocation when creating income transactions. The two income-path tests now assert no fund balance changes or `fund_movements` rows are created at transaction create time, matching current behavior where allocation happens at month hard-close.

## 2026-05-06 — Bank account balance tracking

- Files touched: `database/migrations/..._add_bank_balance_to_users_table.php`, `database/migrations/..._add_completion_to_closeout_title_savings_table.php`, `app/Models/User.php`, `app/Models/CloseoutTitleSaving.php`, `app/Http/Requests/UpdateBankBalanceRequest.php`, `app/Http/Controllers/BankBalanceController.php`, `app/Http/Controllers/MonthSummaryController.php`, `routes/web.php`, `resources/js/pages/Dashboard.vue`, `resources/js/pages/MonthSummary.vue`
- Behavioral impact: Added opt-in per-user feature to track real bank account balance. Users set an anchor balance from the Dashboard; subsequent transactions are applied in real time as debits/credits. Split expense payers are debited the full fronted amount. After month hard-close, MonthSummary shows title savings records with a "Mark Done" toggle; completion subtracts the amount from the computed bank balance. No existing behavior changed. `GET /month-summary` now always includes a `title_savings` key (empty array when month is not hard-closed or user has no title rules). Four new API routes added. Dashboard shows a new bank balance section to users who opt in; users who do not enable the feature see only a small "Enable" prompt card.

## 2026-05-06 — Month summary adds Title Savings completion UI

- Files touched: `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Month Summary now renders a **Title Savings** section for hard-closed months when `title_savings` is non-empty. Users can mark each row complete (`POST /title-savings/{id}/complete`) or undo completion (`DELETE /title-savings/{id}/complete`) directly from the page, with in-place row updates for `is_completed` / `completed_at`.

## 2026-05-06 — Dashboard adds bank account balance card

- Files touched: `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Dashboard now fetches `/bank-balance` and renders a mobile-first Bank Account card for family users. Users can enable tracking, set current balance (baseline set to today), and disable tracking from the card via `PUT /bank-balance`.

## 2026-05-06 — Month summary adds title savings payload

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /month-summary` now includes `title_savings` for the authenticated user when the selected month is hard-closed. Each row returns `id`, `title`, `amount`, `is_completed`, and `completed_at`. Non-hard-closed months return an empty `title_savings` array.

## 2026-05-06 — Add bank balance tracking API and title-saving completion endpoints

- Files touched: `app/Models/User.php`, `app/Models/CloseoutTitleSaving.php`, `app/Http/Requests/UpdateBankBalanceRequest.php`, `app/Http/Controllers/BankBalanceController.php`, `routes/web.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added authenticated bank balance tracking endpoints (`GET/PUT /bank-balance`) and title-savings completion toggles (`POST/DELETE /title-savings/{id}/complete`). Users can enable/disable bank-balance mode, set a balance baseline date (today when a balance is submitted), and compute a live balance delta from transactions and completed title savings since that date.

## 2026-05-06 — Add bank balance and closeout completion migration columns

- Files touched: `database/migrations/2026_05_06_154936_add_bank_balance_to_users_table.php`, `database/migrations/2026_05_06_154936_add_completion_to_closeout_title_savings_table.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added user-level bank balance tracking fields (`bank_balance_enabled`, `bank_balance`, `bank_balance_set_at`) and closeout title saving completion fields (`is_completed`, `completed_at`). Both migrations were applied successfully via `php artisan migrate`; no runtime errors during migration or formatting.

## 2026-05-06 — Documentation audit and correction

- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Documentation-only. No code changes. Key corrections:
  - **00**: Migration count corrected (25 → 30); feature test list updated to include `AdminUserManagementTest`, `CategoryTest`, and `DebtRepaymentTransactionTest`.
  - **02**: User model relations named correctly (`debtsOwed`, `debtsOwedTo`, `monthSoftCloses`); Transaction model adds `advanceFund()` and `mirrorTransaction()` named relations; FundMovement adds `description` field and all 6 type values (`allocation`, `borrow`, `repayment`, `initial_value`, `closeout_allocation`, `advance_settlement`) plus its relations; Debt model adds `is_pending_closeout` to field list; DebtController adds missing `update()` and `splitDebtSummary()` methods, corrects `destroy()` as hard delete (not soft), corrects `paymentHistory()` to describe role-based filtering, corrects `paymentHistory()` initial_value entry; FundController `showRules()` corrected (no Fund parameter, no FundPolicy); DebtService `payDebt` signature updated with all 7 parameters.
  - **04**: Added 7 missing migrations (5 from 2026-05-03 closeout system, 2 from 2026-05-05 advance fund); fund_movements table adds `description` column and complete `type` enum values.
  - **05**: Route middleware `auth` exception list adds `/debts` and `/month-summary/{yearMonth}`.
  - **06**: Feature numbers 13/14 corrected (Month Summary is 13, Fund rules/closeout is 14).
  - **08**: `PUT /admin/users/{user}` notes updated to reflect optional `password` and `is_admin` fields.

---

## 2026-05-05 — Transactions: repay debt + creditor mirror + closeout exclusions

- Files touched: `database/migrations/2026_05_05_214052_add_mirror_transaction_id_to_transactions_table.php`, `app/Models/Transaction.php`, `app/Http/Requests/StoreTransactionRequest.php`, `app/Services/TransactionService.php`, `app/Services/DebtService.php`, `app/Http/Controllers/TransactionController.php`, `app/Http/Controllers/MonthSummaryController.php`, `resources/js/components/TransactionForm.vue`, `resources/js/components/AppNav.vue`, `resources/js/pages/Transactions.vue`, `resources/js/pages/MonthSummary.vue`, `resources/js/support/debtPaymentLabel.js`, `tests/Feature/DebtRepaymentTransactionTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Debtors may include optional **`debt_id`** when posting an **expense**, creating a categorized payment that **reduces `debts.balance` immediately**, creates the usual creditor **`is_debt_payment` income** when `creditor_id` is set, stores **`mirror_transaction_id`** linking the paired rows, and **blocks split + advance fund** together with this mode. Creditor repayment income stays **outside `MonthCloseoutService` gross income** (`is_debt_payment` exclusion — unchanged principle). **`GET /month-summary`** gains **`debt_repayments`** (`paid` / `received`). **Deletes** routed through **`TransactionService::deleteTransaction`**: reverses mirrored payments (either leg) restoring balance). **Debt repayments cannot be edited** (`updateTransaction` rejects). **Transactions.vue** period income totals omit creditor repayment amounts; creditor rows show a **Repayment** chip and sky-tint amounts. **`debtPaymentLabel.js`** distinguishes pay vs repayment received wording. **`DebtService::payDebt`** now sets **`mirror_transaction_id`** on simple (non-split) in-member creditor payments.

## 2026-05-05 — Categories: income XOR expense (no dual-type)

- Files touched: `database/migrations/2026_05_05_212303_ensure_categories_are_income_xor_expense.php`, `app/Http/Requests/StoreCategoryRequest.php`, `database/factories/CategoryFactory.php`, `resources/js/pages/Categories.vue`, `resources/js/pages/admin/Categories.vue`, `tests/Feature/CategoryTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: A category must be **either** income **or** expense. `StoreCategoryRequest` rejects payloads where both booleans are true or both false. A migration normalizes existing rows (both-false → expense; both-true → expense if split-default/advance fund are set, otherwise income). The family **Categories** page uses radio buttons instead of dual checkboxes; **admin/Categories** uses a `categoryType` radio with the same XOR semantics when posting. `CategoryFactory` no longer creates random dual-type categories.

## 2026-05-05 — Restrict advance fund & split defaults to expense-only

- Files touched: `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/StoreCategoryRequest.php`, `app/Services/TransactionService.php`, `resources/js/components/TransactionForm.vue`, `resources/js/pages/Categories.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Transactions:** Income rows no longer accept `advance_fund_id`, `is_split=true`, or `split_data`; the form request and `TransactionService` coerce those fields off for `type=income`, and the Vue form hides split controls for income. **Categories:** Default advance fund and split-default settings are only available in the UI when the category has **Expense** enabled; saving a category with `is_expense=false` clears `advance_fund_id`, `is_split_default`, and `split_default` server-side. Category split/advance defaults only apply when creating/editing **expense** transactions (category watcher guarded by transaction type). **Tests:** `test_debt_payment_history_returns_one_row_per_inter_family_payment` now accounts for the appended `initial_value` row on `GET /debts/{debt}/payments`.

## 2026-05-05 — Dashboard: Transactions card shows this month’s count

- Files touched: `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The Dashboard **Transactions** stat card now displays the number of viewer-scoped transactions with a `transaction_date` in the **current calendar month**, not the total number of loaded rows. Subtitle text reads **This month · View all**. The page still fetches the full `GET /transactions` list so **Family close progress** (earliest open month) is unchanged.

## 2026-05-05 — Month summary now includes all monthly fund in/out activity

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `resources/js/pages/MonthSummary.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The month summary API now returns `fund_movements` with grouped in/out/net totals and movement rows per visible fund. Matching includes non-rule and rule-driven activity for the selected month (borrow, repayment, initial value, closeout allocation, advance settlement) using transaction date, movement created month, and closeout month tags in movement descriptions. `MonthSummary.vue` now renders a new **Fund In/Out** section so the View page shows fund money moving in or out regardless of whether it came from closeout rules.

## 2026-05-05 — Fix FAB transaction form crash when toggling advance-against-fund

- Files touched: `resources/js/components/AppNav.vue`, `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Fixed a frontend runtime error (`Cannot read properties of undefined (reading 'length')`) in `TransactionForm.toggleAdvanceFund()` when opened from the global FAB. `AppNav.vue` now fetches funds (`GET /funds`) alongside categories and family users, and passes `:funds="funds"` into `TransactionForm`. `TransactionForm.vue` now defaults the `funds` prop to an empty array for defensive safety, preventing crashes if funds are not yet loaded.

## 2026-05-05 — Advance against fund feature + Fund starting balance + Debt initial value history

- Files touched: `database/migrations/2026_05_05_201653_add_advance_fund_id_to_transactions_table.php`, `database/migrations/2026_05_05_201653_add_advance_fund_id_to_categories_table.php`, `app/Models/Transaction.php`, `app/Models/Category.php`, `app/Http/Controllers/FundController.php`, `app/Http/Controllers/DebtController.php`, `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/StoreCategoryRequest.php`, `app/Services/TransactionService.php`, `app/Services/MonthCloseoutService.php`, `resources/js/pages/Funds.vue`, `resources/js/pages/Debts.vue`, `resources/js/components/TransactionForm.vue`, `resources/js/pages/Transactions.vue`, `resources/js/pages/Categories.vue`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`

- Behavioral impact: Added three interconnected features:

  **1. Fund Starting Balance:** When creating a fund via `POST /funds`, an optional `starting_balance` parameter (nullable numeric, min 0) can be provided. If > 0, the fund is created with that balance and a `FundMovement` record of type `'initial_value'` is automatically created to track the initialization in the fund's history. The `Funds.vue` page includes a new optional "Starting Balance" number input when creating a fund.

  **2. Advance Against Fund (Expense Feature):** New `advance_fund_id` field on `transactions` table (nullable FK → `funds.id`, `nullOnDelete`). Expense transactions can be marked as advancing against a fund. The fund balance is NOT affected at transaction creation. During month hard-close, `MonthCloseoutService::applyFundAdvances()` sums all advance transactions per fund per user per month and creates a `FundMovement` of type `'advance_settlement'` that decrements the fund balance. This settlement happens even if the user has no closeout rules or zero gross income.
    - `StoreTransactionRequest` and `StoreCategoryRequest` now validate the optional `advance_fund_id` field
    - `TransactionService` includes `advance_fund_id` in transaction data
    - `TransactionForm.vue` now accepts a `funds` prop and shows an "Advance against fund" toggle (amber, expense-only) with fund selection dropdown
    - `Transactions.vue` fetches `GET /funds` and passes the list to `TransactionForm`

  **3. Category Default Advance Fund:** New `advance_fund_id` field on `categories` table (nullable FK → `funds.id`, `nullOnDelete`). Categories can specify a default advance fund, similar to `split_default`. When a transaction is created with a category that has `advance_fund_id` set, the form pre-populates the advance fund selection. `Categories.vue` includes a new "Default Advance Fund" optional select field when creating/editing a category.

  **4. Debt Initial Value in History:** `DebtController::paymentHistory()` now appends a synthetic `'initial_value'` entry to the payment history array, displayed at the end (oldest chronologically). This entry shows the debt's original amount with type `'initial_value'`, description "Initial Value Set At", and the debt's creation date. The entry has no transaction ID and represents the debt's origin point in its timeline. `Debts.vue` renders `'initial_value'` entries distinctively: blue-tinted card, blue badge, blue amount text, no paid-by or action buttons.

  **5. New FundMovement Types:** Backend now supports movement types `'initial_value'` (positive, green in UI) and `'advance_settlement'` (negative, amber in UI). `Funds.vue` movement history modal displays these with appropriate labels and color coding.

  **6. Month Closeout Restructuring:** `MonthCloseoutService::processUserCloseoutRules()` was restructured so that `applyFundAdvances()` is always called at the end, regardless of whether `grossIncome <= 0`. This allows advance settlement to occur even for users with no income or active rules in that month.

  All endpoints return the new fields in their JSON responses; no breaking changes to existing features.

## 2026-05-05 — Categories.vue: add "Default Advance Fund" field for category defaults

- Files touched: `resources/js/pages/Categories.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **Frontend only.** `Categories.vue` now supports optional `advance_fund_id` field on categories, mirroring the split_default pattern. (1) Added `funds` ref and `fetchFunds()` function that fetches from `GET /funds`, called in onMounted alongside other data loads. (2) Added `advance_fund_id: null` to the form object. (3) New "Default Advance Fund" select field in the create/edit modal, positioned after the split distribution section, shows fund names with scope labels (Family/Personal). (4) When editing a category, `advance_fund_id` is populated from the existing category data. (5) Form reset clears `advance_fund_id` back to null. (6) POST and PUT payloads include `advance_fund_id || null` so transactions in this category can default to advancing against the selected fund.

## 2026-05-05 — Transactions.vue: fetch funds and pass to TransactionForm component

- Files touched: `resources/js/pages/Transactions.vue`
- Behavioral impact: **Frontend only.** `Transactions.vue` now fetches funds from `GET /funds` alongside categories and family users. Added `funds` ref to reactive state, integrated `get('/funds')` into the existing `fetchData()` Promise.all() block, and passed `:funds="funds"` prop to the `TransactionForm` component in the edit modal. This enables TransactionForm to render the "Advance against fund" toggle and fund selection dropdown for expense transactions (required prop for the newly added fund-advance feature).

## 2026-05-05 — TransactionForm: add "Advance against fund" toggle with fund selection

- Files touched: `resources/js/components/TransactionForm.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **Frontend only.** TransactionForm component now supports marking expense transactions as advancing against a specific fund (settled at month close, not immediately affecting fund balance). (1) New `funds` prop (Array, required) accepts list of available funds. (2) Form reactive object now includes `advance_fund_id: null` field. (3) New toggle "Advance against fund" appears after the "Split between family members" toggle, only when `form.type === 'expense'`, using amber color scheme (matches Split toggle's blue pattern). (4) When enabled, toggle shows a fund selection dropdown with fund names and scope labels (Family or Personal). (5) New watcher clears `advance_fund_id` when type changes to 'income' so advance is only available for expenses. (6) Category watcher auto-populates `advance_fund_id` when selected category has `advance_fund_id` set. (7) Edit mode loads and preserves existing `advance_fund_id` from transaction. (8) Submit payload includes `advance_fund_id` only for expense-type transactions (null for income). (9) New `toggleAdvanceFund()` function handles toggle clicks: enables with first fund selected, disables sets to null.

## 2026-05-05 — Debts payment history: render initial_value entries distinctively in modal

- Files touched: `resources/js/pages/Debts.vue`
- Behavioral impact: **Frontend only.** The payment history modal now conditionally renders payment entries based on their `type`. For entries with `type === 'initial_value'` (appended by the backend `GET /debts/{id}/payments` endpoint to show the debt's origin): (1) the entry uses a blue-tinted card background (`bg-blue-900/20`) with blue border (`border-blue-700/50`) instead of the standard gray; (2) displays a blue badge label "Initial Value Set At" instead of the regular payment description; (3) shows the amount in blue text (`text-blue-400`) without a +/- sign prefix (unlike regular income/expense entries); (4) displays the transaction date; (5) does **not** show the `paid_by_user` line or any action buttons. Regular payment entries (income/expense) continue to display as before with their normal colors and action affordances.

## 2026-05-05 — Funds: support starting balance; fund movement labels for initial_value and advance_settlement

- Files touched: `resources/js/pages/Funds.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **Frontend only.** (1) New Fund form now includes optional "Starting Balance" number input (currency field with $ prefix). When creating a fund, `starting_balance` is sent to the backend (defaults to 0 if not provided). Form input is reset to `null` after successful creation. (2) `movementTypeLabel()` function now recognizes two new movement types: `initial_value` (displays as "Initial Value Set At") and `advance_settlement` (displays as "Advance Settlement"). (3) Fund History modal badge color logic updated: green for positive movements (allocation, closeout_allocation, repayment, initial_value); amber for negative/outbound (borrow, advance_settlement). (4) Fund History amount display logic updated: green + prefix for positive movements, amber - prefix for negative (borrow and advance_settlement now both show as negative amber amounts).

## 2026-05-05 — Month closeout: settle advance-against-fund expenses

- Files touched: `app/Services/MonthCloseoutService.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: During month hard-close, after all user closeout allocation rules execute, a new `applyFundAdvances()` step runs for each user. This method finds all expense-type transactions with `advance_fund_id` set (non-null) in that month, sums them by fund, and deducts the total from each fund's balance. A `FundMovement` of type `'advance_settlement'` is created for each fund to track the settlement. This allows advance expense transactions to automatically settle against their linked funds at closeout, potentially causing fund balances to go negative. The `processUserCloseoutRules()` method was refactored to only skip rules processing when `grossIncome <= 0`, but always calls `applyFundAdvances()` regardless of income.

## 2026-05-05 — Thread advance_fund_id through validation and TransactionService

- Files touched: `app/Http/Requests/StoreTransactionRequest.php`, `app/Http/Requests/StoreCategoryRequest.php`, `app/Services/TransactionService.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added optional `advance_fund_id` field (nullable, must exist in funds table) to both `StoreTransactionRequest` and `StoreCategoryRequest` validation rules with appropriate error messages. `TransactionService::createTransaction()` and `updateTransaction()` now include `advance_fund_id` in transaction data when creating/updating transactions. This allows transactions and categories to optionally track an associated advance fund, enabling future application logic to use this relationship.

## 2026-05-05 — Debt payment history now shows initial value as oldest event

- Files touched: `app/Http/Controllers/DebtController.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `DebtController::paymentHistory()` now appends a synthetic `'initial_value'` entry to the payment history collection. This entry appears at the end of the ordered payments (making it the oldest event chronologically) and displays the debt's original amount with description "Initial Value Set At" and the debt's creation date. The entry has no transaction ID (`id: null`), represents the debt's origin point, and helps the frontend render a complete timeline of a debt from creation through all payments.

## 2026-05-05 — Allow optional starting balance when creating a fund

- Files touched: `app/Http/Controllers/FundController.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `FundController::store()` now accepts optional `starting_balance` parameter (nullable numeric, min 0). When provided and > 0, the fund is created with that balance and a `FundMovement` record of type `'initial_value'` is automatically created to track the initial value in the fund's movement history. The endpoint returns the fund with eager-loaded `movements.user` relationship so the initial movement is visible in the response.

## 2026-05-05 — Add advance_fund_id foreign key to transactions and categories

- Files touched: `database/migrations/2026_05_05_201653_add_advance_fund_id_to_transactions_table.php`, `database/migrations/2026_05_05_201653_add_advance_fund_id_to_categories_table.php`, `app/Models/Transaction.php`, `app/Models/Category.php`
- Behavioral impact: Added optional `advance_fund_id` foreign key to `transactions` and `categories` tables, both referencing `funds.id` with `nullOnDelete()`. Updated `Transaction` model with new `advance_fund_id` fillable field, cast to integer, and new `advanceFund()` BelongsTo relationship. Updated `Category` model with new `advance_fund_id` fillable field and integer cast. Two migrations created and executed successfully. No user-facing feature yet — establishes schema foundation for future advance fund tracking.

## 2026-05-05 — Admin user edit can now update password

- Files touched: `resources/js/pages/admin/Users.vue`, `app/Http/Controllers/AdminController.php`, `tests/Feature/AdminUserManagementTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Admins can set a new password when editing a user from the Users page. The password field is optional in the edit form (blank keeps the current password); when provided, backend validation enforces minimum length and stores a hashed value.

## 2026-05-05 — Seeder now creates one admin user + family without factories

- Files touched: `database/seeders/DatabaseSeeder.php`, `docs/ai/00-repo-overview.md`, `docs/ai/04-database.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Removed factory/fake-based seeding from `DatabaseSeeder` and replaced it with deterministic records (`Household` family and `admin@example.com` user). Seeder is now compatible with production deployments that install Composer dependencies with `--no-dev`.

## 2026-05-05 — Railway 502 fix: explicit FrankenPHP Caddy config

- Files touched: `Caddyfile`, `Dockerfile`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Added project-level Caddy config for FrankenPHP to bind to Railway port (`:{$PORT:8080}`) and serve Laravel from `/app/public`. Docker runtime now uses `/app/Caddyfile` and exposes `8080`, aligning container HTTP behavior with Railway ingress to prevent 502 responses.

## 2026-05-05 — PHPUnit DB config now environment-driven

- Files touched: `phpunit.xml`, `docs/ai/01-architecture.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Removed hardcoded DB_* entries from `phpunit.xml`; PHPUnit now uses DB settings provided by runtime environment (typically `.env.testing`), reducing credential drift between local and deployed environments.

## 2026-05-05 — Enforce MySQL-only defaults

- Files touched: `config/database.php`, `config/queue.php`, `phpunit.xml`, `composer.json`, `database/.gitignore`, `database/migrations/2026_05_03_160512_update_fund_rules_for_closeout_system.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/04-database.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Application and queue DB fallbacks now default to MySQL, PHPUnit defaults were switched to MySQL test settings, and legacy file-database bootstrap/config references were removed from project scripts/docs to prevent accidental use of the wrong driver in non-explicit environments.

## 2026-05-04 — Documentation audit and update

- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Documentation-only. No code changes. Key corrections:
  - **00**: Controller count updated (8 + base), model count (12), page count (9 user + 3 admin), added `MonthCloseoutService` to services list, migration count corrected (25), added `debtPaymentLabel.js` and all feature-test files to structure listing.
  - **02**: Added `debt_id`, `paid_by_user_id`, `is_closeout_initiated` to Transaction model fields; added `paidByUser` and `debt` relationships; added `contributions` to Debt model; added `DashboardController`, `MonthCloseoutController`, and `MonthSummaryController` sections.
  - **03**: Added `/closeout-rules` route to the router table; added `debtPaymentLabel.js` to Support utilities section.
  - **04**: Added `is_admin` column to `users` table; corrected `role` values (no more `admin`); added `destination_type`, `destination_id`, `destination_title` to `fund_rules`; added `debt_id`, `paid_by_user_id`, `is_closeout_initiated` to `transactions`; added `contributions` to `debts`; added 5 missing migrations.
  - **05**: Removed `admin` role from roles table; updated `is_admin` computed attribute to reflect boolean column (not `role === 'admin'`); corrected Gates table annotation.
  - **06**: Added feature 14 (Month Summary page + `GET /month-summary` endpoint).
  - **07**: Updated Workflow 2 to document optional split payment fields in `PayDebtRequest`.
  - **08**: Fixed `POST /closeout/status` (was incorrectly documented as `GET`); added `/debts` and `/month-summary/{yearMonth}` to public SPA shell routes; added `PUT /debts/{debt}`; added `GET /month-summary` endpoint section; updated `PayDebtRequest` body with `split_with_user_id` and `split_percentage` fields; fixed Month Closeout table formatting.

## 2026-05-04 — Fund movement history: show who made each change

- Files touched: `app/Http/Controllers/FundController.php`, `resources/js/pages/Funds.vue`, `tests/Feature/FundIndexTest.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /funds` eager-loads `movements.user`. The Funds page History modal lists each movement with a **By {name}** line using `fund_movements.user_id` (borrow, repayment, allocations, closeout allocations). When the movement’s `user_id` matches the signed-in user, the label reads **By You** instead of their display name.

## 2026-05-04 — `GET /funds`: family fund no longer listed twice for creator

- Files touched: `app/Http/Controllers/FundController.php`, `tests/Feature/FundIndexTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Family funds are stored with both `user_id` (creator) and `family_id`. The index previously loaded all `$user->funds()` plus all family funds by `family_id`, so the creator saw the same fund twice. Personal branch now uses `whereNull('family_id')` so each fund appears once on the Funds page.

## 2026-05-04 — Debt history: clickable closeout rows navigate to transactions for that month

- Files touched: `resources/js/pages/Debts.vue`
- Behavioral impact: Closeout contribution rows in the debt payment history modal are now clickable. Clicking a "May 2026 Closeout" row navigates to `/transactions?month=2026-05` to show the transactions for that month. Added `useRouter` import and `navigateToMonthSummary()` function that formats year/month into a query parameter. Added hover styling (lighter background, darker border) to closeout rows with `cursor-pointer` to indicate they're interactive. This allows users to quickly jump to the transaction list for the month during which closeout contributions were applied.

## 2026-05-04 — Debt card: creditors now see debtor's name, not their own

- Files touched: `resources/js/pages/Debts.vue`
- Behavioral impact: Fixed the personal debt card display so the prominent name field shows the correct counterparty. When the authenticated user is the **debtor**: displays who they owe (creditor name or external creditor_name). When the user is the **creditor**: displays who owes them (the debtor's name). Previously, creditors always saw their own name in this field (confusing even though the label "X owes you" was correct). The name field now always shows the **other person** in the debt relationship, making the card's visual hierarchy consistent and intuitive.

## 2026-05-04 — Payment history modal: income/expense type-aware display

- Files touched: `resources/js/pages/Debts.vue`
- Behavioral impact: The payment history modal (Debts.vue) now displays payment transactions contextually based on their type. **Income payments** (received by the creditor) show with a **green** amount, a **+** sign, and "**From:**" label. **Expense payments** (paid by the debtor) show with a **red** amount, a **-** sign, and "**Paid by:**" label. This provides visual and semantic clarity for creditors viewing income they received vs. debtors/managers viewing expenses paid.

## 2026-05-04 — Fix debt payment history: creditor now sees their own income transactions

- Files touched: `app/Http/Controllers/DebtController.php`, `tests/Feature/TransactionTest.php`
- Behavioral impact: When a debt payment is made between family members, two transaction rows are created: an expense for the payer and an income for the creditor. Previously, `paymentHistory()` returned expense rows for both viewers (using a complex `whereNot` subquery to hide the creditor's income). Now, the method uses role-aware filtering: if the viewer is the debt creditor, they see income rows with their user_id; otherwise (debtor or family manager), they see expense rows. This is simpler, more correct, and gives each viewer the appropriate transaction type for their role. The unused `Builder` import was removed from the controller.

## 2026-05-04 — Debt payment history: one list row per inter-family pay (`GET /debts/{debt}/payments`)

- Files touched: `app/Http/Controllers/DebtController.php`, `tests/Feature/TransactionTest.php`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `DebtService::payDebt` writes two `transactions` with the same `debt_id` (debtor **expense** + creditor **income**). `paymentHistory` previously returned both, so the Debts History modal showed two “payments.” The index query now drops the mirror **income** row when a paired **expense** exists (matched on `debt_id`, `transaction_date`, `amount`, `paid_by_user_id`, and `created_at`) and the debt has `creditor_id` set. Closeout / external-creditor flows unchanged (no paired mirror or no member creditor).

## 2026-05-04 — `GET /transactions`: avoid duplicate rows for split inter-family debt payments

- Files touched: `app/Http/Controllers/TransactionController.php`, `database/migrations/2026_05_04_211754_repair_missing_april_2026_split_debt.php`, `tests/Feature/TransactionTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `DebtService::payDebt` creates a payer **expense** (optionally with splits) plus creditor **income** for the same `debt_id`. If the payer splits that expense with the **creditor**, the creditor matched both the expense (via splits) and the income (via `user_id`), so the payment appeared twice. `TransactionController::index` now excludes that mirrored expense when the viewer is the debt’s `creditor_id` and is only on the row via splits. Repair migration `repair_missing_april_2026_split_debt` skips when family `id=1` or users `id` 1/2 are absent (fixes PHPUnit empty DB FK failures).

## 2026-05-04 — Data repair: missing April 2026 inter-family split debt (transaction 8 gap)

- Files touched: `database/migrations/2026_05_04_211754_repair_missing_april_2026_split_debt.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: One-time migration inserts a confirmed `debts` row (family 1, debtor 2, creditor 1, amount/balance 28.00, `contributions` for April 2026) when no matching row exists; `down()` is a no-op. No application code changes. Migration no-ops when `families.id=1` or `users.id` 1/2 are missing so automated test databases without that seed data do not hit FK errors.

## 2026-05-04 — Debts.vue: fix `onMounted` redeclaration (Vite compile error)

- Files touched: `resources/js/pages/Debts.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Corrected `const onMounted(() => { ... })` to `onMounted(() => { ... })` so the imported Vue lifecycle hook is used instead of declaring a const with the same name as the import (which caused `[vue/compiler-sfc] Identifier 'onMounted' has already been declared`).

## 2026-05-04 — Fix three bugs in Debts feature for inter-family debts

- Files touched: `resources/js/pages/Debts.vue`, `app/Models/Debt.php`, `app/Http/Controllers/DebtController.php`, `app/Services/MonthCloseoutService.php`, `database/migrations/2026_05_04_205520_add_contributions_to_debts_table.php`
- Behavioral impact:
  - **Bug 1 (Pay button hidden):** Replaced async `fetchAuthUser()` call to `GET /user` with synchronous `useAuth()` composable that reads from `localStorage`. Now `authUser.id` is available immediately on render, fixing Pay button visibility on initial load.
  - **Bug 2 (History empty for closeout debts):** Added `contributions` JSON array column to `debts` table to track which month closeouts contributed to debt balance. Updated `consolidatePendingSplitDebts()` to record `[month, year, amount]` tuples for each closeout addition. Updated history modal to display both contributions (amber "Closeout Additions" section) and manual payments (red "Payments" section) separately with full transaction audit trail.
  - **Bug 3 (History modal broken from creditor):** Fixed `DebtController::index` to eager-load both `creditor` and `debtor` relations on all personal debt queries (was only loading one relation per query, causing null references when creditor opened history).

## 2026-05-04 — Orphan pending split debts: consolidate on hard-close; cascade FK; data repair

- Files touched: `app/Services/MonthCloseoutService.php`, `database/migrations/2026_05_04_204012_fix_debts_transaction_id_cascade_and_repair_orphans.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/04-database.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Pending split debts with `transaction_id` null (previously excluded by `whereHas('transaction')`) are included in `consolidatePendingSplitDebts` on the next applicable hard-close, alongside pending rows tied to transactions in that month. Migration sets `is_pending_closeout=false` for any remaining pending rows with null `transaction_id`, and changes `debts.transaction_id` from `nullOnDelete` to `cascadeOnDelete` so deleting a split transaction removes linked split-debt rows instead of orphaning them. Feature test covers hard-close consolidation for a null-`transaction_id` pending debt.

## 2026-05-04 — Fix 500 on GET /funds when merging personal + family fund rows

- Files touched: `app/Http/Controllers/FundController.php`, `tests/Feature/FundIndexTest.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `FundController::index` mapped funds to plain arrays but left the result as an `Illuminate\Database\Eloquent\Collection`, whose `merge()` implementation expects models and called `getKey()` on array rows when a family member loaded another user’s family fund. Mapped collections are converted with `toBase()` before `merge()`, so the JSON index succeeds for all family members.

## 2026-05-04 — Dashboard: remove duplicate split balance card; split details include debt for payment labels

- Files touched: `resources/js/pages/Dashboard.vue`, `app/Http/Controllers/DebtController.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Removed the **Split Balance This Month** card (duplicate of per-counterpart split totals). Under **This Month's Split Expenses**, the footnote now states that View Details shows **Debt Payment: …** with the paid debt name when applicable. `splitDebtSummary` eager-loads `transaction.debt` (+ `creditor`, `debtor`, `fund`) so the bottom sheet can render the same debt payment labels as the main transaction list.

## 2026-05-04 — Debt payment list label shows payee / counterparty (`Debt Payment: …`)

- Files touched: `app/Http/Controllers/TransactionController.php`, `app/Services/DebtService.php`, `resources/js/support/debtPaymentLabel.js`, `resources/js/pages/Transactions.vue`, `resources/js/pages/Dashboard.vue`, `tests/Feature/TransactionTest.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /transactions` (and create/update transaction JSON) now eager-loads `debt` with `creditor`, `debtor`, and `fund`. Manual `POST /debts/pay` creditor **income** rows now set `debt_id` like the debtor expense. The Transactions list and related UI use **`Debt Payment: {name}`** where the name is the payment destination for expenses (external creditor name, member creditor, or fund) and the **debtor** for creditor-side income. Fallback remains description prefix or plain **Debt Payment** if the debt payload is absent.

## 2026-05-04 — Manual debt payments show “Debt Payment” instead of Uncategorized

- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `getTransactionCategoryLabel()` now treats any row with `is_debt_payment` as a debt line: **Debt Payment** unless the description uses the closeout prefix `Debt Payment: {name}` (then **💳 Debt Payment: {name}**). Dashboard split-detail modal uses the same logic via `splitTransactionCategoryLabel()`. Manual pay-debt rows (e.g. default “Debt payment” / “Debt received” descriptions) no longer fall through to **Uncategorized**.

## 2026-05-04 — Use contextual date for closeout-created debt payments

- Files touched: `app/Services/MonthCloseoutService.php`, `tests/Feature/MonthCloseoutTransactionDateTest.php`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Debt-payment transactions generated by closeout rules now use today's date when the closeout month is the current month, and use the closed month's last day when hard-closing a non-current month. Added feature tests covering both date paths.

## 2026-05-04 — Include family debts in Dashboard debt count

- Files touched: `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The Dashboard debt stat card now counts all debt groups returned by `GET /debts`: personal `owed`, personal `owing`, and `family_debts`. Family-shared debts now contribute to the displayed debt total.

## 2026-05-04 — Persist Transactions month filter in URL query

- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transactions page month selection now syncs with `?month=YYYY-MM`. Refreshing the page, navigating away and using browser back/forward, or opening a copied URL keeps the selected month instead of resetting to the current month. Invalid or missing month query values fall back to the current month and normalize the URL.

## 2026-05-04 — Exclude debt-payment rows from Transactions list

- Files touched: `app/Http/Controllers/TransactionController.php`, `tests/Feature/TransactionTest.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `GET /transactions` now filters out rows where `is_debt_payment=true`. Debt payments still exist in the database and remain visible in debt payment history, but they no longer appear on the Transactions page or inflate transaction list totals. Added test coverage to ensure debt-payment transactions are excluded from the index response.

## 2026-05-04 — Fix debt payment history serialization error

- Files touched: `app/Http/Controllers/DebtController.php`
- Behavioral impact: **Fixed 500 error when viewing debt payment history.** The `paymentHistory()` endpoint was experiencing a serialization error when eager-loading the `paidByUser` relationship due to circular references in the Eloquent model serialization. Changed the implementation to explicitly map transaction data into arrays before JSON encoding, including only necessary fields and a minimal user object (id, name). This avoids circular reference issues while maintaining all required information for the UI display.

## 2026-05-04 — Track debt payment source and payer in payment history

- Files touched: `database/migrations/2026_05_04_183714_add_payment_details_to_transactions_table.php`, `app/Models/Transaction.php`, `app/Services/DebtService.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/DebtController.php`, `resources/js/pages/Debts.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Enhanced debt history to show who made the payment and whether it was initiated from a month closeout.** Added two new fields to the `transactions` table:
  - `paid_by_user_id`: tracks which user made the debt payment (for multi-user families)
  - `is_closeout_initiated`: boolean flag indicating if the payment was triggered by a month closeout rule
  - When `DebtService::payDebt` is called, both fields are populated on the generated expense and income transactions
  - When `MonthCloseoutService::allocateToDebt` processes a debt payment during closeout, `is_closeout_initiated` is set to `true`
  - `DebtController::paymentHistory` now eagerly loads the `paidByUser` relationship and includes both new fields in the response
  - **Debts.vue Payment History modal** now displays:
    - Payment date
    - Amount
    - **Who made the payment** (e.g., "Paid by: Alice")
    - **Payment source badge** (purple "Closeout" badge if `is_closeout_initiated=true`, otherwise no badge for manual payments)
  - Mobile-friendly layout with improved spacing and visual hierarchy

## 2026-05-04 — Fix shared family debt allocation during month closeout

- Files touched: `app/Services/MonthCloseoutService.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Fixed bug where only the head of household's debt payment was applied during month closeout when multiple family members had rules contributing to the same shared debt.** Changed `allocateToDebt()` to check `family_id` instead of `debtor_id`, allowing any family member to contribute to paying down family debts through their closeout rules. Now when multiple users have allocation rules targeting the same debt:
  - Both users' allocations execute correctly
  - Each user generates their own expense transaction for their payment
  - The debt balance decreases by the total of all contributions
  - This aligns with the principle that family debts are shared resources that family members can collectively pay down during closeout

## 2026-05-04 — Create MonthSummary.vue page component

- Files touched: `resources/js/pages/MonthSummary.vue`, `resources/js/router/index.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **New month summary page at `/month-summary/:yearMonth` displays comprehensive financial overview.** The page shows:
  - Sticky header with back button, month label, and close status lock icon (amber for hard-closed, blue for all soft-closed, gray for open)
  - Spending by Category section: lists all transactions grouped by category, expenses in red, income in green
  - Family Balances section: shows inter-member debts from split transactions (visible only if balances exist)
  - Projected Closeout / Closeout Results section: displays basis (gross income, expenses, remaining) and preview of fund allocation rules with projected amounts
  - All data is read-only; includes loading, error, and empty states
  - Route params: `yearMonth` format (e.g., "2026-05") is split into year and month integers and passed to `GET /month-summary?year={year}&month={month}` API call
  - Mobile-first design with dark theme (gray-900 background, gray-800 cards)

## 2026-05-04 — Create MonthSummaryController for read-only month overview API

- Files touched: `app/Http/Controllers/MonthSummaryController.php`, `routes/web.php`, `docs/ai/01-architecture.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **New `GET /month-summary` endpoint provides monthly financial summary for authenticated users in a family.** Accepts `year` and `month` query parameters. Returns a comprehensive JSON response including:
  - Close status (soft/hard close records)
  - Category totals (expenses grouped by category with transaction counts)
  - Member balances (inter-member debt from split transactions)
  - Rule preview (dry-run of closeout rule allocations with projected amounts)
  All operations are read-only; no database writes occur. Requires user authentication and family membership (returns 403 if not in a family).

## 2026-05-04 — Scope `GET /transactions` to the signed-in user (own + split participation)

- Files touched: `app/Http/Controllers/TransactionController.php`, `tests/Feature/TransactionTest.php`, `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **`TransactionController::index` no longer returns every row in the family.** It returns transactions where `user_id` is the current user **or** the user has a `TransactionSplit` on that transaction. Other members’ non-split transactions are omitted. **`Dashboard.vue` uses the same endpoint**, so transaction count and “earliest open month” for closeout are derived from this scoped list only.

## 2026-05-04 — Fix bottom nav missing until refresh after login

- Files touched: `resources/js/composables/useAuth.js`, `resources/js/AppShell.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **`useAuth().user` is now one shared module-level ref**, initialized from `localStorage` when the composable module loads. `AppShell.vue` uses `useAuth()` instead of a separate `user` ref that only synced on mount. After sign-in, `login()` / `fetchUser()` update that same ref, so `AppNav` wraps the app immediately without requiring a manual refresh.

## 2026-05-04 — Restructure bottom navigation bar: 4 primary links + user menu sheet

- Files touched: `resources/js/components/AppNav.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **Bottom navigation simplified from 6 links to 4 primary links plus Account button.** Previously showed Dashboard, Transactions, Funds, Closeout Rules, Debts, and Categories as nav items, plus a user strip (name + admin dropdown + logout). Now:
  - Bottom nav displays only: Dashboard, Transactions, Funds, Debts, Account (icon button)
  - Removed from bottom nav: Closeout Rules, Categories, user strip
  - Account button (user icon) opens a bottom-sheet menu containing: Categories, Closeout Rules, My Family (if applicable), Admin: Users (if admin), Admin: Families (if admin), Logout
  - Menu header shows "Signed in as" + user name
  - Menu styled as mobile-first bottom sheet with backdrop, rounded top, smooth transitions
  - Logout now closes the menu after triggering
  - Script cleaned up: removed `showAdminMenu` ref, added `showUserMenu` ref
  - Mobile-first design: all nav buttons use same height/spacing; Account menu is fully accessible on small screens

## 2026-05-04 — Remove "Add Rule" functionality from Funds page

- Files touched: `resources/js/pages/Funds.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **"Add Rule" button and modal removed from Funds page.** Users can no longer create new allocation rules via the UI. All "Add Rule" template code (button and modal), script items (`showAddRuleModal`, `newRule` ref, `openAddRuleModal` function, `addRule` async function) have been removed. "Edit Rule" functionality remains fully intact. The action button row now shows only "Borrow" and "History" buttons.

## 2026-05-04 — Add fund movement history modal

- Files touched: `resources/js/pages/Funds.vue`, `docs/ai/03-frontend-vue.md`
- Behavioral impact: **Fund history modal is now accessible from expanded fund card.** Users can click a new "History" button (gray) in the Fund Actions area to view a bottom-sheet modal displaying all movements for that fund. The modal shows:
  - Fund name and "Movement History" subtitle
  - Current balance display (blue highlighted)
  - Sorted list of movements (newest first) with type badges (green for allocation/repayment, amber for borrow), optional description, date, and signed amount
  - Empty state message if no movements exist
  - Follows existing modal transition/styling patterns

## 2026-05-04 — Enable debt payment history tracking

- Files touched: `database/migrations/2026_05_04_164628_add_debt_id_to_transactions_table.php`, `app/Models/Transaction.php`, `app/Services/DebtService.php`, `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/DebtController.php`, `routes/web.php`
- Behavioral impact: **Debt payments are now linked to their originating debt.** Previously, payment transactions created via `DebtService::payDebt()` and `MonthCloseoutService::allocateToDebt()` were standalone expense records with no connection to the debt record. Now:
  - New nullable foreign key `transactions.debt_id` references `debts.id` with `nullOnDelete()`
  - `Transaction` model includes `debt_id` in fillable array and new `debt()` BelongsTo relationship
  - `DebtService::payDebt()` sets `debt_id => $debt->id` when creating the expense transaction
  - `MonthCloseoutService::allocateToDebt()` sets `debt_id => $debt->id` when creating closeout allocation expense
  - New endpoint `GET /debts/{debt}/payments` returns all transactions linked to a specific debt, ordered by `transaction_date` (desc) then `created_at` (desc), returning fields: id, amount, description, transaction_date, type, created_at
  - Authorization: user must be debtor, creditor, or family manager to view payment history
  - Enables frontend UI to display full payment history for a debt without parsing transaction descriptions or scanning all transactions

## 2026-05-04 — Document mobile-first UI as default for agents

- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`, `.cursor/rules/001-project-overview.mdc`, `.cursor/rules/003-vue-frontend.mdc`, `AGENTS.md`, `CLAUDE.md`
- Behavioral impact: **No runtime change.** AI-facing docs and Cursor rules now state that the app is **mainly used on mobile** and that UI work should be **mobile-first** (narrow viewports, touch, Tailwind defaults). Agents are pointed to `docs/ai/03-frontend-vue.md` for concrete guidance.

## 2026-05-04 — Simplify Debts page layout: remove separators, use family icon only

- Files touched: `resources/js/pages/Debts.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Debts page now has a unified list with no section dividers.** Previously, personal and family debts were in separate sections with headers ("Personal Debts", "Family Debts"), a divider line, and a description "(shared with your family)". Now:
  - All debts (personal and family) are displayed in a **single continuous list** without separators
  - **Family debts are distinguished only by the 👥 icon** in the top-right corner (purple badge with family icon)
  - Section titles "Personal Debts" and "Family Debts" removed
  - Border separator line removed
  - Description "(shared with your family)" removed
  - Cleaner, more streamlined UI while maintaining visual distinction via the family icon
  - All debt information, amounts, and action buttons remain unchanged

## 2026-05-04 — Debt payment transactions now display creditor name instead of "Uncategorized"

- Files touched: `app/Services/MonthCloseoutService.php`, `resources/js/pages/Transactions.vue`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Debt payment transactions created during month closeout now display clearly.** Previously, when a closeout rule paid down a debt (e.g., $200 to a debt), the resulting expense transaction appeared as "Uncategorized" on the Transactions page. Now:
  - `MonthCloseoutService::allocateToDebt()` sets transaction description to format `"Debt Payment: {creditor_name}"` (e.g., "Debt Payment: John Smith")
  - New helper function `getTransactionCategoryLabel()` in Transactions.vue detects debt payments via `is_debt_payment` flag and `description` prefix
  - Debt payment transactions display with a **💳 prefix** and the creditor name (e.g., "💳 Debt Payment: John Smith") instead of blank category
  - Example: Income $1000, close month → Debt rule creates expense "Debt Payment: John Smith" → Displays as "💳 Debt Payment: John Smith" on transaction list
  - Category icon is suppressed for debt payments (only creditor name shown)

## 2026-05-04 — Fix: Month closeout allocation shortfall when debt rules don't fully allocate

- Files touched: `app/Services/MonthCloseoutService.php`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: **Bug Fix: Rules now correctly allocate remaining pool to subsequent rules.** When a fixed-amount debt allocation rule (e.g., "pay $500 toward debt") is applied during month hard-close but the debt only has a $200 balance (so only $200 is actually paid), the system was incorrectly treating the full $500 as "spent", leaving less money for subsequent "remaining" base rules (e.g., "10% of remaining to fund"). Now:
  - **Each allocation function returns the actual amount allocated** (not the attempted amount), distinguishing between requested vs. actual.
  - **`$grossRemaining` and `$remainingPool` are decremented by actual allocations**, not requested allocations.
  - **Subsequent rules see the correct available balance**, so if debt allocation only partially succeeded, the next rule gets the full unspent balance.
  - Example scenario now works: Income $1000, Debt rule $500 (but debt balance is $200), Fund rule 10% of remaining → Debt gets $200, Fund correctly gets 10% of $800 = $80 (was getting nothing).
  - Technical change: `applyRuleAllocation()`, `allocateToFund()`, `allocateToDebt()`, `allocateToTitle()` now return `float` (actual allocated amount) instead of `void`; allocation loops updated to use returned values for pool decrement.

## 2026-05-04 — Improve Closeout Rules debt selection and allocation UX

- Files touched: `resources/js/pages/CloseoutRules.vue`, `resources/js/pages/Funds.vue`
- Behavioral impact: (1) **Closeout Rules debt selector now shows better debt labels**: if description exists, use it; otherwise show family debt labels (`Family Debt: Debtor → Creditor`), or external debt labels (`Debt to X`), or member debt labels; fall back to `Debt #ID` only if all else fails. (2) **All debt types now appear in selector**: personal debts where user is owed, personal debts where user owes, and family-shared debts (previously only showed "owed" debts). (3) **Fixed amount allocations no longer show "Applied To" field**: the `allocation_base` select (Gross Income, Remaining) now only displays when `allocation_type === 'percentage'`. When fixed amount is selected, the field is hidden (no "applied to" concept for fixed amounts). Applied in both CloseoutRules and Funds rule modals (Add Rule and Edit Rule).




## 2026-05-04 — Separate admin role from family roles system
- Files touched: `database/migrations/2026_05_04_013436_add_is_admin_to_users_table.php`, `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/AdminController.php`, `resources/js/pages/admin/Users.vue`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: (1) **User roles now: `member` | `head_of_household` only** — no more `admin` role. (2) **New `is_admin` boolean column** on `users` table (default false); existing `admin` role users migrated to `head_of_household` + `is_admin=true`. (3) `User.isAdmin` accessor now reads the DB column instead of checking `role === 'admin'`. (4) `User.canManageFamily` accessor checks `role === 'head_of_household' OR is_admin`. (5) Gate `admin` now checks `user->is_admin` (boolean). Gate `manage_family` checks `role === 'head_of_household' OR is_admin`. (6) `AdminController::createUser` and `::updateUser` validation now only allow `member` and `head_of_household` roles; added `is_admin` boolean validation and handling. (7) Vue component `resources/js/pages/admin/Users.vue` now shows **separate role select** (member/head_of_household) and **separate admin checkbox** with clear label "System Admin — Can manage all users and families"; user display badges show role and admin status separately. (8) API responses continue to include `is_admin` appended attribute for frontend.

## 2026-05-04 — Auto-hard-close for single-member families on soft close
- Files touched: `app/Services/MonthCloseoutService.php`, `app/Http/Controllers/MonthCloseoutController.php`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: (1) `MonthCloseoutService::softClose()` now returns `array{soft_close: MonthSoftClose, hard_close: MonthHardClose|null}` instead of `MonthSoftClose`. (2) When a family has only one member, `softClose()` automatically triggers `hardClose()` immediately (no one else to wait for). (3) `MonthCloseoutController::softClose()` handles the array return and includes `hard_close` and `auto_hard_closed=true` in the response JSON when auto-hard-close occurs. (4) API route `POST /closeout/soft-close` now returns `{message, data (soft_close), hard_close?, auto_hard_closed?}` instead of just `{message, data (soft_close)}`. (5) Single-member families see their month as fully closed (hard-close) immediately after clicking "Close Out", skipping the multi-member approval workflow.

## 2026-05-04 — Debt system overhaul: Three debt types (personal/external, in-family, family-shared)
- Files touched: `database/migrations/2026_05_04_010914_add_debt_scope_fields_to_debts_table.php`, `app/Models/Debt.php`, `app/Http/Controllers/DebtController.php`, `app/Services/DebtService.php`, `routes/web.php`, `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: (1) New migration adds `is_family_debt` (bool, default false) and `creditor_name` (varchar nullable) to `debts` table. (2) `DebtController::store` now supports three debt types: **personal to external** (`creditor_name` provided, no `creditor_id`), **in-family** (`creditor_id` = different family member, `is_interfamily=true`), and **family-shared** (`is_family_debt=true`, visible to all family members). Auth user is always the debtor. (3) `DebtController::index` now returns `{owed, owing, family_debts}` with `family_debts` showing debts visible to all. (4) New `DebtController::destroy` route allows debtor or family manager to delete debts. (5) `DebtService::payDebt` updated to allow any family member to pay family debts, vs. only debtor for personal debts. (6) Routes: added `DELETE /debts/{debt}` route, added `Route::view('/debts', 'app')` for SPA shell.

## 2026-05-03 — Closeout rules PUT/POST: fix 500 (`Request::validated` on plain Request)
- Files touched: `app/Http/Controllers/FundController.php`, `database/migrations/2026_05_03_160512_update_fund_rules_for_closeout_system.php`, `tests/Feature/CloseoutRulesApiTest.php`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: `storeRule` / `updateRule` now use the array returned by `$request->validate(...)` instead of `$request->validated()`, which is not available on `Illuminate\Http\Request` in this Laravel version and caused HTTP 500 on `POST`/`PUT /closeout-rules`. The `fund_rules` closeout migration is split into two schema steps (add destination columns, then nullable `fund_id`) for better cross-driver behavior. API docs updated for `/closeout-rules`. AI docs corrected: fund rules run on hard-close, not on each income transaction; `FundAllocationTest` noted as out of sync.

## 2026-05-03 — Debts: Filter pending split debts, consolidate on hard-close
- Files touched: `app/Http/Controllers/DebtController.php`, `app/Services/MonthCloseoutService.php`, `app/Services/DebtService.php`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: (1) Debts page (`GET /debts`) now filters out `is_pending_closeout=true` debts, showing only manually-added debts and confirmed debts from past months; (2) On hard-close, pending split debts are netted per person-pair, consolidated into single running debts, and replace previous period entries (or create new ones if no existing debt); dozens of small split records become one summary debt per pair; (3) `DebtService::payDebt` now rejects attempts to pay pending split debts with an error message directing users to wait for month hard-close.

## 2026-05-03 — useApi: expose `delete` alias for HTTP DELETE
- Files touched: `resources/js/composables/useApi.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Pages that destructure `delete: del` from `useApi()` (e.g. admin Users, Families, MyFamily, Categories) receive a real DELETE helper instead of `undefined`; user/family/category deletes work again.

## 2026-05-03 — Transactions: Close Out header button copy and visibility
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Soft-close control labels are **Close Out** and **Undo**; the control is hidden for a selected calendar month that is **hard-closed** or has **no loaded transactions** (unless you already **soft-closed**, so **Undo** remains). Lock icon tooltips updated to match.

## 2026-05-03 — Transactions list: mobile layout keeps amount + split beside category
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Transaction cards no longer use a stacked `flex-col` row on small screens; amount and split pill stay in a **right column** next to the category so split rows do not jump under the title; right column width is capped on mobile for balance

## 2026-05-03 — Dashboard: Family close progress targets earliest open transaction month
- Files touched: `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Closeout status for **Family close progress** uses the **first calendar month (by date) that has at least one transaction and is not hard-closed** (`GET /closeout/closed-months` + transaction dates); the UI shows that month’s label and is **omitted** when there is no such month. Per-member lock icons no longer sit in a bordered/shaded box.

## 2026-05-03 — Dashboard: per-member lock icons on Family close progress
- Files touched: `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Each family member row shows the same **open vs closed** lock **SVGs** as **Transactions** (hard-closed month → amber closed lock for all; else soft-closed → blue closed lock; else gray open lock) in a small bordered cell, with per-member titles

## 2026-05-03 — Family close progress moved from Transactions to Dashboard
- Files touched: `resources/js/pages/Transactions.vue`, `resources/js/pages/Dashboard.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The **Family close progress** UI (member soft-close checklist + **Hard close month** for eligible managers) is removed from the Transactions filter area; Dashboard shows it for the **current calendar month** using the same card/section styling as the rest of that page (uppercase gray section title, `rounded-xl` gray card, helper footnote). Transactions still supports soft close / lock icon / closeout status for the **selected** month via existing header and fetches.

## 2026-05-03 — Transactions: split pill spacing and vertical alignment
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Removed top margin above the purple split summary control; pill content uses flex vertical centering (`items-center`, `leading-tight`) so label text sits evenly in the chip

## 2026-05-03 — Named `login` route for auth redirects
- Files touched: `routes/web.php`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Unauthenticated or expired-session requests to `auth` routes (e.g. GET `/transactions`) redirect to `/login` without `RouteNotFoundException`

## 2026-05-03 — Transactions: split strip shows “You” when you paid
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: The purple **“Split: Total … by …”** line uses **You** instead of your name when the logged-in user is the transaction owner (`user_id`)

## 2026-05-03 — Transactions: purple “Split” strip + split breakdown modal
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Removed the inline **Split** pill next to the category name
  - Split summary uses the **purple** chip color scheme and copy **“Split: Total … by {payer name}”**; clicking it opens a modal (not the edit form) with each participant’s **amount** and **percentage**, **you first**, then alphabetical; **(You)** on the signed-in user’s row

## 2026-05-03 — Transactions: split subline panel, baseline alignment, expense totals use your share
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Split “who paid” line sits in a **lighter** bordered panel; amount, separator, and name use **one baseline** (`inline-flex items-baseline`) so the name matches the description line height
  - **Expense** period total and each day’s **expense** subtotal count **your portion** for split expenses; **income** totals and daily income sums still use full transaction amounts
  - Short footnote under the period totals explains split expense behavior

## 2026-05-03 — Transactions list: split rows show your share + total paid by whom
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Rows with `splits` show the **current user’s portion** as the main amount (green/red by type)
  - A secondary line shows the full transaction amount and the transaction owner’s name; expenses use “Total paid … · {name}”, income uses “Total … · {name}”
  - Non-split rows unchanged
  - Initial mount awaits `GET /user` before loading transactions so the viewer’s split share is known when the list first renders

## 2026-05-03 — Dashboard split details: category + optional description
- Files touched: `app/Http/Controllers/DebtController.php`, `resources/js/pages/Dashboard.vue`, `tests/Feature/SplitDebtSummaryTest.php`, `docs/ai/03-frontend-vue.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `GET /split-debt-summary` eager-loads `transaction.category` so each pending split row includes category data
  - **View Details** modal shows the transaction category as the main label (falls back to `Uncategorized` if missing); a non-empty description appears in smaller text immediately to the right of the category (same row when space allows); empty descriptions no longer show “No description”

## 2026-05-03 — Transactions: lock on month filter, header close-out, top totals
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Month filter row shows a lock affordance (open vs closed) tied to your soft-close and family hard-close state; dropdown options no longer append lock emoji
  - **Mark my month closed out** / **Undo my close** moved to the top-right of the sticky Transactions header (hidden when the month is hard-closed)
  - Income and expense totals for the active filter range render below the filters whenever the page is not loading/errored, including when there are zero transactions

## 2026-05-03 — Transactions month status panel defaults to collapsed
- Files touched: `resources/js/pages/Transactions.vue`, `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - The Transactions page "Month Status" panel now starts closed on initial render
  - Users can still expand/collapse it manually via the existing header toggle


## 2026-05-03 — Auto-logout on session timeout in SPA
- Files touched: `resources/js/app.js`, `docs/ai/03-frontend-vue.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/07-workflows.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Added a global Axios response interceptor in the Vue entrypoint
  - Any `401` or `419` response from authenticated requests now clears local auth state and redirects to `/login`
  - Prevents the app from remaining in a stale "logged in" UI state after the backend session expires

## 2026-05-03 — Family-scoped funds support added
- Files touched: `app/Http/Controllers/FundController.php`, `app/Policies/FundPolicy.php`, `resources/js/pages/Funds.vue`, `resources/js/pages/CloseoutRules.vue`, `docs/ai/08-api-routes.md`
- Behavioral impact:
  - **Backend:**
    - `FundController::index()` now returns both personal funds (user_id only) and family-scoped funds (family_id set) with `scope` appended to each (`scope: 'personal'` or `scope: 'family'`)
    - `FundController::store()` validates optional `is_family_fund` boolean; if true and user has `family_id`, creates fund with both `user_id` and `family_id`
    - `FundPolicy` updated: `view()` and `update()` allow access to user's personal funds OR family-scoped funds in same family; `delete()` requires fund ownership (personal) OR family membership + `can_manage_family` (family-scoped)
  - **Frontend:**
    - Funds.vue imports `useAuth()` to check `user.family_id`
    - Fund card displays scope badge: "Personal" (gray) or "Family" (purple) next to fund name
    - New Fund modal shows "Family Fund" checkbox only if user has `family_id`
    - `createFund()` includes `is_family_fund` in POST payload and resets to `false` after creation
    - CloseoutRules.vue groups fund options into optgroups: "Personal Funds" and "Family Funds" (latter only if any exist)
    - New computed properties `personalFunds` and `familyFunds` filter funds by scope

## 2026-05-03 — Split debt summary cards added to Dashboard.vue
- Files touched: `resources/js/pages/Dashboard.vue`
- Behavioral impact:
  - Dashboard now fetches `/split-debt-summary?year={year}&month={month}` on mount for current month
  - New "This Month's Split Expenses" section displays above stats grid (only when splitDebtSummary.length > 0)
  - Each split debt shows person name, net amount ("you owe X", "they owe you X", or "Settled" with appropriate colors: red, green, gray)
  - "View Details" button opens bottom-sheet modal showing all transactions for that split pair
  - Modal displays date, description, amount with direction label, and formatted currency for each transaction
  - New helper functions: `formatCurrency()`, `formatDate()`, `getNetAmountText()`, `getNetAmountClass()`, `getTransactionAmountClass()`, `openDetailsModal()`
  - Modal uses Transition component with slide-up animation (matches Funds.vue pattern)
  - Note displayed below section: "These splits will be applied to your debt balance when your family closes the month."
  - Stats grid moved below split debt section

## 2026-05-03 — CloseoutRules.vue page created for independent rule management
- Files touched: `resources/js/pages/CloseoutRules.vue`, `resources/js/router/index.js`, `resources/js/components/AppNav.vue`
- Behavioral impact:
  - New dedicated page for managing closeout rules (replaces fund-specific rules UI)
  - Fetches rules from GET `/closeout-rules` on mount
  - Rules displayed as cards with order badge, name, allocation display, destination label, and status dot
  - Supports CRUD operations: Create (POST), Read (GET), Update (PUT), Delete (DELETE)
  - Add/Edit modal (bottom-sheet) supports all rule fields:
    - Name, Order, Allocation Type (percentage or fixed)
    - Amount, Applied To (gross_income or remaining)
    - Destination: Fund (with fund select), Debt (with user's owed debts), or Title (custom text input)
    - Active toggle
  - Deletes use confirm-on-first-click pattern (matches existing UI)
  - Rules sorted by order on display
  - Destination labels show fund names, debt descriptions, or custom titles
  - Routes to `/closeout-rules` and integrated into navigation between Funds and Debts
  - Mobile-first design with dark theme consistent with existing pages

## 2026-05-03 — Month closeout status panel added to Transactions page
- Files touched: `resources/js/pages/Transactions.vue`
- Behavioral impact:
  - New collapsible status panel displays below month filter (only for selected months, not custom range)
  - Panel shows "Month Status" header with dynamic status badge (Open, Ready to Close, or Closed)
  - Badge colors: gray for Open, blue for Ready to Close, amber for Closed
  - Lists all family members with checkmarks showing who has soft-closed
  - Action buttons appear at panel bottom:
    - "Mark My Month Done" button (blue) if user hasn't soft-closed and month isn't hard-closed
    - "Undo My Close" button (gray) if user has soft-closed and month isn't hard-closed
    - "Hard Close Month" button (amber, requires can_manage_family) if all members soft-closed and month not hard-closed
  - Hard close shows confirmation dialog before proceeding
  - Panel is collapsible with chevron icon in header that rotates on toggle
  - Status updates are fetched from `/closeout/status` endpoint on month change
  - Actions trigger appropriate closeout endpoints and reload status + transactions
  - Mobile-first design with dark theme consistent with existing page styling

## 2026-05-03 — Month closure UI indicators and transaction locking
- Files touched: `app/Http/Controllers/MonthCloseoutController.php`, `routes/web.php`, `resources/js/pages/Transactions.vue`
- Behavioral impact:
  - **Backend:** New `closedMonths()` method in MonthCloseoutController returns list of hard-closed months for family
  - **Backend:** New GET `/closeout/closed-months` route for fetching closed month list
  - **Frontend:** Transactions.vue now fetches closeout status on month change via POST to `/closeout/status`
  - **Frontend:** New `closeoutStatus` ref and `isCurrentMonthHardClosed` computed to track month closure state
  - **Frontend:** New `closedMonths` ref populated from `/closeout/closed-months` endpoint on component mount
  - **Frontend:** New `isMonthClosed(year, month)` helper checks if a specific month is hard-closed
  - **Frontend:** Month selector now displays 🔒 emoji next to closed months
  - **Frontend:** Visual badge appears below month filter when selected month is hard-closed with lock icon and message
  - **Frontend:** Lock icon (amber padlock SVG) displays on each transaction when month is hard-closed
  - **Frontend:** Transactions are visually disabled when month is closed (reduced opacity, cursor-not-allowed)
  - **Frontend:** Delete button is disabled with tooltip when month is hard-closed
  - **Frontend:** Transaction rows cannot be clicked to edit when month is hard-closed

## 2026-05-03 — Split debt summary API endpoint added
- Files touched: `app/Http/Controllers/DebtController.php`, `routes/web.php`
- Behavioral impact:
  - New `splitDebtSummary()` method in DebtController returns pending split debts for a given month grouped by counterpart user
  - Validates year and month parameters
  - Filters to pending split debts only (is_pending_closeout = true)
  - Returns array of summaries keyed by counterpart ID with: counterpart user object, you_owe total, they_owe total, and transaction details
  - New GET `/split-debt-summary` route (requires authentication and family_id)
  - Powers dashboard card showing split debt status for the month

## 2026-05-03 — Controllers and routes for month closeout system
- Files touched: `app/Http/Controllers/FundController.php`, `app/Http/Controllers/MonthCloseoutController.php`, `routes/web.php`
- Behavioral impact:
  - **FundController updates:** 
    - `showRules()` now returns all rules for auth user (removed Fund parameter)
    - `storeRule()` adds validation for `destination_type` (fund/debt/title), `destination_id`, `destination_title`; makes `fund_id` nullable; uses direct FundRule::create() instead of fund authorization
    - `updateRule()` validates new destination fields, checks rule belongs to auth user instead of checking fund ownership
    - New `destroyRule()` method deletes rules that belong to auth user
  - **MonthCloseoutController created (new):**
    - `status()` returns month status array with soft closes, hard close, flags
    - `softClose()` creates soft close record with validation and exception handling
    - `undoSoftClose()` removes soft close records
    - `hardClose()` requires `can_manage_family` role, executes full closeout workflow
  - **Routes updates:**
    - New `/closeout-rules` GET/POST/PUT/DELETE routes for rule management (replaces fund-specific routes)
    - `/closeout/status`, `/closeout/soft-close`, `/closeout/undo-soft-close`, `/closeout/hard-close` POST endpoints
    - `/closeout-rules` view route added
    - Backward compatibility: kept `/funds/{fund}/rules` GET route pointing to showRules()
    - Old `/fund-rules` routes removed in favor of `/closeout-rules`

## 2026-05-03 — Month closeout service created (full implementation)
- Files touched: `app/Services/MonthCloseoutService.php`
- Behavioral impact:
  - New service with 8 methods for soft/hard closing months
  - `softClose()` creates per-user soft close records with validation
  - `undoSoftClose()` removes soft closes with state checks
  - `allMembersSoftClosed()` verifies all family users have soft-closed
  - `isHardClosed()` checks if month is hard-closed
  - `getMonthStatus()` returns comprehensive month status array
  - `hardClose()` executes full month closeout: applies all user rules, confirms split debts, creates hard close record
  - Private `processUserCloseoutRules()` calculates gross income, processes rules (gross/fixed first, then remaining-based), and allocates amounts
  - Private `applyRuleAllocation()` routes allocations to funds, debts, or titled savings based on rule `destination_type`
  - Comprehensive allocation methods handle fund balance increments with movement records, debt payment creation, and title savings creation

## 2026-05-03 — Transaction service updated for month closeout (remove fund processing)
- Files touched: `app/Services/TransactionService.php`
- Behavioral impact:
  - Removed automatic fund income processing from `createTransaction()` and `updateTransaction()` — funds will now only be updated during month hard-closes
  - Removed `FundService` dependency from constructor (was only used for income processing)
  - Constructor is now empty and removed per project rules (no empty public zero-param constructors)
  - Split debts now created with `is_pending_closeout => true` flag in both `createTransaction()` and `updateTransaction()` methods
  - All existing transaction tests pass (6 tests, 11 assertions)

## 2026-05-06 — Financial integrity test suite (5 complex multi-month tests)
- Files touched: `tests/Feature/FinancialIntegrityTest.php` (new)
- Added `FinancialIntegrityTest` with 5 end-to-end scenario tests covering all major features
  across realistic multi-month time spans with real-world dollar amounts (107 assertions total):
  1. **Split expense → pending debt → hard-close → debt payment with bank balance accuracy**:
     Two-member family; Alice earns salary, pays a 50/50 split dinner, Bob cannot pay the
     pending debt before closeout, hard-close consolidates it, Bob pays in February; Alice's
     computed bank balance matches the exact transaction sum at every checkpoint.
  2. **Single-member fund allocation, advance settlement, and title savings bank balance**:
     Sarah earns $5,000, spends on medical (advance-tagged) and groceries, soft-closes
     (auto hard-close); Emergency Savings receives 10% rule allocation then is decremented
     by advance settlement; a title saving is created but only reduces the bank balance once
     marked complete — verifying fund allocations do NOT create phantom income/expense.
  3. **Three-member family split netting accumulates across two month closeouts**:
     Alice, Bob, and Carol each pay shared bills across February and March; the netting
     algorithm correctly combines opposing pending debts per person-pair; Carol's confirmed
     debt grows from $90 to $165 across two closes; Alice pays her net $10 to Bob.
  4. **Fund borrow and repayment bank balance integrity**:
     John borrows $500 from Emergency Fund (income +$500, fund −$500), spends $300,
     repays $200 (expense −$200, fund +$200); final bank balance returns exactly to
     the original anchor — no drift at any intermediate step.
  5. **Complete two-month household simulation (all major features)**:
     Sarah and Mike; Emergency Savings with advance-tagged groceries category; closeout
     rules for fund allocation and title saving; split expenses across electricity and
     internet bills; hard-close nets the split debts; Mike pays Sarah the $8 net debt
     in April; Sarah marks title saving complete; final computed balance $11,338 matches
     real-world arithmetic: $5,000 + $7,000 earned + $8 received − $370 spent − $300 transferred.
- Behavioral impact: Tests only — no production code changed. All 5 tests pass (107 assertions).

## 2026-05-06 — Fix split debt payment date + per-user history attribution
- Files touched:
  - Backend: `app/Http/Requests/PayDebtRequest.php`, `app/Services/DebtService.php`, `app/Http/Controllers/DebtController.php`
  - Frontend: `resources/js/pages/Debts.vue`
  - Tests: `tests/Feature/TransactionTest.php`
  - Docs: `docs/ai/02-backend-laravel.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `POST /debts/pay` now accepts optional `transaction_date`; when provided, payer expense and creditor income debt-payment rows use that date (instead of always using current date).
  - Debt repayment mirror linking is now applied for split debt payments too (`mirror_transaction_id` set for expense/income pair).
  - `GET /debts/{debt}/payments` now returns `split_breakdown` for split debt-payment entries so history can show exactly how much each participant paid.
  - Debts pay modal now includes a payment-date picker and sends `transaction_date`.
  - Debt history UI now renders per-participant split contribution lines (amount + percentage) for split payments.
  - Added/updated feature tests to cover explicit debt payment dates and split-contribution history output.

## 2026-05-06 — Keep split UI when debt payment is enabled in transaction form
- Files touched:
  - Backend: `app/Http/Requests/StoreTransactionRequest.php`, `app/Services/TransactionService.php`
  - Frontend: `resources/js/components/TransactionForm.vue`
  - Tests: `tests/Feature/DebtRepaymentTransactionTest.php`
  - Docs: `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Enabling **Pay toward a tracked debt** no longer hides/clears split controls in `TransactionForm`.
  - Expense transactions posted with both `debt_id` and split data now preserve split state and save `transaction_splits`.
  - Split debt-payment expenses now create pending split debts for non-payer participants (same closeout settlement pattern as other split expenses).
  - Advance fund remains disabled when debt-payment mode is enabled.
  - Added a feature test proving split debt repayment via `POST /transactions` reduces target debt balance, creates split rows, and creates the expected pending split debt.

## 2026-05-03 — Month closeout system foundation (migrations & models)
- Files touched: 
  - Migrations: `database/migrations/2026_05_03_160512_add_family_id_to_funds_table.php`, `database/migrations/2026_05_03_160512_update_fund_rules_for_closeout_system.php`, `database/migrations/2026_05_03_160512_create_month_soft_closes_table.php`, `database/migrations/2026_05_03_160512_create_month_hard_closes_table.php`, `database/migrations/2026_05_03_160513_add_is_pending_closeout_to_debts_table.php`, `database/migrations/2026_05_03_160513_create_closeout_title_savings_table.php`
  - Models: `app/Models/MonthSoftClose.php`, `app/Models/MonthHardClose.php`, `app/Models/CloseoutTitleSaving.php`, `app/Models/Fund.php`, `app/Models/FundRule.php`, `app/Models/Debt.php`, `app/Models/Family.php`, `app/Models/User.php`
- Behavioral impact: 
  - New `month_soft_closes` table tracks per-user monthly soft closes (records when a user finalizes month data)
  - New `month_hard_closes` table tracks per-family monthly hard closes (records when family admin finalizes a month)
  - New `closeout_title_savings` table allows fund rules to save to titled records during closeout (e.g., "Medical Reserve")
  - `funds` table now links to `families` via optional `family_id` (family-level funds future-proofing)
  - `fund_rules` now support flexible routing: `destination_type` (fund/debt/title) + `destination_id` + `destination_title` allow rules to target debts or custom title-based savings instead of just funds
  - `debts` table now tracks `is_pending_closeout` flag (marks debts awaiting closeout processing)
  - All new models include proper relationships to Family and User; updated existing models with corresponding reverse relationships

## 2026-05-04 — Add monthly-totals endpoint and Dashboard summary card
- Files touched: `app/Http/Controllers/DashboardController.php`, `routes/web.php`, `resources/js/pages/Dashboard.vue`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`
- Created `DashboardController::monthlyTotals()` endpoint returning current-month income/expense totals for auth user (excludes debt-payment transactions)
- Added route `GET /dashboard/monthly-totals`
- Updated Dashboard Vue component to fetch monthly totals and render a two-column card displaying income (green) and expenses (red) above the transaction/funds/debts cards
- Updated documentation to reflect new endpoint and enhanced Dashboard feature

## 2026-05-04 — Include debt-payment transactions in Transactions API index
- Files touched: `app/Http/Controllers/TransactionController.php`, `tests/Feature/TransactionTest.php`, `docs/ai/06-feature-map.md`
- Removed the `.where('is_debt_payment', false)` filter from `TransactionController::index` so all transactions (including debt payments) are returned
- Renamed `test_transactions_index_excludes_debt_payment_rows` → `test_transactions_index_includes_debt_payment_rows` and updated assertions to confirm both normal and debt-payment transactions appear in the response

## 2026-05-06 — Transactions list: attribute pills + debt row label/icon updates
- Files touched:
  - Backend: `app/Http/Controllers/TransactionController.php` (eager-load `advanceFund` on index)
  - Frontend: `resources/js/pages/Transactions.vue`, `resources/js/support/debtPaymentLabel.js`
  - Docs: `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Transaction rows show small pills for **Debt payment**, **Repayment**, **Advance** (fund advance), **Borrow** (fund borrow income), **Split**, and **Closeout** (additive with existing closeout card styling).
  - Debt-payment expenses show the category **icon** when `category.icon` is present.
  - Payer debt line copy uses **`Debt Payment · {counterparty}`** instead of “Pay toward”; generic expense fallback label is **`Debt Payment`**.

## 2026-05-06 — Make debt-payment transactions editable from payer expense rows
- Files touched:
  - Backend: `app/Services/TransactionService.php`
  - Frontend: `resources/js/components/TransactionForm.vue`, `resources/js/pages/Transactions.vue`
  - Tests: `tests/Feature/DebtRepaymentTransactionTest.php`
  - Docs: `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/08-api-routes.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `PUT /transactions/{id}` now supports editing existing debt-payment **expense** rows.
  - Editing a debt-payment expense now restores the old repayment amount to debt balance, applies the edited amount, and keeps mirrored creditor income synchronized (including date/amount/description and debt link).
  - Split edits on debt-payment expenses now recreate split rows and pending split debts to match edited split percentages and amount.
  - Transactions list now allows opening debt-payment **expense** rows for edit; debt-payment **income** mirror rows remain non-editable.
  - Updated feature coverage to assert debt-payment updates succeed and correctly update debt balance + mirror row fields.

## 2026-05-06 — Document debt repayment income/expense model and fix Month Summary income prose
- Files touched:
  - `docs/ai/09-known-decisions.md`
  - `resources/js/pages/MonthSummary.vue`
- Behavioral impact:
  - No logic changes — documentation and UI copy only.
  - Added a new "Debt repayment income/expense asymmetry is intentional" section to `09-known-decisions.md` explaining the hybrid cash-flow/net-worth model: debt payments made reduce the closeout remaining pool (cash left the account); debt repayments received are excluded from gross income for closeout rules (not new earned income, just recovering a receivable). Also corrected the `net_income` allocation base entry to reference the actual code path (`MonthCloseoutService`, not `FundService::processIncome`).
  - Updated the income section note in `MonthSummary.vue` to explain *why* received repayments are excluded from gross income, not just that they are.

## 2026-05-03 — Initial AI documentation set created
- Files touched: `docs/ai/00-repo-overview.md`, `docs/ai/01-architecture.md`, `docs/ai/02-backend-laravel.md`, `docs/ai/03-frontend-vue.md`, `docs/ai/04-database.md`, `docs/ai/05-auth-permissions.md`, `docs/ai/06-feature-map.md`, `docs/ai/07-workflows.md`, `docs/ai/08-api-routes.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact: Documentation only — no code changes made

## 2026-05-06 — Month Summary category rows open transaction detail modal
- Files touched:
  - Backend: `app/Http/Controllers/MonthSummaryController.php`
  - Frontend: `resources/js/pages/MonthSummary.vue`
  - Tests: `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `GET /month-summary` now returns `category_transactions` grouped by category bucket key (`{type}_{categoryId}`), including synthetic uncategorized debt-repayment bucket (`expense_-1`) and viewer split-share amounts.
  - On `MonthSummary.vue`, tapping an expense or income category opens a mobile bottom-sheet modal listing all contributing month transactions for that category.
  - Added feature-test coverage to verify category-transaction payload behavior for standard category buckets, split-share rows, and synthetic uncategorized debt-payment rows.

## 2026-05-06 — Month Summary category modal description fallback + split breakdown
- Files touched:
  - Backend: `app/Http/Controllers/MonthSummaryController.php`
  - Frontend: `resources/js/pages/MonthSummary.vue`
  - Tests: `tests/Feature/MonthSummaryViewerCategoryTotalsTest.php`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `category_transactions` rows now include `is_split` and `split_breakdown` (participant name, percent, amount) so the month-summary category modal can show split details.
  - Category modal transaction rows now fall back to the category name when description is blank.
  - Added assertions proving split category rows carry split metadata and non-split synthetic debt-payment rows return empty split breakdown arrays.

## 2026-05-08 — Hide original amount for inter-family debts on debt page
- Files touched:
  - Frontend: `resources/js/pages/Debts.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Debt cards in `Debts.vue` now hide the **Original** amount when the debt is between family members (`creditor_id` present), while still showing **Remaining**.
  - The debt payment history modal summary line also hides the "original amount" text for those same inter-family debts and shows only remaining balance summary there.
  - External-creditor debts (`creditor_id` null) continue to show original + remaining summaries unchanged.

## 2026-05-08 — Prevent closed-month date selection in transaction form
- Files touched:
  - Frontend: `resources/js/components/TransactionForm.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - When the user picks a transaction date in a hard-closed month or a month soft-closed by that user, the date selection is immediately rejected and reverted to the last allowed date.
  - The form now shows an inline validation error (`You cannot select a date in a closed month.`) instead of keeping a closed-month date selected and only disabling other controls.
  - Existing backend closed-month guards remain unchanged and authoritative for all transaction mutations.

## 2026-05-08 — Closed-month date UX adjustment in transaction form
- Files touched:
  - Frontend: `resources/js/components/TransactionForm.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/07-workflows.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Closed-month dates are now allowed to stay selected in the date input (no auto-revert).
  - While a closed-month date is selected, the blue top warning is shown; controls remain interactive, but submit is blocked.
  - The red bottom error message is only shown after clicking Create/Save with a closed-month date.
  - Switching date back to an open month clears warning/error state and allows normal submit.

## 2026-05-08 — Align month-status lock icon semantics on Month Summary
- Files touched:
  - Frontend: `resources/js/pages/MonthSummary.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - `MonthSummary` header lock icon now follows the app-wide state rule used elsewhere:
    - hard-closed month: amber/yellow closed lock
    - viewer soft-closed month: blue closed lock
    - open month: gray open lock
  - The blue lock no longer waits for `all_soft_closed`; it now appears when the signed-in user has soft-closed that month.

## 2026-05-08 — Remove progress UI from inter-family debt cards
- Files touched:
  - Frontend: `resources/js/pages/Debts.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Inter-family debts (`creditor_id` present) on `Debts.vue` no longer render the progress bar or `% paid/% collected` labels.
  - Those cards now focus on current remaining owed/owing amount rather than percentage-complete progress.
  - External-creditor debts keep existing progress/percentage behavior unchanged.

## 2026-05-08 — Fix debt history initial value drift and undo-hard-close debt deletion
- Files touched:
  - Backend: `app/Http/Controllers/DebtController.php`, `app/Services/MonthCloseoutService.php`
  - Tests: `tests/Feature/UndoHardCloseTest.php`
  - Docs: `docs/ai/02-backend-laravel.md`, `docs/ai/04-database.md`, `docs/ai/07-workflows.md`, `docs/ai/09-known-decisions.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Debt payment history now computes the synthetic `initial_value` row from principal-only origin (`debt.amount - sum(contributions)`), so hard-close split-settlement additions no longer rewrite the debt's starting amount in history.
  - Split-settlement contribution entries now support `created_by_closeout_debt` metadata for debts created by consolidation during hard close.
  - Undo hard close now deletes debt rows only when reverted month contributions are marked `created_by_closeout_debt=true`; pre-existing debts are preserved and only have their month contribution amounts removed from `amount`/`balance`.
  - Added feature coverage proving: (1) initial-value history stays at original principal after closeout additions, and (2) undo hard close no longer deletes a pre-existing debt that had only closeout-added contributions.

## 2026-05-08 — Transactions day list sorting by category then alphabetical
- Files touched:
  - Frontend: `resources/js/pages/Transactions.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Day-grouped layout on `Transactions.vue` remains unchanged.
  - Within each day section, transactions are now ordered by category label first and then alphabetical secondary key (description fallback), without adding any category headers or visual grouping chrome.

## 2026-05-08 — Debt history signs/colors and closeout direction copy
- Files touched:
  - Frontend: `resources/js/pages/Debts.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Debt history payment rows on `Debts.vue` now display **debtor-side payment rows** as **red positive** values and **creditor repayment-received rows** as **green negative** values.
  - Closeout contribution cards in debt history now use red positive amount styling and viewer-aware description copy.
  - Closeout-tagged payment rows now show explicit direction text indicating whether the closeout payment was **paid by** or **received by** the signed-in user.

## 2026-05-08 — Funds balance colors follow sign
- Files touched:
  - Frontend: `resources/js/pages/Funds.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Fund balances now render with sign-aware colors on the Funds page: **positive** balances are **green**, **negative** balances are **red**, and **zero** balances use neutral gray.
  - This applies to both the main fund card balance and the history modal "Current Balance" value.

## 2026-05-08 — Correct debt history repayment sign/color semantics
- Files touched:
  - Frontend: `resources/js/pages/Debts.vue`
  - Docs: `docs/ai/03-frontend-vue.md`, `docs/ai/06-feature-map.md`, `docs/ai/10-ai-change-log.md`
- Behavioral impact:
  - Debt history repayment rows now consistently render as **green negative** values (`-`) for both debtor-side payment rows and creditor-side repayment-received rows, reflecting debt reduction.
  - Debt-increasing synthetic rows keep additive semantics: `initial_value` and interest accrual stay positive, and closeout contribution cards remain **red positive**.
