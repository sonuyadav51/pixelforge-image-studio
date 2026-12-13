<?php

use App\Support\Nanodollars;
use Brick\Math\Exception\RoundingNecessaryException;

it('parses Pixelforge dollar strings exactly', function (string $dollars, int $nanodollars) {
    expect(Nanodollars::fromDollars($dollars))->toBe($nanodollars);
})->with([
    ['0.046125000', 46_125_000],
    ['0.169080000', 169_080_000],
    ['0.000000001', 1],
    ['1', 1_000_000_000],
    ['0', 0],
]);

it('refuses amounts smaller than a nanodollar instead of rounding them', function () {
    Nanodollars::fromDollars('0.0000000001');
})->throws(RoundingNecessaryException::class);

it('writes amounts back in the Pixelforge format with 9 decimals', function () {
    expect(Nanodollars::toDollars(169_080_000))->toBe('0.169080000')
        ->and(Nanodollars::toDollars(1))->toBe('0.000000001')
        ->and(Nanodollars::toDollars(12_500_000_000))->toBe('12.500000000');
});

it('formats a short amount for display', function () {
    expect(Nanodollars::format(373_875_000))->toBe('$0.3739')
        ->and(Nanodollars::format(5_000_000_000, 2))->toBe('$5.00')
        ->and(Nanodollars::format(-1_250_000_000, 2))->toBe('-$1.25');
});
