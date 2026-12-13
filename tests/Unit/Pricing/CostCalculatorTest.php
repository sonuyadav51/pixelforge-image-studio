<?php

use App\Pricing\CostCalculator;
use App\Pricing\Rates;
use App\Pricing\TokenUsage;
use Brick\Math\Exception\RoundingNecessaryException;

function publishedRates(): Rates
{
    return Rates::fromApi([
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ]);
}

it('matches the maximum cost worked example in the Pixelforge docs', function () {
    // 400 character prompt (up to 115 text tokens), 2 reference images, high 1536x1024, max reasoning.
    $usage = new TokenUsage(inputText: 115, inputImage: 1530, output: 6450, reasoning: 8000);

    expect((new CostCalculator)->providerCost($usage, publishedRates()))
        ->toBe(373_875_000); // $0.373875000
});

it('prices the succeeded generation example from the docs', function () {
    $usage = new TokenUsage(inputText: 12, inputImage: 765, output: 6450, reasoning: 3184);

    // 0.000060 + 0.007650 + 0.258000 + 0.039800
    expect((new CostCalculator)->providerCost($usage, publishedRates()))->toBe(305_510_000);
});

it('matches the cost_usd of the usage example in the docs', function () {
    $usage = new TokenUsage(inputText: 41, inputImage: 0, output: 3300, reasoning: 2950);

    expect((new CostCalculator)->providerCost($usage, publishedRates()))->toBe(169_080_000); // "0.169080000"
});

it('uses the rates it is given, so old generations keep their old price', function () {
    $usage = new TokenUsage(inputText: 0, inputImage: 0, output: 1_000_000, reasoning: 0);
    $newRates = Rates::fromApi([
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '42.75',
        'reasoning_tokens' => '12.50',
    ]);

    expect((new CostCalculator)->providerCost($usage, $newRates))->toBe(42_750_000_000);
});

it('costs nothing for zero tokens', function () {
    expect((new CostCalculator)->providerCost(new TokenUsage(0, 0, 0, 0), publishedRates()))->toBe(0);
});

it('fails loudly rather than round a cost that is not a whole nanodollar', function () {
    $tinyRates = Rates::fromApi([
        'input_text_tokens' => '0.0001',
        'input_image_tokens' => '0',
        'output_tokens' => '0',
        'reasoning_tokens' => '0',
    ]);

    (new CostCalculator)->providerCost(new TokenUsage(1, 0, 0, 0), $tinyRates);
})->throws(RoundingNecessaryException::class);

it('rejects rates with a missing token type', function () {
    Rates::fromApi(['input_text_tokens' => '5.00']);
})->throws(InvalidArgumentException::class);
