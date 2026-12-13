<?php

namespace App\Pricing;

/**
 * The cheapest and the most expensive a generation can turn out, before it runs.
 * All amounts are nanodollars.
 */
final readonly class Estimate
{
    public function __construct(
        public TokenUsage $minTokens,
        public TokenUsage $maxTokens,
        public int $minProviderCost,
        public int $maxProviderCost,
        public int $minCharge,
        public int $maxCharge,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'min_tokens' => (array) $this->minTokens,
            'max_tokens' => (array) $this->maxTokens,
            'min_provider_cost' => $this->minProviderCost,
            'max_provider_cost' => $this->maxProviderCost,
            'min_charge' => $this->minCharge,
            'max_charge' => $this->maxCharge,
        ];
    }
}
