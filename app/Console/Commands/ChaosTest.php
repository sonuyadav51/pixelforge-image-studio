<?php

namespace App\Console\Commands;

use App\Actions\CreateGeneration;
use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Nanodollars;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Sends one generation per Pixelforge test keyword, waits for them to finish, and prints
 * each final status and cost. Needs the queue worker and the webhook URL (or the poller).
 */
#[Signature('pixelforge:chaos {email : User who pays for the test images} {--wait=180 : Seconds to wait for final states}')]
#[Description('Run the Pixelforge test keywords end to end and report states and costs')]
class ChaosTest extends Command
{
    /** Keyword => what should happen. */
    private const CASES = [
        '[succeed]' => 'succeeded, charged once',
        '[duplicate]' => 'succeeded, charged once (every webhook arrives twice)',
        '[fail]' => 'failed, free',
        '[blocked]' => 'failed at submit (content policy), free',
        '[slow]' => 'succeeded after 60 to 90 seconds',
    ];

    public function handle(CreateGeneration $create, Ledger $ledger): int
    {
        $user = User::query()->where('email', $this->argument('email'))->firstOrFail();
        $balanceBefore = $ledger->balance($user);

        /** @var Collection<string, Generation> $generations */
        $generations = collect(self::CASES)->map(fn (string $expected, string $keyword) => $create->handle(
            $user, "Chaos test {$keyword}: a red bicycle in the rain", '1024x1024', 'low',
        ));
        $this->info('Sent '.$generations->count().' generations. Waiting for final states...');

        $deadline = now()->addSeconds((int) $this->option('wait'));
        while (now()->lt($deadline) && $generations->contains(fn (Generation $g) => ! $g->refresh()->status->isFinal())) {
            sleep(3);
        }

        $this->table(['Keyword', 'Expected', 'Status', 'Charged', 'Error'], $generations->map(fn (Generation $g, string $keyword) => [
            $keyword,
            self::CASES[$keyword],
            $g->status->value,
            $g->charged === null ? '-' : Nanodollars::toDollars($g->charged),
            $g->error_code ?? '-',
        ])->values()->all());

        $charged = (int) $generations->sum('charged');
        $spent = $balanceBefore - $ledger->balance($user);
        $pending = $generations->filter(fn (Generation $g) => $g->status !== GenerationStatus::Succeeded && $g->status !== GenerationStatus::Failed)->count();

        $this->line('Sum of charges:   '.Nanodollars::toDollars($charged));
        $this->line('Balance went down: '.Nanodollars::toDollars($spent));

        if ($pending > 0) {
            $this->warn("{$pending} generation(s) not final yet. Is the queue worker running and the webhook URL set?");

            return self::FAILURE;
        }

        if ($charged !== $spent) {
            $this->error('Charges and balance do not agree.');

            return self::FAILURE;
        }

        $this->info('Every generation is final and the balance matches the charges exactly.');

        return self::SUCCESS;
    }
}
