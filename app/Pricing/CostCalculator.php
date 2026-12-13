<?php

namespace App\Pricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What Pixelforge charges us for a generation: each token type x its rate, summed.
 *
 * Exact decimal maths, then converted to whole nanodollars. Pixelforge never rounds,
 * so if the result were not a whole nanodollar we would rather fail loudly than guess.
 */
final class CostCalculator
{
    public function providerCost(TokenUsage $usage, Rates $rates): int
    {
        $dollarsTimesOneMillion = BigDecimal::of($rates->inputText)->multipliedBy($usage->inputText)
            ->plus(BigDecimal::of($rates->inputImage)->multipliedBy($usage->inputImage))
            ->plus(BigDecimal::of($rates->output)->multipliedBy($usage->output))
            ->plus(BigDecimal::of($rates->reasoning)->multipliedBy($usage->reasoning));

        // Rates are per 1M tokens: dollars = sum / 1,000,000, nanodollars = dollars x 1,000,000,000.
        return $dollarsTimesOneMillion
            ->multipliedBy(1000)
            ->toScale(0, RoundingMode::Unnecessary)
            ->toInt();
    }
}
