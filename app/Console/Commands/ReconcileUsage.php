<?php

namespace App\Console\Commands;

use App\Billing\SpendReport;
use App\Pixelforge\PixelforgeClient;
use App\Support\Nanodollars;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks our recorded provider costs against Pixelforge's GET /v1/usage, day by day.
 * Exits with 1 when any day differs, so it can run in a scheduler or CI.
 */
#[Signature('pixelforge:reconcile {--days=30 : How many UTC days back, at most 92}')]
#[Description('Compare our provider costs with Pixelforge GET /v1/usage for this API key')]
class ReconcileUsage extends Command
{
    public function handle(SpendReport $report, PixelforgeClient $pixelforge): int
    {
        $to = CarbonImmutable::now('UTC')->startOfDay();
        $from = $to->subDays(min(92, max(1, (int) $this->option('days'))) - 1);

        $rows = $report->reconcile($from, $to, $pixelforge->usage($from->toDateString(), $to->toDateString()));
        $rows = array_filter($rows, fn (array $row) => $row['our_generations'] > 0 || $row['their_generations'] > 0);

        $this->table(
            ['Day (UTC)', 'Ours: images', 'Pixelforge: images', 'Ours: cost', 'Pixelforge: cost', 'Match'],
            array_map(fn (array $row) => [
                $row['date'],
                $row['our_generations'],
                $row['their_generations'],
                Nanodollars::toDollars($row['our_cost']),
                Nanodollars::toDollars($row['their_cost']),
                $row['matches'] ? 'yes' : 'NO',
            ], $rows),
        );

        $mismatches = count(array_filter($rows, fn (array $row) => ! $row['matches']));
        if ($mismatches > 0) {
            $this->error("{$mismatches} day(s) do not match Pixelforge.");

            return self::FAILURE;
        }

        $this->info('Every day matches Pixelforge to the nanodollar.');

        return self::SUCCESS;
    }
}
