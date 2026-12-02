<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\PlaidItem;
use App\Models\PlaidPendingImport;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PlaidTransactionSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlaidIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'plaid.client_id' => 'test_client',
            'plaid.secret' => 'test_secret',
            'plaid.base_url' => 'https://sandbox.plaid.com',
            'plaid.api_version' => '2020-09-14',
            'plaid.transactions_days_requested' => 90,
        ]);
    }

    private function familyUser(): User
    {
        $family = Family::factory()->create();

        return User::factory()->create(['family_id' => $family->id]);
    }

    public function test_link_token_returns_503_when_plaid_not_configured(): void
    {
        config(['plaid.client_id' => null, 'plaid.secret' => null]);

        $user = $this->familyUser();
        $this->actingAs($user)->getJson('/plaid/link-token')->assertStatus(503);
    }

    public function test_link_token_returns_token_from_plaid(): void
    {
        Http::fake([
            'https://sandbox.plaid.com/link/token/create' => Http::response([
                'link_token' => 'link-sandbox-test',
            ], 200),
        ]);

        $user = $this->familyUser();
        $this->actingAs($user)->getJson('/plaid/link-token')
            ->assertOk()
            ->assertJson(['link_token' => 'link-sandbox-test']);
    }

    public function test_link_token_create_sends_financekit_supported_when_enabled(): void
    {
        config(['plaid.financekit_supported' => true]);

        Http::fake(function (Request $request) {
            if (! str_contains($request->url(), 'link/token/create')) {
                return Http::response([], 404);
            }
            $body = json_decode($request->body(), true);
            $this->assertIsArray($body);
            $this->assertTrue($body['financekit_supported'] ?? false);

            return Http::response(['link_token' => 'link-fk-on'], 200);
        });

        $user = $this->familyUser();
        $this->actingAs($user)->getJson('/plaid/link-token')
            ->assertOk()
            ->assertJson(['link_token' => 'link-fk-on']);
    }

    public function test_link_token_create_omits_financekit_supported_when_disabled(): void
    {
        config(['plaid.financekit_supported' => false]);

        Http::fake(function (Request $request) {
            if (! str_contains($request->url(), 'link/token/create')) {
                return Http::response([], 404);
            }
            $body = json_decode($request->body(), true);
            $this->assertIsArray($body);
            $this->assertArrayNotHasKey('financekit_supported', $body);

            return Http::response(['link_token' => 'link-fk-off'], 200);
        });

        $user = $this->familyUser();
        $this->actingAs($user)->getJson('/plaid/link-token')
            ->assertOk()
            ->assertJson(['link_token' => 'link-fk-off']);
    }

    public function test_exchange_creates_item_and_returns_pull_payload_without_creating_ledger_transactions(): void
    {
        Http::fake([
            'https://sandbox.plaid.com/item/public_token/exchange' => Http::response([
                'access_token' => 'access-sandbox-xxx',
                'item_id' => 'item-123',
            ], 200),
            'https://sandbox.plaid.com/item/get' => Http::response([
                'item' => ['institution_id' => 'ins_109508'],
            ], 200),
            'https://sandbox.plaid.com/institutions/get_by_id' => Http::response([
                'institution' => ['name' => 'First Platypus Bank'],
            ], 200),
            'https://sandbox.plaid.com/transactions/sync' => Http::response([
                'added' => [
                    [
                        'transaction_id' => 'txn-plaid-1',
                        'account_id' => 'acc1',
                        'amount' => 25.5,
                        'date' => '2026-05-02',
                        'pending' => false,
                        'name' => 'STORE',
                        'merchant_name' => 'Test Merchant',
                    ],
                ],
                'modified' => [],
                'removed' => [],
                'has_more' => false,
                'next_cursor' => 'cursor-next',
            ], 200),
        ]);

        $user = $this->familyUser();

        $response = $this->actingAs($user)->postJson('/plaid/exchange', [
            'public_token' => 'public-sandbox-xxx',
        ]);

        $response->assertCreated()
            ->assertJsonPath('pull.counts.added', 1)
            ->assertJsonPath('pull.added.0.transaction_id', 'txn-plaid-1');

        $this->assertDatabaseHas('plaid_items', [
            'user_id' => $user->id,
            'item_id' => 'item-123',
        ]);

        $this->assertSame(0, Transaction::query()->count());

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-plaid-1',
            'status' => 'pending',
        ]);
    }

    public function test_webhook_triggers_pull_for_matching_item_without_creating_ledger_transactions(): void
    {
        Http::fake([
            'https://sandbox.plaid.com/transactions/sync' => Http::response([
                'added' => [
                    [
                        'transaction_id' => 'txn-webhook-1',
                        'account_id' => 'acc1',
                        'amount' => -10,
                        'date' => '2026-05-03',
                        'pending' => false,
                        'name' => 'DEPOSIT',
                    ],
                ],
                'modified' => [],
                'removed' => [],
                'has_more' => false,
                'next_cursor' => 'c2',
            ], 200),
        ]);

        $user = $this->familyUser();
        PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-wh',
            'access_token' => 'access-test',
        ]);

        $this->postJson('/plaid/webhook', [
            'webhook_type' => 'TRANSACTIONS',
            'webhook_code' => 'SYNC_UPDATES_AVAILABLE',
            'item_id' => 'item-wh',
        ])->assertOk();

        $this->assertSame(0, Transaction::query()->count());

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-webhook-1',
            'status' => 'pending',
        ]);
    }

    public function test_fetch_by_date_range_paginates_transactions_get(): void
    {
        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => Http::sequence()
                ->push([
                    'transactions' => [
                        ['transaction_id' => 't1', 'amount' => 1, 'date' => '2026-01-05'],
                    ],
                    'total_transactions' => 2,
                ], 200)
                ->push([
                    'transactions' => [
                        ['transaction_id' => 't2', 'amount' => 2, 'date' => '2026-01-06'],
                    ],
                    'total_transactions' => 2,
                ], 200),
        ]);

        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-date-range',
            'access_token' => 'access-range',
        ]);

        $sync = app(PlaidTransactionSyncService::class);
        $rows = $sync->fetchByDateRange($item, '2026-01-01', '2026-01-31');

        $this->assertCount(2, $rows);
        $this->assertSame('t1', $rows[0]['transaction_id']);
        $this->assertSame('t2', $rows[1]['transaction_id']);
    }

    public function test_user_without_family_can_exchange_when_plaid_is_configured(): void
    {
        Http::fake([
            'https://sandbox.plaid.com/item/public_token/exchange' => Http::response([
                'access_token' => 'access-x',
                'item_id' => 'item-x',
            ], 200),
            'https://sandbox.plaid.com/item/get' => Http::response([
                'item' => ['institution_id' => null],
            ], 200),
            'https://sandbox.plaid.com/transactions/sync' => Http::response([
                'added' => [],
                'modified' => [],
                'removed' => [],
                'has_more' => false,
                'next_cursor' => 'c0',
            ], 200),
        ]);

        $user = User::factory()->create(['family_id' => null]);
        $this->actingAs($user)->postJson('/plaid/exchange', [
            'public_token' => 'public-x',
        ])->assertCreated();

        $this->assertDatabaseHas('plaid_items', [
            'user_id' => $user->id,
            'item_id' => 'item-x',
        ]);
    }

    public function test_pending_imports_count_only_returns_pending_row_count(): void
    {
        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-count',
            'access_token' => 'tok-count',
        ]);

        foreach (['tid-a', 'tid-b'] as $tid) {
            PlaidPendingImport::query()->create([
                'user_id' => $user->id,
                'plaid_item_id' => $item->id,
                'plaid_transaction_id' => $tid,
                'amount' => 1,
                'date' => '2026-05-01',
                'raw_name' => 'x',
                'suggested_type' => 'expense',
                'suggested_exclude_from_expense_basis' => false,
                'confidence_score' => 0,
                'status' => 'pending',
                'raw_payload' => [],
            ]);
        }

        PlaidPendingImport::query()->create([
            'user_id' => $user->id,
            'plaid_item_id' => $item->id,
            'plaid_transaction_id' => 'tid-dismissed',
            'amount' => 1,
            'date' => '2026-05-01',
            'raw_name' => 'x',
            'suggested_type' => 'expense',
            'suggested_exclude_from_expense_basis' => false,
            'confidence_score' => 0,
            'status' => 'dismissed',
            'raw_payload' => [],
        ]);

        $this->actingAs($user)->getJson('/plaid/pending-imports?count_only=1')
            ->assertOk()
            ->assertJson(['count' => 2]);
    }

    public function test_sync_all_months_fetches_current_month_for_each_linked_item(): void
    {
        Carbon::setTestNow('2026-05-15 12:00:00');

        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => function (Request $request) {
                $body = $request->data();
                $token = $body['access_token'] ?? '';
                $txnId = match ($token) {
                    'access-bank-a' => 'txn-sync-all-a',
                    'access-bank-b' => 'txn-sync-all-b',
                    default => 'txn-unknown',
                };

                return Http::response([
                    'transactions' => [
                        [
                            'transaction_id' => $txnId,
                            'amount' => 12.34,
                            'date' => '2026-05-10',
                            'merchant_name' => 'Test Merchant',
                        ],
                    ],
                    'total_transactions' => 1,
                ], 200);
            },
        ]);

        $user = $this->familyUser();
        PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-a',
            'access_token' => 'access-bank-a',
            'institution_name' => 'Bank A',
        ]);
        PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-b',
            'access_token' => 'access-bank-b',
            'institution_name' => 'Bank B',
        ]);

        $otherUser = $this->familyUser();
        PlaidItem::query()->create([
            'user_id' => $otherUser->id,
            'item_id' => 'item-other',
            'access_token' => 'access-other',
        ]);

        $response = $this->actingAs($user)->postJson('/plaid/sync-month')->assertOk();

        $response->assertJson([
            'items_synced' => 2,
            'pending_created' => 2,
            'auto_created' => 0,
            'failed_items' => [],
        ]);

        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), '/transactions/get')) {
                return false;
            }
            $body = $request->data();

            return ($body['start_date'] ?? null) === '2026-05-01'
                && ($body['end_date'] ?? null) === '2026-05-31';
        });

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-sync-all-a',
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-sync-all-b',
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-unknown',
        ]);

        Carbon::setTestNow();
    }

    public function test_sync_all_months_with_no_items_returns_zero_counts(): void
    {
        $user = $this->familyUser();

        $this->actingAs($user)->postJson('/plaid/sync-month')
            ->assertOk()
            ->assertJson([
                'items_synced' => 0,
                'pending_created' => 0,
                'auto_created' => 0,
                'failed_items' => [],
            ]);
    }

    public function test_sync_all_last_month_uses_previous_calendar_month(): void
    {
        Carbon::setTestNow('2026-05-15 12:00:00');

        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => Http::response([
                'transactions' => [
                    [
                        'transaction_id' => 'txn-last-month-1',
                        'amount' => 9.99,
                        'date' => '2026-04-12',
                        'merchant_name' => 'April Merchant',
                    ],
                ],
                'total_transactions' => 1,
            ], 200),
        ]);

        $user = $this->familyUser();
        PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-last-month',
            'access_token' => 'access-last-month',
        ]);

        $this->actingAs($user)->postJson('/plaid/sync-last-month')
            ->assertOk()
            ->assertJson([
                'items_synced' => 1,
                'pending_created' => 1,
                'auto_created' => 0,
                'failed_items' => [],
            ]);

        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), '/transactions/get')) {
                return false;
            }
            $body = $request->data();

            return ($body['start_date'] ?? null) === '2026-04-01'
                && ($body['end_date'] ?? null) === '2026-04-30';
        });

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-last-month-1',
            'status' => 'pending',
        ]);

        Carbon::setTestNow();
    }

    public function test_sync_last_month_for_single_item(): void
    {
        Carbon::setTestNow('2026-05-15 12:00:00');

        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => Http::response([
                'transactions' => [
                    [
                        'transaction_id' => 'txn-item-last-month',
                        'amount' => 4.5,
                        'date' => '2026-04-20',
                    ],
                ],
                'total_transactions' => 1,
            ], 200),
        ]);

        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-single-last',
            'access_token' => 'access-single-last',
        ]);

        $this->actingAs($user)->postJson("/plaid/items/{$item->id}/sync-last-month")
            ->assertOk()
            ->assertJson([
                'pending_created' => 1,
                'auto_created' => 0,
            ]);

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-item-last-month',
            'status' => 'pending',
        ]);

        Carbon::setTestNow();
    }

    public function test_sync_all_two_months_ago_uses_that_calendar_month(): void
    {
        Carbon::setTestNow('2026-05-15 12:00:00');

        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => Http::response([
                'transactions' => [
                    [
                        'transaction_id' => 'txn-two-months-1',
                        'amount' => 8.25,
                        'date' => '2026-03-04',
                        'merchant_name' => 'March Merchant',
                    ],
                ],
                'total_transactions' => 1,
            ], 200),
        ]);

        $user = $this->familyUser();
        PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-two-months',
            'access_token' => 'access-two-months',
        ]);

        $this->actingAs($user)->postJson('/plaid/sync-two-months-ago')
            ->assertOk()
            ->assertJson([
                'items_synced' => 1,
                'pending_created' => 1,
                'auto_created' => 0,
                'failed_items' => [],
            ]);

        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), '/transactions/get')) {
                return false;
            }
            $body = $request->data();

            return ($body['start_date'] ?? null) === '2026-03-01'
                && ($body['end_date'] ?? null) === '2026-03-31';
        });

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-two-months-1',
            'status' => 'pending',
        ]);

        Carbon::setTestNow();
    }

    public function test_sync_two_months_ago_for_single_item(): void
    {
        Carbon::setTestNow('2026-05-15 12:00:00');

        Http::fake([
            'https://sandbox.plaid.com/transactions/get' => Http::response([
                'transactions' => [
                    [
                        'transaction_id' => 'txn-item-two-months',
                        'amount' => 3.25,
                        'date' => '2026-03-18',
                    ],
                ],
                'total_transactions' => 1,
            ], 200),
        ]);

        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-single-two-months',
            'access_token' => 'access-single-two-months',
        ]);

        $this->actingAs($user)->postJson("/plaid/items/{$item->id}/sync-two-months-ago")
            ->assertOk()
            ->assertJson([
                'pending_created' => 1,
                'auto_created' => 0,
            ]);

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-item-two-months',
            'status' => 'pending',
        ]);

        Carbon::setTestNow();
    }

    public function test_ingest_skips_plaid_rows_that_are_still_pending(): void
    {
        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-skip-pending',
            'access_token' => 'access-skip-pending',
        ]);

        $sync = app(PlaidTransactionSyncService::class);
        $counts = $sync->ingestPlaidRowsAsPending($item, [
            [
                'transaction_id' => 'txn-still-pending',
                'amount' => 11.11,
                'date' => '2026-05-10',
                'pending' => true,
                'merchant_name' => 'Pending Store',
            ],
            [
                'transaction_id' => 'txn-posted',
                'amount' => 22.22,
                'date' => '2026-05-10',
                'pending' => false,
                'merchant_name' => 'Posted Store',
            ],
        ]);

        $this->assertSame(1, $counts['pending_created']);
        $this->assertSame(0, $counts['auto_created']);
        $this->assertDatabaseMissing('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-still-pending',
        ]);
        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-posted',
            'status' => 'pending',
        ]);
    }

    public function test_modified_posted_row_is_ingested_when_pending_was_skipped(): void
    {
        $user = $this->familyUser();
        $item = PlaidItem::query()->create([
            'user_id' => $user->id,
            'item_id' => 'item-pending-then-posted',
            'access_token' => 'access-pending-then-posted',
        ]);

        $sync = app(PlaidTransactionSyncService::class);

        $sync->processSyncedTransactions($item, [
            [
                'transaction_id' => 'txn-same-id',
                'amount' => 15,
                'date' => '2026-05-10',
                'pending' => true,
                'merchant_name' => 'Same Id Store',
            ],
        ], [], []);

        $this->assertDatabaseMissing('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-same-id',
        ]);

        $sync->processSyncedTransactions($item, [], [
            [
                'transaction_id' => 'txn-same-id',
                'amount' => 15,
                'date' => '2026-05-11',
                'pending' => false,
                'merchant_name' => 'Same Id Store',
            ],
        ], []);

        $this->assertDatabaseHas('plaid_pending_imports', [
            'plaid_transaction_id' => 'txn-same-id',
            'status' => 'pending',
        ]);
    }
}
