<?php

namespace App\Pricing;

/**
 * The public price list from GET /v1/pricing: rates plus the token table used to estimate.
 *
 * We read it from the API (cached) instead of hardcoding it, because rates can change.
 */
final readonly class PricingTable
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens  quality => size => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  quality => range
     */
    public function __construct(
        public Rates $rates,
        public int $charactersPerTextToken,
        public string $textTokenVariance,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /**
     * @param  array{rates: array<string, string>, tokens: array<string, mixed>}  $pricing
     */
    public static function fromApi(array $pricing): self
    {
        $tokens = $pricing['tokens'];

        return new self(
            rates: Rates::fromApi($pricing['rates']),
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            // JSON gives 0.15 as a number; keep it as the string "0.15" for exact maths.
            textTokenVariance: (string) $tokens['text_token_variance'],
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningTokens: $tokens['reasoning'],
        );
    }

    /**
     * @return list<string>
     */
    public function qualities(): array
    {
        return array_keys($this->outputTokens);
    }

    /**
     * @return list<string>
     */
    public function sizes(): array
    {
        return array_keys(array_values($this->outputTokens)[0] ?? []);
    }
}
