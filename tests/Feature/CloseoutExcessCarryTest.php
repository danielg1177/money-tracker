<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FamilyCloseoutRule;
use App\Models\Fund;
use App\Models\FundRule;
use App\Models\MonthHardClose;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseoutExcessCarryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_family_can_pass_post_charity_excess_instead_of_applying_later_rules(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        [$family, $head, $member, $charity, $familySavings, $personalSavings] = $this->familyWithPostCharityRules();

        $this->income($family, $head, 10000, '2026-09-01');
        $this->expense($family, $head, 4000, '2026-09-05');

        $status = $this->actingAs($head)->postJson('/closeout/status', [
            'year' => 2026,
            'month' => 9,
        ])->assertOk();
        $this->assertEqualsWithDelta(5400.0, (float) $status->json('excess_available_to_carry'), 0.01);
        $this->assertSame('family_pooled', $status->json('closeout_mode'));

        $this->hardClose($head, $member, 2026, 9, true);

        $this->assertEqualsWithDelta(600.0, (float) $charity->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $familySavings->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $personalSavings->fresh()->balance, 0.01);

        $snapshot = MonthHardClose::query()->where('family_id', $family->id)->where('month', 9)->first();
        $this->assertTrue($snapshot->results_snapshot['excess']['carried']);
        $this->assertEqualsWithDelta(5400.0, (float) $snapshot->results_snapshot['excess']['amount'], 0.01);
        $this->assertEqualsWithDelta(600.0, (float) $snapshot->results_snapshot['family']['basis']['surplus_allocations_total'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $snapshot->results_snapshot['family']['basis']['remaining_allocations_total'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $snapshot->results_snapshot['family']['basis']['leftover'], 0.01);

        $this->income($family, $head, 8000, '2026-10-01');
        $this->expense($family, $head, 3000, '2026-10-04');

        $october = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $basis = $october->json('closeout_preview.family.basis');
        $this->assertEqualsWithDelta(5400.0, (float) $basis['excess_brought_forward'], 0.01);
        $this->assertEqualsWithDelta(5000.0, (float) $basis['charity_base'], 0.01);
        $this->assertEqualsWithDelta(500.0, (float) $basis['surplus_allocations_total'], 0.01);
        $this->assertEqualsWithDelta(9900.0, (float) $basis['remaining_after_charity'], 0.01);
        $this->assertEqualsWithDelta(4950.0, (float) $basis['remaining_allocations_total'], 0.01);

        $this->hardClose($head, $member, 2026, 10, false);

        $this->assertEqualsWithDelta(1100.0, (float) $charity->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(4950.0, (float) $familySavings->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(4950.0, (float) $personalSavings->fresh()->balance, 0.01);
    }

    public function test_default_hard_close_still_applies_rules_after_charity(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        [$family, $head, $member, $charity, $familySavings, $personalSavings] = $this->familyWithPostCharityRules();

        $this->income($family, $head, 10000, '2026-09-01');
        $this->expense($family, $head, 4000, '2026-09-05');

        $this->hardClose($head, $member, 2026, 9, false);

        $this->assertEqualsWithDelta(600.0, (float) $charity->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(2700.0, (float) $familySavings->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(2700.0, (float) $personalSavings->fresh()->balance, 0.01);

        $october = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $october->json('closeout_preview.family.basis.excess_brought_forward'), 0.01);
    }

    public function test_brought_forward_excess_covers_a_short_month_without_another_charity_cut(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        [$family, $head, $member, $charity] = $this->familyWithPostCharityRules();

        $this->income($family, $head, 10000, '2026-09-01');
        $this->expense($family, $head, 4000, '2026-09-05');
        $this->hardClose($head, $member, 2026, 9, true);

        $this->income($family, $head, 1000, '2026-10-01');
        $this->expense($family, $head, 2500, '2026-10-04');

        $october = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $basis = $october->json('closeout_preview.family.basis');
        $this->assertEqualsWithDelta(0.0, (float) $basis['charity_base'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $basis['surplus_allocations_total'], 0.01);
        $this->assertEqualsWithDelta(3900.0, (float) $basis['remaining_after_charity'], 0.01);
        $this->assertEqualsWithDelta(1950.0, (float) $basis['remaining_allocations_total'], 0.01);
        $this->assertEqualsWithDelta(600.0, (float) $charity->fresh()->balance, 0.01);
    }

    public function test_classic_carry_keeps_gross_rules_and_holds_the_remaining_pool(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        $family = Family::factory()->create();
        $user = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'head_of_household',
        ]);
        $grossFund = Fund::factory()->create([
            'user_id' => $user->id,
            'name' => 'Tithe',
            'balance' => 0,
        ]);
        $remainingFund = Fund::factory()->create([
            'user_id' => $user->id,
            'name' => 'Savings',
            'balance' => 0,
        ]);
        $this->fundRule($user, $grossFund, 'Tithe 10', 'gross_income', 10, 1);
        $this->fundRule($user, $remainingFund, 'Save rest', 'remaining', 100, 2);

        $this->income($family, $user, 5000, '2026-09-01');
        $this->expense($family, $user, 1000, '2026-09-05');

        $this->actingAs($user)->postJson('/closeout/soft-close', [
            'year' => 2026,
            'month' => 9,
            'carry_excess_forward' => true,
        ])->assertOk();

        $this->assertEqualsWithDelta(500.0, (float) $grossFund->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $remainingFund->fresh()->balance, 0.01);

        $closed = $this->actingAs($user)->getJson('/month-summary?year=2026&month=9')->assertOk();
        $this->assertEqualsWithDelta(3500.0, (float) $closed->json('rule_preview.basis.excess_carried_forward'), 0.01);
        $this->assertEqualsWithDelta(3500.0, (float) $closed->json('rule_preview.basis.remaining_after_expenses'), 0.01);

        $this->income($family, $user, 4000, '2026-10-01');
        $this->expense($family, $user, 1000, '2026-10-04');

        $october = $this->actingAs($user)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(3500.0, (float) $october->json('rule_preview.basis.excess_brought_forward'), 0.01);
        $this->assertEqualsWithDelta(400.0, (float) $october->json('rule_preview.basis.gross_taken_from_pool'), 0.01);
        $this->assertEqualsWithDelta(6100.0, (float) $october->json('rule_preview.basis.remaining_after_expenses'), 0.01);
        $this->assertEqualsWithDelta(6100.0, (float) $october->json('closeout_preview.excess.available'), 0.01);
    }

    public function test_mode_switch_splits_or_sums_carried_excess(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        [$family, $head, $member] = $this->familyWithPostCharityRules();
        $this->income($family, $head, 10000, '2026-09-01');
        $this->expense($family, $head, 4000, '2026-09-05');
        $this->hardClose($head, $member, 2026, 9, true);

        $family->update(['closeout_mode' => 'classic']);
        $head->unsetRelation('family');
        $member->unsetRelation('family');

        $headOctober = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $memberOctober = $this->actingAs($member)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(2700.0, (float) $headOctober->json('rule_preview.basis.excess_brought_forward'), 0.01);
        $this->assertEqualsWithDelta(2700.0, (float) $memberOctober->json('rule_preview.basis.excess_brought_forward'), 0.01);

        $classic = Family::factory()->create();
        $personA = User::factory()->create([
            'family_id' => $classic->id,
            'role' => 'head_of_household',
        ]);
        $personB = User::factory()->create([
            'family_id' => $classic->id,
            'role' => 'member',
        ]);
        $fundA = Fund::factory()->create(['user_id' => $personA->id, 'balance' => 0]);
        $fundB = Fund::factory()->create(['user_id' => $personB->id, 'balance' => 0]);
        $this->fundRule($personA, $fundA, 'Save A', 'remaining', 100, 1);
        $this->fundRule($personB, $fundB, 'Save B', 'remaining', 100, 1);
        $this->income($classic, $personA, 2000, '2026-09-02');
        $this->income($classic, $personB, 1000, '2026-09-02');
        $this->hardClose($personA, $personB, 2026, 9, true);

        $classic->update(['closeout_mode' => 'family_pooled']);
        $personA->unsetRelation('family');

        $pooled = $this->actingAs($personA)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(3000.0, (float) $pooled->json('closeout_preview.family.basis.excess_brought_forward'), 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $fundA->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $fundB->fresh()->balance, 0.01);
    }

    public function test_undo_drops_carried_excess_for_later_open_months(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12, 0, 0));

        [$family, $head, $member] = $this->familyWithPostCharityRules();
        $this->income($family, $head, 10000, '2026-09-01');
        $this->expense($family, $head, 4000, '2026-09-05');
        $this->hardClose($head, $member, 2026, 9, true);

        $october = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(5400.0, (float) $october->json('closeout_preview.family.basis.excess_brought_forward'), 0.01);

        $this->actingAs($head)->postJson('/closeout/undo-hard-close', [
            'year' => 2026,
            'month' => 9,
        ])->assertOk();

        $octoberAfterUndo = $this->actingAs($head)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $octoberAfterUndo->json('closeout_preview.family.basis.excess_brought_forward'), 0.01);

        $legacyFamily = Family::factory()->create(['closeout_mode' => 'family_pooled']);
        $legacyUser = User::factory()->create([
            'family_id' => $legacyFamily->id,
            'role' => 'head_of_household',
        ]);
        MonthHardClose::query()->create([
            'family_id' => $legacyFamily->id,
            'year' => 2026,
            'month' => 9,
            'closed_at' => now(),
            'closed_by_user_id' => $legacyUser->id,
            'closeout_mode' => 'family_pooled',
            'settings_snapshot' => ['version' => 1],
            'results_snapshot' => ['mode' => 'family_pooled', 'family' => null, 'members' => []],
        ]);

        $legacyOctober = $this->actingAs($legacyUser)->getJson('/month-summary?year=2026&month=10')->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $legacyOctober->json('closeout_preview.family.basis.excess_brought_forward'), 0.01);
    }

    /**
     * @return array{0: Family, 1: User, 2: User, 3: Fund, 4: Fund, 5: Fund}
     */
    private function familyWithPostCharityRules(): array
    {
        $family = Family::factory()->create(['closeout_mode' => 'family_pooled']);
        $head = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'head_of_household',
        ]);
        $member = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'member',
        ]);
        $charity = Fund::factory()->create([
            'user_id' => $head->id,
            'family_id' => $family->id,
            'name' => 'Charity',
            'balance' => 0,
        ]);
        $familySavings = Fund::factory()->create([
            'user_id' => $head->id,
            'family_id' => $family->id,
            'name' => 'Family savings',
            'balance' => 0,
        ]);
        $personalSavings = Fund::factory()->create([
            'user_id' => $head->id,
            'name' => 'Personal savings',
            'balance' => 0,
        ]);

        FamilyCloseoutRule::query()->create([
            'family_id' => $family->id,
            'name' => 'Charity 10',
            'order' => 1,
            'is_active' => true,
            'stage' => 'surplus',
            'allocation_type' => 'percentage',
            'amount' => 10,
            'destination_type' => 'fund',
            'destination_id' => $charity->id,
        ]);
        FamilyCloseoutRule::query()->create([
            'family_id' => $family->id,
            'name' => 'Family half',
            'order' => 2,
            'is_active' => true,
            'stage' => 'remaining_after_charity',
            'allocation_type' => 'percentage',
            'amount' => 50,
            'destination_type' => 'fund',
            'destination_id' => $familySavings->id,
        ]);
        $this->fundRule($head, $personalSavings, 'Save leftover', 'remaining', 100, 1);

        return [$family, $head, $member, $charity, $familySavings, $personalSavings];
    }

    private function fundRule(User $user, Fund $fund, string $name, string $base, float $amount, int $order): void
    {
        FundRule::query()->create([
            'user_id' => $user->id,
            'fund_id' => $fund->id,
            'name' => $name,
            'order' => $order,
            'allocation_type' => 'percentage',
            'amount' => $amount,
            'allocation_base' => $base,
            'is_active' => true,
            'destination_type' => 'fund',
            'destination_id' => $fund->id,
        ]);
    }

    private function income(Family $family, User $user, float $amount, string $date): void
    {
        Transaction::query()->create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'type' => 'income',
            'amount' => $amount,
            'transaction_date' => $date,
            'is_split' => false,
        ]);
    }

    private function expense(Family $family, User $user, float $amount, string $date): void
    {
        Transaction::query()->create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'type' => 'expense',
            'amount' => $amount,
            'transaction_date' => $date,
            'is_split' => false,
            'is_necessity' => true,
        ]);
    }

    private function hardClose(User $head, User $member, int $year, int $month, bool $carryExcessForward): void
    {
        $this->actingAs($head)->postJson('/closeout/soft-close', [
            'year' => $year,
            'month' => $month,
        ])->assertOk();
        $this->actingAs($member)->postJson('/closeout/soft-close', [
            'year' => $year,
            'month' => $month,
        ])->assertOk();
        $this->actingAs($head)->postJson('/closeout/hard-close', [
            'year' => $year,
            'month' => $month,
            'carry_excess_forward' => $carryExcessForward,
        ])->assertOk();
    }
}
