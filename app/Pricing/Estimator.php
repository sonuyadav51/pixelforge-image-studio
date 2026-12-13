<?php

namespace App\Pricing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Works out the price range of a generation before it is submitted.
 *
 * Known exactly up front: image tokens (765 per reference image) and output tokens
 * (by quality and size). Only known after it runs: text tokens (within 15% of
 * ceil(characters / 4)) and reasoning tokens (within a range per quality).
 * So the estimate is a range; the maximum is the most the user can ever pay.
 */
final readonly class Estimator
{
    public function __construct(
        private CostCalculator $calculator,
        private Markup $markup,
    ) {}

    public function estimate(string $prompt, string $size, string $quality, int $referenceImages, PricingTable $pricing): Estimate
    {
        // Unicode characters, not bytes, as the Pixelforge docs say.
        $characters = mb_strlen($prompt);
        $textTokens = intdiv($characters + $pricing->charactersPerTextToken - 1, $pricing->charactersPerTextToken);

        $variance = BigDecimal::of($pricing->textTokenVariance);
        $minText = BigDecimal::one()->minus($variance)->multipliedBy($textTokens)->toScale(0, RoundingMode::Floor)->toInt();
        $maxText = BigDecimal::one()->plus($variance)->multipliedBy($textTokens)->toScale(0, RoundingMode::Ceiling)->toInt();

        $imageTokens = $referenceImages * $pricing->tokensPerReferenceImage;
        $outputTokens = $pricing->outputTokens[$quality][$size];
        $reasoning = $pricing->reasoningTokens[$quality];

        $minTokens = new TokenUsage($minText, $imageTokens, $outputTokens, $reasoning['min']);
        $maxTokens = new TokenUsage($maxText, $imageTokens, $outputTokens, $reasoning['max']);

        $minProviderCost = $this->calculator->providerCost($minTokens, $pricing->rates);
        $maxProviderCost = $this->calculator->providerCost($maxTokens, $pricing->rates);

        return new Estimate(
            minTokens: $minTokens,
            maxTokens: $maxTokens,
            minProviderCost: $minProviderCost,
            maxProviderCost: $maxProviderCost,
            minCharge: $this->markup->userCharge($minProviderCost),
            maxCharge: $this->markup->userCharge($maxProviderCost),
        );
    }
}
