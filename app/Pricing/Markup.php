<?php

namespace App\Pricing;

/**
 * What we charge the user: the provider cost plus our markup (25% by default).
 *
 * 125% of a nanodollar amount can end in a fraction of a nanodollar. We always round
 * UP to the next whole nanodollar: we never undercharge, and the user pays at most
 * $0.000000001 more per generation than the exact figure.
 */
final readonly class Markup
{
    public function __construct(private int $percent = 25) {}

    public function userCharge(int $providerCost): int
    {
        $numerator = $providerCost * (100 + $this->percent);

        // Integer division rounding up (for non-negative amounts).
        return intdiv($numerator + 99, 100);
    }
}
