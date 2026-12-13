<?php

use App\Pricing\Markup;

it('adds 25 percent', function () {
    expect((new Markup(25))->userCharge(373_875_000))->toBe(467_343_750);
});

it('rounds a fraction of a nanodollar up, never down', function (int $provider, int $charge) {
    expect((new Markup(25))->userCharge($provider))->toBe($charge);
})->with([
    'exact' => [4, 5],
    '1.25 becomes 2' => [1, 2],
    '2.5 becomes 3' => [2, 3],
    '3.75 becomes 4' => [3, 4],
    'zero stays zero' => [0, 0],
]);

it('never charges less than the provider cost plus markup', function () {
    $markup = new Markup(25);

    foreach (range(0, 2_000) as $provider) {
        $charge = $markup->userCharge($provider);
        expect($charge * 100)->toBeGreaterThanOrEqual($provider * 125)
            ->and(($charge - 1) * 100)->toBeLessThan($provider * 125);
    }
});

it('supports a different markup', function () {
    expect((new Markup(40))->userCharge(1_000))->toBe(1_400);
});
