<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * All money in this app is an integer number of nanodollars (1 USD = 1,000,000,000).
 *
 * Pixelforge reports money as exact decimal strings with 9 decimal places, so one
 * nanodollar is exactly its smallest unit: we can match its numbers to the last digit
 * without ever using floats.
 */
final class Nanodollars
{
    public const PER_DOLLAR = 1_000_000_000;

    /**
     * Parse an exact dollar string such as "0.046125000" into nanodollars.
     *
     * Throws if the string has more precision than a nanodollar, so we never round silently.
     */
    public static function fromDollars(string $dollars): int
    {
        return BigDecimal::of($dollars)
            ->multipliedBy(self::PER_DOLLAR)
            ->toScale(0, RoundingMode::Unnecessary)
            ->toInt();
    }

    /**
     * The exact dollar string with 9 decimals, in the same format as Pixelforge: "0.046125000".
     */
    public static function toDollars(int $nanodollars): string
    {
        return (string) BigDecimal::ofUnscaledValue($nanodollars, 9);
    }

    /**
     * The shape the frontend uses for every amount: a short display value and the exact one.
     *
     * @param  int<0, 9>  $decimals
     * @return array{display: string, exact: string}|null
     */
    public static function toMoney(?int $nanodollars, int $decimals = 4): ?array
    {
        return $nanodollars === null ? null : [
            'display' => self::format($nanodollars, $decimals),
            'exact' => '$'.self::toDollars($nanodollars),
        ];
    }

    /**
     * A short amount for people to read, such as "$0.0461". Display only: rounds half up.
     * The exact value is always kept in the database and shown on hover.
     *
     * @param  int<0, 9>  $decimals
     */
    public static function format(int $nanodollars, int $decimals = 4): string
    {
        $amount = BigDecimal::ofUnscaledValue($nanodollars, 9)->toScale($decimals, RoundingMode::HalfUp);
        $sign = $amount->isNegative() ? '-' : '';

        return $sign.'$'.$amount->abs();
    }
}
