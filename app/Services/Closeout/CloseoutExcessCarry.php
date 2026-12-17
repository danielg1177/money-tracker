<?php

namespace App\Services\Closeout;

use App\Models\Family;
use App\Models\MonthHardClose;
use App\Models\User;
use Carbon\Carbon;

class CloseoutExcessCarry
{
    public function broughtForwardForFamily(Family $family, int $year, int $month): float
    {
        $excess = $this->previousExcess($family, $year, $month);
        if ($excess === null) {
            return 0.0;
        }

        if (($excess['mode'] ?? null) === CloseoutMode::FamilyPooled) {
            return round((float) ($excess['amount'] ?? 0), 2);
        }

        return round(array_sum($this->memberAmounts($excess)), 2);
    }

    public function broughtForwardForUser(User $user, int $year, int $month): float
    {
        if (! $user->family_id) {
            return 0.0;
        }

        $family = $user->relationLoaded('family') ? $user->family : $user->family()->first();
        if (! $family) {
            return 0.0;
        }

        $excess = $this->previousExcess($family, $year, $month);
        if ($excess === null) {
            return 0.0;
        }

        if (($excess['mode'] ?? null) === CloseoutMode::FamilyPooled) {
            $family->loadMissing('users');
            $memberCount = max(1, $family->users->count());

            return round(((float) ($excess['amount'] ?? 0)) / $memberCount, 2);
        }

        return round((float) ($this->memberAmounts($excess)[(string) $user->id] ?? 0), 2);
    }

    /**
     * @param  array<string, float>  $memberAmounts
     * @return array{mode: string, amount: float, brought_forward: float, available: float, carried: bool, members: array<string, float>}
     */
    public function snapshot(string $mode, float $amount, float $broughtForward, float $available, bool $carried, array $memberAmounts): array
    {
        return [
            'mode' => $mode,
            'amount' => round(max(0.0, $amount), 2),
            'brought_forward' => round(max(0.0, $broughtForward), 2),
            'available' => round(max(0.0, $available), 2),
            'carried' => $carried && $amount > 0.004,
            'members' => $memberAmounts,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousExcess(Family $family, int $year, int $month): ?array
    {
        $previous = Carbon::create($year, $month, 1)->subMonth();
        $hardClose = MonthHardClose::query()
            ->where('family_id', $family->id)
            ->where('year', $previous->year)
            ->where('month', $previous->month)
            ->first();

        $excess = $hardClose?->results_snapshot['excess'] ?? null;

        return is_array($excess) ? $excess : null;
    }

    /**
     * @param  array<string, mixed>  $excess
     * @return array<string, float>
     */
    private function memberAmounts(array $excess): array
    {
        $members = $excess['members'] ?? [];
        if (! is_array($members)) {
            return [];
        }

        $amounts = [];
        foreach ($members as $userId => $amount) {
            $amounts[(string) $userId] = round((float) $amount, 2);
        }

        return $amounts;
    }
}
