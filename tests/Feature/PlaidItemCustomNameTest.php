<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\PlaidItem;
use App\Models\PlaidPendingImport;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaidItemCustomNameTest extends TestCase
{
    use RefreshDatabase;

    private function familyUser(): User
    {
        $family = Family::factory()->create();

        return User::factory()->create(['family_id' => $family->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function plaidItem(User $user, array $overrides = []): PlaidItem
    {
        return PlaidItem::query()->create(array_merge([
            'user_id' => $user->id,
            'item_id' => 'item-'.uniqid('', true),
            'access_token' => 'access-sandbox-test',
            'institution_id' => 'ins_chase',
            'institution_name' => 'Chase',
        ], $overrides));
    }

    public function test_owner_can_set_and_clear_a_custom_bank_name(): void
    {
        $user = $this->familyUser();
        $item = $this->plaidItem($user);

        $this->actingAs($user)->getJson('/plaid/items')
            ->assertOk()
            ->assertJsonPath('0.institution_name', 'Chase')
            ->assertJsonPath('0.custom_name', null)
            ->assertJsonPath('0.display_name', 'Chase');

        $this->actingAs($user)->putJson("/plaid/items/{$item->id}", [
            'custom_name' => '  Joint checking  ',
        ])
            ->assertOk()
            ->assertJsonPath('item.institution_name', 'Chase')
            ->assertJsonPath('item.custom_name', 'Joint checking')
            ->assertJsonPath('item.display_name', 'Joint checking');

        $this->assertSame('Joint checking', $item->fresh()->custom_name);

        $this->actingAs($user)->getJson('/plaid/items')
            ->assertOk()
            ->assertJsonPath('0.display_name', 'Joint checking');

        $this->actingAs($user)->putJson("/plaid/items/{$item->id}", [
            'custom_name' => '   ',
        ])
            ->assertOk()
            ->assertJsonPath('item.custom_name', null)
            ->assertJsonPath('item.display_name', 'Chase');
    }

    public function test_custom_name_is_rejected_when_too_long(): void
    {
        $user = $this->familyUser();
        $item = $this->plaidItem($user);

        $this->actingAs($user)->putJson("/plaid/items/{$item->id}", [
            'custom_name' => str_repeat('a', 61),
        ])->assertUnprocessable()->assertJsonValidationErrors('custom_name');

        $this->assertNull($item->fresh()->custom_name);
    }

    public function test_another_user_cannot_rename_a_bank_connection(): void
    {
        $owner = $this->familyUser();
        $item = $this->plaidItem($owner);
        $other = $this->familyUser();

        $this->actingAs($other)->putJson("/plaid/items/{$item->id}", [
            'custom_name' => 'Not yours',
        ])->assertNotFound();

        $this->assertNull($item->fresh()->custom_name);
    }

    public function test_custom_name_is_the_label_on_imports_and_transactions(): void
    {
        $user = $this->familyUser();
        $item = $this->plaidItem($user, ['custom_name' => 'Apple Card']);

        PlaidPendingImport::query()->create([
            'user_id' => $user->id,
            'plaid_item_id' => $item->id,
            'plaid_transaction_id' => 'txn-pending-name',
            'amount' => 12.5,
            'date' => now()->toDateString(),
            'merchant_name' => 'Cafe',
            'raw_name' => 'CAFE',
            'status' => 'pending',
            'is_transfer' => false,
        ]);

        $transaction = Transaction::factory()->create([
            'family_id' => $user->family_id,
            'user_id' => $user->id,
            'type' => 'expense',
            'amount' => 8.25,
            'transaction_date' => now()->toDateString(),
            'import_source' => 'plaid',
        ]);

        PlaidPendingImport::query()->create([
            'user_id' => $user->id,
            'plaid_item_id' => $item->id,
            'plaid_transaction_id' => 'txn-confirmed-name',
            'amount' => 8.25,
            'date' => now()->toDateString(),
            'merchant_name' => 'Market',
            'raw_name' => 'MARKET',
            'status' => 'confirmed',
            'transaction_id' => $transaction->id,
            'is_transfer' => false,
        ]);

        $this->actingAs($user)->getJson('/plaid/pending-imports')
            ->assertOk()
            ->assertJsonPath('pending.0.plaid_item.institution_name', 'Chase')
            ->assertJsonPath('pending.0.plaid_item.custom_name', 'Apple Card')
            ->assertJsonPath('pending.0.plaid_item.display_name', 'Apple Card');

        $this->actingAs($user)->getJson('/transactions')
            ->assertOk()
            ->assertJsonPath('0.plaid_pending_import.plaid_item.display_name', 'Apple Card')
            ->assertJsonPath('0.plaid_pending_import.plaid_item.institution_name', 'Chase');
    }
}
