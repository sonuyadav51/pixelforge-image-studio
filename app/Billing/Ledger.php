<?php

namespace App\Billing;

use App\Enums\LedgerType;
use App\Models\CreditLedgerEntry;
use App\Models\Generation;
use App\Models\User;
use App\Support\Nanodollars;
use Illuminate\Support\Facades\DB;

/**
 * User credit, as an append-only list of movements in nanodollars.
 *
 * A generation's money moves like a card payment:
 *   submit:    hold    -max estimate   (so you cannot start more than you can pay for)
 *   succeeded: release +max estimate, charge -actual cost
 *   failed:    release +max estimate   (net zero: failed generations are free)
 */
final class Ledger
{
    public function balance(User $user): int
    {
        return (int) CreditLedgerEntry::query()->where('user_id', $user->id)->sum('amount');
    }

    /**
     * Credit reserved by images still in progress (holds not yet released), in nanodollars.
     */
    public function reserved(User $user): int
    {
        return (int) -CreditLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('type', LedgerType::Hold)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('credit_ledger as released')
                ->whereColumn('released.generation_id', 'credit_ledger.generation_id')
                ->where('released.type', LedgerType::Release->value))
            ->sum('amount');
    }

    public function addCredit(User $user, int $amount, LedgerType $type, string $description): void
    {
        CreditLedgerEntry::create([
            'user_id' => $user->id,
            'type' => $type,
            'amount' => $amount,
            'description' => $description,
        ]);
    }

    /**
     * Reserve the most this generation can cost. Returns false when the balance is too low.
     *
     * Locks the user row so two submits at the same moment cannot both spend the same credit.
     */
    public function hold(Generation $generation): bool
    {
        return DB::transaction(function () use ($generation): bool {
            User::query()->whereKey($generation->user_id)->lockForUpdate()->first();

            $user = $generation->user;
            if ($this->balance($user) < $generation->estimated_max_charge) {
                return false;
            }

            $this->record($generation, LedgerType::Hold, -$generation->estimated_max_charge, 'Reserved until the image is ready');

            return true;
        });
    }

    /**
     * Settle a succeeded generation: give back the hold, take the actual charge.
     * Call inside the transaction that marks the generation succeeded.
     */
    public function settle(Generation $generation, int $charge): void
    {
        $this->releaseHold($generation);
        $this->record($generation, LedgerType::Charge, -$charge, 'Image generated: '.Nanodollars::toDollars($charge).' USD');
    }

    /**
     * Give back the hold of a generation that failed or was never accepted.
     */
    public function releaseHold(Generation $generation): void
    {
        // Database drivers may return bigint as a string.
        $hold = CreditLedgerEntry::query()
            ->where('generation_id', $generation->id)
            ->where('type', LedgerType::Hold)
            ->value('amount');

        $alreadyReleased = CreditLedgerEntry::query()
            ->where('generation_id', $generation->id)
            ->where('type', LedgerType::Release)
            ->exists();

        // Idempotent: a generation revived after a local failure has its hold back already.
        if ($hold !== null && ! $alreadyReleased) {
            $this->record($generation, LedgerType::Release, -(int) $hold, 'Reservation released');
        }
    }

    private function record(Generation $generation, LedgerType $type, int $amount, string $description): void
    {
        // The unique (generation_id, type) index makes a second hold, release or charge fail.
        CreditLedgerEntry::create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => $type,
            'amount' => $amount,
            'description' => $description,
        ]);
    }
}
