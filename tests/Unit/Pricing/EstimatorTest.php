<?php

use App\Pricing\CostCalculator;
use App\Pricing\Estimator;
use App\Pricing\Markup;
use App\Pricing\PricingTable;

function pricingTable(): PricingTable
{
    $json = file_get_contents(__DIR__.'/../../Fixtures/pricing.json');

    return PricingTable::fromApi(json_decode((string) $json, true));
}

function estimator(): Estimator
{
    return new Estimator(new CostCalculator, new Markup(25));
}

it('gives the docs worked example as the maximum', function () {
    $estimate = estimator()->estimate(str_repeat('a', 400), '1536x1024', 'high', 2, pricingTable());

    expect($estimate->maxTokens->inputText)->toBe(115)
        ->and($estimate->maxTokens->inputImage)->toBe(1530)
        ->and($estimate->maxTokens->output)->toBe(6450)
        ->and($estimate->maxTokens->reasoning)->toBe(8000)
        ->and($estimate->maxProviderCost)->toBe(373_875_000)
        ->and($estimate->maxCharge)->toBe(467_343_750);
});

it('uses the fewest possible text and reasoning tokens for the minimum', function () {
    $estimate = estimator()->estimate(str_repeat('a', 400), '1536x1024', 'high', 2, pricingTable());

    // 85 text, 1530 image, 6450 output, 1000 reasoning.
    expect($estimate->minTokens->inputText)->toBe(85)
        ->and($estimate->minTokens->reasoning)->toBe(1000)
        ->and($estimate->minProviderCost)->toBe(286_225_000);
});

it('counts Unicode characters, not bytes', function () {
    // 8 characters, 16 bytes: ceil(8 / 4) = 2 text tokens, so at most ceil(2.3) = 3.
    $estimate = estimator()->estimate('éééééééé', '1024x1024', 'low', 0, pricingTable());

    expect($estimate->maxTokens->inputText)->toBe(3)
        ->and($estimate->minTokens->inputText)->toBe(1);
});

it('rounds a partial text token up before applying the variance', function () {
    // 5 characters is ceil(5 / 4) = 2 tokens.
    $estimate = estimator()->estimate('hello', '1024x1024', 'medium', 0, pricingTable());

    expect($estimate->maxTokens->inputText)->toBe(3)
        ->and($estimate->minTokens->inputText)->toBe(1);
});

it('uses the exact output tokens for each quality and size', function (string $quality, string $size, int $tokens) {
    expect(estimator()->estimate('x', $size, $quality, 0, pricingTable())->maxTokens->output)->toBe($tokens);
})->with([
    ['low', '1024x1024', 280],
    ['low', '1024x1536', 420],
    ['medium', '1024x1024', 1100],
    ['medium', '1536x1024', 1650],
    ['high', '1024x1024', 4300],
    ['high', '1024x1536', 6450],
]);

it('reads the sizes and qualities from the price list', function () {
    expect(pricingTable()->qualities())->toBe(['low', 'medium', 'high'])
        ->and(pricingTable()->sizes())->toBe(['1024x1024', '1536x1024', '1024x1536']);
});
