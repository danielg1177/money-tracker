<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApplyPlaidCalibrationRequest;
use App\Http\Requests\ConfirmSplitImportRequest;
use App\Http\Requests\CorrectAutoCreatedImportRequest;
use App\Http\Requests\LinkPlaidPendingImportRequest;
use App\Http\Requests\RestoreDismissedImportRequest;
use App\Http\Requests\StoreImportConfirmRequest;
use App\Models\Category;
use App\Models\FundMovement;
use App\Models\PlaidItem;
use App\Models\PlaidMerchantRule;
use App\Models\PlaidPendingImport;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ClosedMonthGuard;
use App\Services\PlaidCalibrationService;
use App\Services\PlaidMatchingService;
use App\Services\PlaidTransactionSyncService;
use App\Services\TransactionRepaymentService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class PlaidImportController extends Controller
{
    public function __construct(
        private PlaidCalibrationService $calibrationService,
        private PlaidMatchingService $matchingService,
        private PlaidTransactionSyncService $syncService,
        private TransactionService $transactionService,
        private ClosedMonthGuard $closedMonthGuard,
        private TransactionRepaymentService $repaymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->boolean('count_only')) {
            $count = PlaidPendingImport::query()
                ->where('user_id', $user->id)
                ->pending()
                ->count();

            $autoCreatedCount = PlaidPendingImport::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['auto_created', 'auto_linked'])
                ->whereNull('reviewed_at')
                ->count();

            $dismissedCount = PlaidPendingImport::query()
                ->where('user_id', $user->id)
                ->where('status', 'dismissed')
                ->where('dismiss_source', 'auto')
                ->whereNull('reviewed_at')
                ->count();

            return response()->json([
                'count' => $count,
                'auto_created_count' => $autoCreatedCount,
                'dismissed_count' => $dismissedCount,
            ]);
        }

        $pending = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->pending()
            ->where('is_transfer', false)
            ->with(['suggestedCategory', 'plaidItem', 'suggestedLedgerMatch.category'])
            ->orderByDesc('date')
            ->get();

        $transfers = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->pending()
            ->where('is_transfer', true)
            ->with(['suggestedCategory', 'plaidItem', 'suggestedLedgerMatch'])
            ->orderByDesc('date')
            ->get();

        $autoCreated = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['auto_created', 'auto_linked'])
            ->whereNull('reviewed_at')
            ->with([
                'suggestedCategory',
                'plaidItem',
                'transaction.user',
                'transaction.category',
                'transaction.splits.user',
                'transaction.debt.creditor',
                'transaction.debt.debtor',
                'transaction.debt.fund',
                'transaction.advanceFund',
                'transaction.fund',
                'transaction.paidByUser',
                'suggestedLedgerMatch.category',
            ])
            ->orderByDesc('date')
            ->get();

        $dismissed = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->where('status', 'dismissed')
            ->where('dismiss_source', 'auto')
            ->whereNull('reviewed_at')
            ->with(['plaidItem'])
            ->orderByDesc('date')
            ->get();

        $manuallyDismissed = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->where('status', 'dismissed')
            ->where('dismiss_source', 'manual')
            ->whereNull('reviewed_at')
            ->with(['plaidItem'])
            ->orderByDesc('updated_at')
            ->get()
            ->each(function (PlaidPendingImport $import): void {
                $merchantLabel = (string) ($import->merchant_name ?? $import->raw_name ?? '');
                $key = $this->matchingService->normalizeMerchantKey($merchantLabel);
                $import->setAttribute(
                    'has_learned_dismiss_rule',
                    PlaidMerchantRule::query()
                        ->where('user_id', $import->user_id)
                        ->where('merchant_key', $key)
                        ->where('action', 'dismiss')
                        ->exists()
                );
            });

        $recentlyConfirmed = PlaidPendingImport::query()
            ->where('user_id', $user->id)
            ->where('status', 'confirmed')
            ->whereNotNull('transaction_id')
            ->where('updated_at', '>=', now()->subDays(30))
            ->with([
                'plaidItem',
                'transaction.category',
                'transaction.debt.creditor',
                'transaction.debt.debtor',
            ])
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'pending' => $pending,
            'transfers' => $transfers,
            'auto_created' => $autoCreated,
            'dismissed' => $dismissed,
            'manually_dismissed' => $manuallyDismissed,
            'recently_confirmed' => $recentlyConfirmed,
        ]);
    }

    public function approveAutoCreated(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'auto_created') {
            abort(422, 'This import was not auto-created.');
        }

        $transaction = $pendingImport->transaction;
        if ($transaction === null) {
            abort(422, 'No linked transaction found.');
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $this->matchingService->learnFromConfirmation($request->user()->id, $merchantName, [
            'category_id' => $transaction->category_id,
            'type' => $transaction->type,
            'fund_id' => $transaction->fund_id,
            'advance_fund_id' => $transaction->advance_fund_id,
            'exclude_from_expense_basis' => (bool) $transaction->exclude_from_expense_basis,
            'is_necessity' => (bool) $transaction->is_necessity,
            'is_split' => (bool) $transaction->is_split,
            'action' => 'categorize',
            'description' => $transaction->description,
            'is_debt_payment' => (bool) $transaction->is_debt_payment,
            'debt_id' => $transaction->debt_id,
            'split_data' => $transaction->is_split ? $transaction->split_data : null,
        ]);

        $pendingImport->forceFill(['reviewed_at' => now()])->save();

        return response()->noContent();
    }

    public function approveAutoLinked(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'auto_linked') {
            abort(422, 'This import was not auto-linked.');
        }

        $transaction = $pendingImport->transaction;
        if ($transaction === null) {
            abort(422, 'No linked transaction found.');
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $this->matchingService->learnFromConfirmation($request->user()->id, $merchantName, [
            'category_id' => $transaction->category_id,
            'type' => $transaction->type,
            'fund_id' => $transaction->fund_id,
            'advance_fund_id' => $transaction->advance_fund_id,
            'exclude_from_expense_basis' => (bool) $transaction->exclude_from_expense_basis,
            'is_necessity' => (bool) $transaction->is_necessity,
            'is_split' => (bool) $transaction->is_split,
            'action' => 'categorize',
            'description' => $transaction->description,
            'is_debt_payment' => (bool) $transaction->is_debt_payment,
            'debt_id' => $transaction->debt_id,
            'split_data' => $transaction->is_split ? $transaction->split_data : null,
        ]);

        $pendingImport->forceFill(['reviewed_at' => now()])->save();

        return response()->noContent();
    }

    public function rejectAutoLinked(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'auto_linked') {
            abort(422, 'This import was not auto-linked.');
        }

        $transaction = $pendingImport->transaction;
        if ($transaction === null) {
            abort(422, 'No linked transaction found.');
        }

        DB::transaction(function () use ($pendingImport, $transaction): void {
            $transaction->forceFill([
                'plaid_transaction_id' => null,
                'import_source' => null,
                'plaid_pending_import_id' => null,
            ])->save();

            $pendingImport->forceFill([
                'status' => 'pending',
                'transaction_id' => null,
            ])->save();
        });

        return response()->noContent();
    }

    public function correctAutoCreated(CorrectAutoCreatedImportRequest $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'auto_created') {
            abort(422, 'This import was not auto-created.');
        }

        $transaction = $pendingImport->transaction;
        if ($transaction === null) {
            abort(422, 'No linked transaction found.');
        }

        $user = $request->user();
        $validated = $request->validated();

        $payload = $this->buildTransactionPayloadFromImportFields(
            array_merge($validated, [
                'description' => $validated['description'] ?? $transaction->description,
                'is_split' => (bool) $transaction->is_split,
                'split_data' => $transaction->is_split ? $transaction->split_data : null,
            ]),
            (float) $transaction->amount,
            $transaction->transaction_date->format('Y-m-d'),
            $pendingImport,
        );

        if (($validated['type'] ?? '') === 'expense' && ! empty($validated['is_debt_payment'])) {
            $payload['debt_id'] = $validated['debt_id'] ?? $transaction->debt_id;
        }

        try {
            $this->closedMonthGuard->assertTransactionMutationOpen($transaction, $payload);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $this->transactionService->updateTransaction($transaction, $payload);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $transaction->refresh();

        if (! empty($validated['fund_id'])) {
            $transaction->forceFill(['fund_id' => $validated['fund_id']])->save();
        }

        try {
            $this->repaymentService->handleRepaymentForTransaction($transaction, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $this->matchingService->learnFromConfirmation($user->id, $merchantName, [
            'category_id' => $validated['category_id'],
            'type' => $validated['type'],
            'fund_id' => $validated['fund_id'] ?? null,
            'advance_fund_id' => $validated['advance_fund_id'] ?? null,
            'exclude_from_expense_basis' => (bool) ($validated['exclude_from_expense_basis'] ?? false),
            'is_necessity' => (bool) ($validated['is_necessity'] ?? true),
            'is_split' => (bool) $transaction->is_split,
            'action' => 'categorize',
            'description' => $validated['description'] ?? $transaction->description,
            'is_debt_payment' => (bool) ($validated['is_debt_payment'] ?? $transaction->is_debt_payment),
            'debt_id' => $validated['debt_id'] ?? $transaction->debt_id,
            'split_data' => $transaction->is_split ? $transaction->split_data : null,
        ]);

        $pendingImport->forceFill(['reviewed_at' => now()])->save();

        return response()->json(
            $transaction->fresh()->load([
                'user',
                'category',
                'splits.user',
                'debt.creditor',
                'debt.debtor',
                'debt.fund',
                'advanceFund',
                'fund',
                'paidByUser',
                'repaymentLinks.repaidTransaction.category',
                'repaymentLinks.mirrorTransaction',
                'repaidByLink.repaymentTransaction',
                'mirrorRepaymentLink.repaymentTransaction.user',
            ])
        );
    }

    public function acknowledgeAutoDismiss(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'dismissed' || $pendingImport->dismiss_source !== 'auto') {
            abort(422, 'This import is not an auto-dismissed entry.');
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $key = $this->matchingService->normalizeMerchantKey($merchantName);
        $rule = PlaidMerchantRule::query()
            ->where('user_id', $pendingImport->user_id)
            ->where('merchant_key', $key)
            ->first();

        if ($rule !== null) {
            $this->matchingService->recordSeen($rule);
        }

        $pendingImport->forceFill(['reviewed_at' => now()])->save();

        return response()->noContent();
    }

    public function restoreFromDismiss(RestoreDismissedImportRequest $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'dismissed' || $pendingImport->dismiss_source !== 'auto') {
            abort(422, 'This import is not an auto-dismissed entry.');
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json(['message' => 'You must belong to a family to create transactions.'], 403);
        }

        $validated = $request->validated();

        $payload = $this->buildTransactionPayloadFromImportFields(
            $validated,
            (float) $pendingImport->amount,
            $pendingImport->date->format('Y-m-d'),
            $pendingImport,
        );

        try {
            $this->closedMonthGuard->assertTransactionPayloadOpen($user, $payload);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $transaction = $this->transactionService->createTransaction($payload, $user);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $resolvedTagFundId = $this->resolvedTagFundIdFromImportFields($validated);
        if ($resolvedTagFundId !== null) {
            $transaction->forceFill(['fund_id' => $resolvedTagFundId])->save();
        }

        $transaction->forceFill([
            'plaid_transaction_id' => $pendingImport->plaid_transaction_id,
            'import_source' => 'plaid',
        ])->save();

        if (! empty($validated['is_repayment_mode']) || ! empty($validated['is_external_repayment_mode'])) {
            try {
                $this->repaymentService->handleRepaymentForTransaction($transaction, $validated);
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $sendToFamilyMember = ($validated['type'] ?? '') === 'expense' && ! empty($validated['transfer_to_user_id']);
        $payTowardDebt = ($validated['type'] ?? '') === 'expense' && ! empty($validated['debt_id']) && ! $sendToFamilyMember;
        $this->matchingService->learnFromConfirmation($user->id, $merchantName, [
            'category_id' => $validated['category_id'],
            'type' => $validated['type'],
            'fund_id' => $validated['fund_id'] ?? null,
            'advance_fund_id' => $validated['advance_fund_id'] ?? null,
            'exclude_from_expense_basis' => (bool) ($validated['exclude_from_expense_basis'] ?? false),
            'is_necessity' => (bool) ($validated['is_necessity'] ?? true),
            'is_split' => false,
            'action' => 'categorize',
            'description' => $payload['description'],
            'is_debt_payment' => $payTowardDebt,
            'debt_id' => $payTowardDebt ? $validated['debt_id'] : null,
            'split_data' => null,
        ]);

        $pendingImport->forceFill([
            'status' => 'confirmed',
            'transaction_id' => $transaction->id,
            'reviewed_at' => now(),
        ])->save();

        return response()->json(
            $transaction->fresh()->load([
                'user',
                'category',
                'splits.user',
                'debt.creditor',
                'debt.debtor',
                'debt.fund',
                'repaymentLinks.repaidTransaction.category',
                'repaymentLinks.mirrorTransaction',
                'repaidByLink.repaymentTransaction',
                'mirrorRepaymentLink.repaymentTransaction.user',
            ])
        );
    }

    public function confirm(StoreImportConfirmRequest $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            return response()->json(['message' => 'This import is not pending confirmation.'], 422);
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json(['message' => 'You must belong to a family to confirm imports.'], 403);
        }

        $validated = $request->validated();

        $payload = $this->buildTransactionPayloadFromImportFields(
            $validated,
            (float) $pendingImport->amount,
            $pendingImport->date->format('Y-m-d'),
            $pendingImport,
        );
        $resolvedTagFundId = $this->resolvedTagFundIdFromImportFields($validated);

        try {
            $this->closedMonthGuard->assertTransactionPayloadOpen($user, $payload);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $transaction = $this->transactionService->createTransaction($payload, $user);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($resolvedTagFundId !== null) {
            $transaction->forceFill(['fund_id' => $resolvedTagFundId])->save();
        }

        $transaction->forceFill([
            'plaid_transaction_id' => $pendingImport->plaid_transaction_id,
            'import_source' => 'plaid',
        ])->save();

        if (! empty($validated['is_repayment_mode']) || ! empty($validated['is_external_repayment_mode'])) {
            $this->repaymentService->handleRepaymentForTransaction($transaction, $validated);
        }

        $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $sendToFamilyMember = ($validated['type'] ?? '') === 'expense' && ! empty($validated['transfer_to_user_id']);
        $payTowardDebt = ($validated['type'] ?? '') === 'expense' && ! empty($validated['debt_id']) && ! $sendToFamilyMember;
        $isSplit = (bool) ($validated['is_split'] ?? false);
        $resolvedAdvanceFundId = ($validated['type'] === 'expense' && ! $payTowardDebt && ! $sendToFamilyMember) ? ($validated['advance_fund_id'] ?? null) : null;

        $this->matchingService->learnFromConfirmation($user->id, $merchantName, [
            'category_id' => $validated['category_id'],
            'type' => $validated['type'],
            'fund_id' => $resolvedTagFundId,
            'advance_fund_id' => $resolvedAdvanceFundId,
            'exclude_from_expense_basis' => (bool) ($validated['exclude_from_expense_basis'] ?? false),
            'is_necessity' => (bool) ($validated['is_necessity'] ?? true),
            'is_split' => $isSplit,
            'action' => 'categorize',
            'description' => $payload['description'],
            'is_debt_payment' => $payTowardDebt,
            'debt_id' => $payTowardDebt ? (int) $validated['debt_id'] : null,
            'split_data' => $isSplit && ! empty($validated['split_data']) ? $validated['split_data'] : null,
        ]);

        $pendingImport->forceFill([
            'status' => 'confirmed',
            'transaction_id' => $transaction->id,
        ])->save();

        return response()->json(
            $transaction->load(['user', 'category', 'splits.user', 'debt.creditor', 'debt.debtor', 'debt.fund', 'repaymentLinks.repaidTransaction.category', 'repaymentLinks.mirrorTransaction', 'repaidByLink.repaymentTransaction', 'mirrorRepaymentLink.repaymentTransaction.user'])
        );
    }

    public function confirmSplit(ConfirmSplitImportRequest $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            return response()->json(['message' => 'This import is not pending confirmation.'], 422);
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json(['message' => 'You must belong to a family to confirm imports.'], 403);
        }

        $validated = $request->validated();
        $lines = $validated['lines'];
        $transactionDate = $pendingImport->date->format('Y-m-d');

        foreach ($lines as $line) {
            $linkToId = isset($line['link_to_transaction_id']) ? (int) $line['link_to_transaction_id'] : null;

            if ($linkToId !== null) {
                $existingTx = Transaction::query()->find($linkToId);
                if ($existingTx !== null) {
                    try {
                        $this->closedMonthGuard->assertTransactionMutationOpen($existingTx);
                    } catch (InvalidArgumentException $e) {
                        return response()->json(['message' => $e->getMessage()], 422);
                    }
                }

                continue;
            }

            $payload = $this->buildTransactionPayloadFromImportFields(
                $line,
                (float) $line['amount'],
                $transactionDate,
                $pendingImport,
            );

            try {
                $this->closedMonthGuard->assertTransactionPayloadOpen($user, $payload);
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        try {
            $createdTransactions = DB::transaction(function () use ($lines, $pendingImport, $user, $transactionDate): array {
                $created = [];
                $isFirst = true;

                foreach ($lines as $line) {
                    $linkToId = isset($line['link_to_transaction_id']) ? (int) $line['link_to_transaction_id'] : null;

                    if ($linkToId !== null) {
                        $existingTx = Transaction::query()->whereKey($linkToId)->lockForUpdate()->first();
                        if ($existingTx === null || (int) $existingTx->family_id !== (int) $user->family_id) {
                            throw new InvalidArgumentException("Transaction #{$linkToId} not found in your family.");
                        }
                        if ((int) $existingTx->user_id !== (int) $user->id) {
                            throw new InvalidArgumentException('You can only link to your own transactions.');
                        }
                        if ($existingTx->plaid_pending_import_id !== null) {
                            throw new InvalidArgumentException("Transaction #{$linkToId} is already linked to a Plaid import.");
                        }

                        $overrides = [
                            'plaid_pending_import_id' => $pendingImport->id,
                            'import_source' => 'plaid',
                        ];

                        if ($isFirst) {
                            $overrides['plaid_transaction_id'] = $pendingImport->plaid_transaction_id;
                            $isFirst = false;
                        }

                        $existingTx->forceFill($overrides)->save();
                        $created[] = $existingTx;

                        continue;
                    }

                    $payload = $this->buildTransactionPayloadFromImportFields(
                        $line,
                        (float) $line['amount'],
                        $transactionDate,
                        $pendingImport,
                    );

                    $transaction = $this->transactionService->createTransaction($payload, $user);

                    $resolvedTagFundId = $this->resolvedTagFundIdFromImportFields($line);

                    $overrides = [
                        'plaid_pending_import_id' => $pendingImport->id,
                        'import_source' => 'plaid',
                    ];

                    if ($resolvedTagFundId !== null) {
                        $overrides['fund_id'] = $resolvedTagFundId;
                    }

                    if ($isFirst) {
                        $overrides['plaid_transaction_id'] = $pendingImport->plaid_transaction_id;
                        $isFirst = false;
                    }

                    $transaction->forceFill($overrides)->save();

                    if (! empty($line['is_repayment_mode']) || ! empty($line['is_external_repayment_mode'])) {
                        $this->repaymentService->handleRepaymentForTransaction($transaction, $line);
                    }

                    $created[] = $transaction;
                }

                $pendingImport->forceFill([
                    'status' => 'confirmed',
                    'transaction_id' => $created[0]->id,
                ])->save();

                return $created;
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'count' => count($createdTransactions),
            'transactions' => $createdTransactions,
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function buildTransactionPayloadFromImportFields(
        array $fields,
        float $amount,
        string $transactionDate,
        PlaidPendingImport $pendingImport,
    ): array {
        $description = $fields['description'] ?? null;
        if ($description === null || $description === '') {
            $description = trim((string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? ''));
        }
        if ($description === '') {
            $description = 'Plaid import';
        }

        $isSplit = (bool) ($fields['is_split'] ?? false);
        $payTowardDebt = ($fields['type'] ?? '') === 'expense' && ! empty($fields['debt_id']);
        $sendToFamilyMember = ($fields['type'] ?? '') === 'expense' && ! empty($fields['transfer_to_user_id']);
        $isInterMemberPayment = $payTowardDebt || $sendToFamilyMember;
        $resolvedAdvanceFundId = ($fields['type'] === 'expense' && ! $isInterMemberPayment) ? ($fields['advance_fund_id'] ?? null) : null;

        $payload = [
            'type' => $fields['type'],
            'amount' => $amount,
            'transaction_date' => $transactionDate,
            'description' => $description,
            'category_id' => $fields['category_id'],
            'is_split' => $isSplit,
            'split_data' => $isSplit && ! empty($fields['split_data']) ? $fields['split_data'] : null,
            'advance_fund_id' => $resolvedAdvanceFundId,
            'exclude_from_expense_basis' => (bool) ($fields['exclude_from_expense_basis'] ?? false),
            'is_necessity' => (bool) ($fields['is_necessity'] ?? true),
        ];

        if (($fields['type'] ?? '') === 'expense' && $payTowardDebt) {
            $payload['debt_id'] = (int) $fields['debt_id'];
        }

        if (($fields['type'] ?? '') === 'expense' && $sendToFamilyMember) {
            $payload['transfer_to_user_id'] = (int) $fields['transfer_to_user_id'];
        }

        if (($fields['type'] ?? '') === 'income') {
            $payload['is_repayment_mode'] = (bool) ($fields['is_repayment_mode'] ?? false);
            $payload['repayment_for_user_id'] = $payload['is_repayment_mode'] ? ($fields['repayment_for_user_id'] ?? null) : null;
            $payload['is_external_repayment_mode'] = (bool) ($fields['is_external_repayment_mode'] ?? false);
            $payload['repayment_links'] = ($payload['is_repayment_mode'] || $payload['is_external_repayment_mode'])
                ? ($fields['repayment_links'] ?? [])
                : [];
            $payload['is_debt_repayment_received'] = (bool) ($fields['is_debt_repayment_received'] ?? false);
            $payload['debt_repayment_received_id'] = $payload['is_debt_repayment_received']
                ? ($fields['debt_repayment_received_id'] ?? null)
                : null;
            $payload['income_debt_mode'] = $payload['is_debt_repayment_received']
                ? 'none'
                : ($fields['income_debt_mode'] ?? 'none');
            $payload['income_existing_debt_id'] = in_array($payload['income_debt_mode'] ?? '', ['existing', 'receipt'], true)
                ? ($fields['income_existing_debt_id'] ?? null)
                : null;
            $payload['income_new_is_family_debt'] = ($payload['income_debt_mode'] === 'new') ? (bool) ($fields['income_new_is_family_debt'] ?? false) : false;
            $payload['income_new_is_interfamily'] = ($payload['income_debt_mode'] === 'new') ? (bool) ($fields['income_new_is_interfamily'] ?? false) : false;
            $payload['income_new_creditor_id'] = ($payload['income_debt_mode'] === 'new' && ($payload['income_new_is_interfamily'] ?? false))
                ? ($fields['income_new_creditor_id'] ?? null)
                : null;
            $payload['income_new_creditor_name'] = ($payload['income_debt_mode'] === 'new' && ! ($payload['income_new_is_interfamily'] ?? false))
                ? ($fields['income_new_creditor_name'] ?? null)
                : null;
            $payload['income_new_description'] = ($payload['income_debt_mode'] === 'new' && ! empty($fields['income_new_description']))
                ? $fields['income_new_description']
                : null;
            $payload['income_new_interest_enabled'] = ($payload['income_debt_mode'] === 'new') ? (bool) ($fields['income_new_interest_enabled'] ?? false) : false;
            $payload['income_new_interest_rate'] = ($payload['income_debt_mode'] === 'new' && ($payload['income_new_interest_enabled'] ?? false))
                ? ($fields['income_new_interest_rate'] ?? null)
                : null;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function resolvedTagFundIdFromImportFields(array $fields): ?int
    {
        $payTowardDebt = ($fields['type'] ?? '') === 'expense' && ! empty($fields['debt_id']);
        $sendToFamilyMember = ($fields['type'] ?? '') === 'expense' && ! empty($fields['transfer_to_user_id']);
        $resolvedAdvanceFundId = ($fields['type'] === 'expense' && ! $payTowardDebt && ! $sendToFamilyMember)
            ? ($fields['advance_fund_id'] ?? null)
            : null;

        if (! empty($fields['fund_id'])) {
            return (int) $fields['fund_id'];
        }

        return $resolvedAdvanceFundId !== null ? (int) $resolvedAdvanceFundId : null;
    }

    public function dismiss(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            abort(422, 'This import is not pending.');
        }

        $pendingImport->forceFill(['status' => 'dismissed', 'dismiss_source' => 'manual'])->save();

        $merchantRaw = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $key = $this->matchingService->normalizeMerchantKey($merchantRaw);
        $rule = PlaidMerchantRule::query()
            ->where('user_id', $pendingImport->user_id)
            ->where('merchant_key', $key)
            ->first();

        if ($rule !== null) {
            $this->matchingService->recordSeen($rule);
        }

        return response()->noContent();
    }

    public function dismissAsTransfer(Request $request, PlaidPendingImport $pendingImport): Response
    {
        if ($pendingImport->user_id !== auth()->id()) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            abort(422, 'This import is not pending.');
        }

        $pendingImport->forceFill(['status' => 'dismissed', 'dismiss_source' => 'manual'])->save();

        if ($request->boolean('learn')) {
            $merchantLabel = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
            $this->matchingService->learnDismissRule($pendingImport->user_id, $merchantLabel);
        }

        return response()->noContent();
    }

    public function undoDismiss(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'dismissed' || $pendingImport->dismiss_source !== 'manual') {
            abort(422, 'This import cannot be undone.');
        }

        $pendingImport->forceFill([
            'status' => 'pending',
            'dismiss_source' => null,
        ])->save();

        $merchantLabel = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');
        $this->matchingService->deleteDismissRule($pendingImport->user_id, $merchantLabel);

        return response()->json([
            'success' => true,
            'pending_import' => $pendingImport->fresh(),
        ]);
    }

    public function undoConfirm(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'confirmed') {
            return response()->json(['message' => 'This import is not confirmed.'], 422);
        }

        $transaction = $pendingImport->transaction;
        if ($transaction === null) {
            return response()->json(['message' => 'No linked transaction found.'], 422);
        }

        $secondaryTransactions = Transaction::query()
            ->where('plaid_pending_import_id', $pendingImport->id)
            ->where('id', '!=', $transaction->id)
            ->get();

        try {
            $this->closedMonthGuard->assertTransactionMutationOpen($transaction);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        foreach ($secondaryTransactions as $secondary) {
            try {
                $this->closedMonthGuard->assertTransactionMutationOpen($secondary);
            } catch (InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        }

        DB::transaction(function () use ($pendingImport, $transaction, $secondaryTransactions): void {
            $this->repaymentService->deleteRepaymentLinks($transaction);
            $this->transactionService->deleteTransaction($transaction);

            foreach ($secondaryTransactions as $secondary) {
                if ($secondary->created_at >= $pendingImport->created_at) {
                    $this->repaymentService->deleteRepaymentLinks($secondary);
                    $this->transactionService->deleteTransaction($secondary);
                } else {
                    $secondary->forceFill([
                        'plaid_transaction_id' => null,
                        'import_source' => null,
                        'plaid_pending_import_id' => null,
                    ])->save();
                }
            }

            $pendingImport->forceFill([
                'status' => 'pending',
                'transaction_id' => null,
            ])->save();
        });

        return response()->json([
            'success' => true,
            'pending_import' => $pendingImport->fresh(),
        ]);
    }

    public function linkedTransactions(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        $transactions = Transaction::query()
            ->where('plaid_pending_import_id', $pendingImport->id)
            ->with(['category', 'debt.creditor', 'debt.debtor'])
            ->get();

        $mapped = $transactions->map(fn (Transaction $tx): array => [
            'id' => $tx->id,
            'transaction_date' => $tx->transaction_date?->format('Y-m-d'),
            'amount' => $tx->amount,
            'type' => $tx->type,
            'description' => $tx->description,
            'is_debt_payment' => (bool) $tx->is_debt_payment,
            'is_repayment_mirror' => (bool) $tx->is_repayment_mirror,
            'category' => $tx->category ? [
                'id' => $tx->category->id,
                'name' => $tx->category->name,
                'icon' => $tx->category->icon,
            ] : null,
        ])->values()->all();

        return response()->json([
            'import' => [
                'id' => $pendingImport->id,
                'status' => $pendingImport->status,
                'amount' => $pendingImport->amount,
                'date' => $pendingImport->date?->format('Y-m-d'),
                'merchant_name' => $pendingImport->merchant_name,
                'raw_name' => $pendingImport->raw_name,
            ],
            'transactions' => $mapped,
        ]);
    }

    public function ledgerLinkCandidates(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            return response()->json(['message' => 'This import is not pending.'], 422);
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json([
                'candidates' => [],
                'message' => 'You must belong to a family to link imports to existing transactions.',
            ]);
        }

        if ($pendingImport->is_transfer) {
            return response()->json([
                'candidates' => [],
                'message' => 'For transfer-style rows, use the Transfers tab.',
            ]);
        }

        $scored = $this->matchingService->findLedgerLinkCandidatesForPendingImport(
            $pendingImport,
            (int) $user->family_id,
        );

        $candidates = [];
        foreach ($scored as $row) {
            $tx = $row['transaction'];
            $candidates[] = [
                'id' => $tx->id,
                'date' => $tx->transaction_date?->format('Y-m-d'),
                'amount' => $tx->amount,
                'description' => $tx->description,
                'type' => $tx->type,
                'fund_id' => $tx->fund_id,
                'category' => $tx->category ? [
                    'id' => $tx->category->id,
                    'name' => $tx->category->name,
                    'icon' => $tx->category->icon,
                ] : null,
                'match_score' => round($row['score'], 4),
            ];
        }

        return response()->json(['candidates' => $candidates]);
    }

    public function splitLinkCandidates(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            return response()->json(['message' => 'This import is not pending.'], 422);
        }

        $amountRaw = (float) $request->query('amount', 0);
        if ($amountRaw <= 0) {
            return response()->json(['message' => 'amount query parameter must be a positive number.'], 422);
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json(['candidates' => []]);
        }

        $importDate = Carbon::parse($pendingImport->date)->startOfDay();

        $transactions = Transaction::query()
            ->where('family_id', $user->family_id)
            ->where('user_id', $pendingImport->user_id)
            ->whereNull('plaid_transaction_id')
            ->whereNull('plaid_pending_import_id')
            ->where('is_closeout_initiated', false)
            ->whereBetween('amount', [$amountRaw - 0.01, $amountRaw + 0.01])
            ->whereBetween('transaction_date', [
                $importDate->copy()->subDays(45)->toDateString(),
                $importDate->copy()->addDays(45)->toDateString(),
            ])
            ->with('category')
            ->orderByDesc('transaction_date')
            ->limit(30)
            ->get();

        $candidates = $transactions->map(fn (Transaction $tx): array => [
            'id' => $tx->id,
            'transaction_date' => $tx->transaction_date?->format('Y-m-d'),
            'amount' => $tx->amount,
            'description' => $tx->description,
            'type' => $tx->type,
            'category' => $tx->category ? [
                'id' => $tx->category->id,
                'name' => $tx->category->name,
                'icon' => $tx->category->icon,
            ] : null,
            'is_debt_payment' => (bool) $tx->is_debt_payment,
            'is_repayment_mirror' => (bool) $tx->is_repayment_mirror,
        ])->values()->all();

        return response()->json(['candidates' => $candidates]);
    }

    public function linkToLedger(LinkPlaidPendingImportRequest $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if ($pendingImport->status !== 'pending') {
            return response()->json(['message' => 'This import is not pending.'], 422);
        }

        if ($pendingImport->is_transfer) {
            return response()->json(['message' => 'Use the Transfers tab for this row.'], 422);
        }

        $user = $request->user();
        if ($user->family_id === null) {
            return response()->json(['message' => 'You must belong to a family to link imports.'], 403);
        }

        $ledgerId = (int) $request->validated('transaction_id');

        try {
            $ledger = DB::transaction(function () use ($pendingImport, $ledgerId, $user): Transaction {
                $ledger = Transaction::query()->whereKey($ledgerId)->lockForUpdate()->first();
                if ($ledger === null) {
                    throw new InvalidArgumentException('Transaction not found.');
                }

                if ((int) $ledger->family_id !== (int) $user->family_id) {
                    throw new InvalidArgumentException('That transaction is not in your family.');
                }

                if (! $this->matchingService->canLinkPendingImportToLedger($pendingImport, $ledger)) {
                    throw new InvalidArgumentException(
                        'That transaction does not match this import (same amount and type within 60 days, and not already linked to Plaid).'
                    );
                }

                $plaidTid = (string) $pendingImport->plaid_transaction_id;
                if ($plaidTid !== '') {
                    $duplicate = Transaction::query()
                        ->where('family_id', $ledger->family_id)
                        ->where('plaid_transaction_id', $plaidTid)
                        ->whereKeyNot($ledger->id)
                        ->exists();

                    if ($duplicate) {
                        throw new InvalidArgumentException('This Plaid transaction is already linked to another ledger row.');
                    }
                }

                $merchantName = (string) ($pendingImport->merchant_name ?? $pendingImport->raw_name ?? '');

                $this->matchingService->learnFromConfirmation($user->id, $merchantName, [
                    'category_id' => $ledger->category_id,
                    'type' => $ledger->type,
                    'fund_id' => $ledger->fund_id,
                    'advance_fund_id' => $ledger->advance_fund_id,
                    'exclude_from_expense_basis' => (bool) $ledger->exclude_from_expense_basis,
                    'is_necessity' => (bool) $ledger->is_necessity,
                    'is_split' => (bool) $ledger->is_split,
                    'action' => 'categorize',
                    'description' => $ledger->description,
                    'is_debt_payment' => (bool) $ledger->is_debt_payment,
                    'debt_id' => $ledger->debt_id,
                    'split_data' => $ledger->is_split ? $ledger->split_data : null,
                ]);

                $ledger->forceFill([
                    'plaid_transaction_id' => $pendingImport->plaid_transaction_id,
                    'import_source' => 'plaid',
                ])->save();

                $pendingImport->forceFill([
                    'status' => 'confirmed',
                    'transaction_id' => $ledger->id,
                ])->save();

                return $ledger->fresh();
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not link this import. Try again.'], 500);
        }

        return response()->json(
            $ledger->load(['user', 'category', 'splits.user', 'debt.creditor', 'debt.debtor', 'debt.fund'])
        );
    }

    public function sweepCandidates(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        $pendingImport->loadMissing('user');
        $familyId = $pendingImport->user?->family_id;
        if ($familyId === null) {
            return response()->json([]);
        }

        $date = Carbon::parse($pendingImport->date);
        $dateString = $date->toDateString();

        $familyUserIds = User::query()
            ->where('family_id', $familyId)
            ->pluck('id');

        $movementsQuery = FundMovement::query()
            ->where('type', 'savings_sweep')
            ->whereNull('plaid_pending_import_id')
            ->where(function ($q) use ($familyId, $familyUserIds) {
                $q->whereHas('fund', fn ($fq) => $fq->where('family_id', $familyId))
                    ->orWhereIn('user_id', $familyUserIds);
            });

        if (DB::connection()->getDriverName() === 'sqlite') {
            $movementsQuery->orderByRaw('ABS(julianday(date(created_at)) - julianday(?))', [$dateString]);
        } else {
            $movementsQuery->orderByRaw('ABS(DATEDIFF(created_at, ?))', [$dateString]);
        }

        $movements = $movementsQuery
            ->limit(30)
            ->with('fund')
            ->get();

        $payload = $movements->map(fn (FundMovement $movement): array => [
            'id' => $movement->id,
            'amount' => $movement->amount,
            'description' => $movement->description,
            'date' => $movement->created_at?->format('Y-m-d'),
            'fund_name' => $movement->fund?->name,
        ])->values()->all();

        return response()->json($payload);
    }

    public function linkToSweep(Request $request, PlaidPendingImport $pendingImport): JsonResponse
    {
        if ($pendingImport->user_id !== $request->user()->id) {
            abort(403);
        }

        if (! in_array($pendingImport->status, ['pending', 'auto_linked'], true)) {
            abort(422);
        }

        $validated = $request->validate([
            'fund_movement_id' => 'required|integer|exists:fund_movements,id',
        ]);

        $fundMovement = FundMovement::query()->with('fund')->findOrFail($validated['fund_movement_id']);

        if ($fundMovement->type !== 'savings_sweep') {
            abort(422);
        }

        if ($fundMovement->plaid_pending_import_id !== null) {
            abort(422, 'Already linked');
        }

        $pendingImport->loadMissing('user');
        $fundMovement->loadMissing('user');
        // Prefer fund.family_id; fall back to movement.user.family_id for
        // older funds where family_id was not yet set on the fund record.
        $movementFamilyId = (int) ($fundMovement->fund?->family_id
            ?? $fundMovement->user?->family_id
            ?? 0);
        $userFamilyId = (int) ($pendingImport->user?->family_id ?? 0);
        if ($movementFamilyId === 0 || $movementFamilyId !== $userFamilyId) {
            abort(403);
        }

        $fundMovement->update([
            'plaid_transaction_id' => $pendingImport->plaid_transaction_id,
            'plaid_pending_import_id' => $pendingImport->id,
        ]);

        $pendingImport->update([
            'status' => 'confirmed',
            'fund_movement_id' => $fundMovement->id,
        ]);

        return response()->json([
            'success' => true,
            'fund_movement_id' => $fundMovement->id,
        ]);
    }

    public function calibrationData(Request $request, PlaidItem $plaidItem): JsonResponse
    {
        $this->assertPlaidItemOwned($request, $plaidItem);

        $data = $this->calibrationService->buildCalibrationMatches($plaidItem);

        $matched = [];
        foreach ($data['matched'] as $row) {
            $matched[] = [
                'plaid' => $row['plaid'],
                'score' => $row['score'],
                'ledger' => $this->serializeLedgerForCalibration($row['ledger']),
            ];
        }

        $unmatchedLedger = [];
        foreach ($data['unmatched_ledger'] as $tx) {
            $unmatchedLedger[] = $this->serializeLedgerForCalibration($tx);
        }

        return response()->json([
            'matched' => $matched,
            'unmatched_plaid' => $data['unmatched_plaid'],
            'unmatched_ledger' => $unmatchedLedger,
        ]);
    }

    public function applyCalibration(ApplyPlaidCalibrationRequest $request, PlaidItem $plaidItem): JsonResponse
    {
        $this->assertPlaidItemOwned($request, $plaidItem);

        $validated = $request->validated();

        $counts = $this->calibrationService->applyCalibrationResults(
            $plaidItem,
            $validated['confirmed_pairs'],
            $validated['import_as_new'],
        );

        return response()->json($counts);
    }

    public function syncAllMonths(Request $request): JsonResponse
    {
        return $this->syncAllItemsForCalendarMonth($request, monthsAgo: 0);
    }

    public function syncAllLastMonth(Request $request): JsonResponse
    {
        return $this->syncAllItemsForCalendarMonth($request, monthsAgo: 1);
    }

    public function syncAllTwoMonthsAgo(Request $request): JsonResponse
    {
        return $this->syncAllItemsForCalendarMonth($request, monthsAgo: 2);
    }

    public function syncMonth(Request $request, PlaidItem $plaidItem): JsonResponse
    {
        return $this->syncSingleItemForCalendarMonth($request, $plaidItem, monthsAgo: 0);
    }

    public function syncLastMonth(Request $request, PlaidItem $plaidItem): JsonResponse
    {
        return $this->syncSingleItemForCalendarMonth($request, $plaidItem, monthsAgo: 1);
    }

    public function syncTwoMonthsAgo(Request $request, PlaidItem $plaidItem): JsonResponse
    {
        return $this->syncSingleItemForCalendarMonth($request, $plaidItem, monthsAgo: 2);
    }

    private function syncAllItemsForCalendarMonth(Request $request, int $monthsAgo): JsonResponse
    {
        $items = PlaidItem::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('id')
            ->get();

        $pendingCreated = 0;
        $autoCreated = 0;
        $itemsSynced = 0;
        $failedItems = [];

        foreach ($items as $plaidItem) {
            try {
                $counts = $this->syncPlaidItemForCalendarMonth($plaidItem, $monthsAgo);
                $pendingCreated += (int) ($counts['pending_created'] ?? 0);
                $autoCreated += (int) ($counts['auto_created'] ?? 0);
                $itemsSynced++;
            } catch (Throwable $e) {
                report($e);
                $failedItems[] = [
                    'id' => $plaidItem->id,
                    'institution_name' => $plaidItem->institution_name,
                    'display_name' => $plaidItem->displayLabel(),
                    'message' => $e->getMessage(),
                ];
            }
        }

        $periodLabel = $this->syncPeriodLabel($monthsAgo);

        if ($items->isNotEmpty() && $itemsSynced === 0) {
            return response()->json([
                'message' => "Failed to sync any bank for {$periodLabel}.",
                'items_synced' => 0,
                'pending_created' => 0,
                'auto_created' => 0,
                'failed_items' => $failedItems,
            ], 502);
        }

        return response()->json([
            'items_synced' => $itemsSynced,
            'pending_created' => $pendingCreated,
            'auto_created' => $autoCreated,
            'failed_items' => $failedItems,
        ]);
    }

    private function syncSingleItemForCalendarMonth(Request $request, PlaidItem $plaidItem, int $monthsAgo): JsonResponse
    {
        $this->assertPlaidItemOwned($request, $plaidItem);

        $periodLabel = $this->syncPeriodLabel($monthsAgo);

        try {
            $counts = $this->syncPlaidItemForCalendarMonth($plaidItem, $monthsAgo);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => "Failed to fetch Plaid transactions for {$periodLabel}.",
                'error' => $e->getMessage(),
            ], 502);
        }

        return response()->json($counts);
    }

    /**
     * @return array{pending_created: int, auto_created: int}
     */
    private function syncPlaidItemForCalendarMonth(PlaidItem $plaidItem, int $monthsAgo): array
    {
        $anchor = Carbon::now()->subMonthsNoOverflow($monthsAgo);
        $start = $anchor->copy()->startOfMonth()->toDateString();
        $end = $anchor->copy()->endOfMonth()->toDateString();
        $rows = $this->syncService->fetchByDateRange($plaidItem, $start, $end);

        return $this->syncService->ingestPlaidRowsAsPending($plaidItem, $rows);
    }

    private function syncPeriodLabel(int $monthsAgo): string
    {
        return match ($monthsAgo) {
            0 => 'this month',
            1 => 'last month',
            default => 'two months ago',
        };
    }

    private function assertPlaidItemOwned(Request $request, PlaidItem $plaidItem): void
    {
        if ($plaidItem->user_id !== $request->user()->id) {
            abort(403);
        }
    }

    /**
     * @return array{id: int, date: string|null, amount: mixed, description: string|null, type: string, fund_id: int|null, category: array{id: int, name: string, icon: string|null}|null}
     */
    private function serializeLedgerForCalibration(Transaction $transaction): array
    {
        $transaction->loadMissing('category');

        $category = $transaction->category;
        $categoryPayload = null;
        if ($category instanceof Category) {
            $categoryPayload = [
                'id' => $category->id,
                'name' => $category->name,
                'icon' => $category->icon,
            ];
        }

        return [
            'id' => $transaction->id,
            'date' => $transaction->transaction_date?->format('Y-m-d'),
            'amount' => $transaction->amount,
            'description' => $transaction->description,
            'type' => $transaction->type,
            'fund_id' => $transaction->fund_id,
            'category' => $categoryPayload,
        ];
    }
}
