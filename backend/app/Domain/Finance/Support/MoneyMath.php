<?php

namespace App\Domain\Finance\Support;

use InvalidArgumentException;

final class MoneyMath
{
    public const int SCALE = 2;

    public static function normalize(string|int $amount): string
    {
        $value = trim((string) $amount);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException("Invalid monetary decimal string: {$amount}");
        }

        return bcadd($value, '0', self::SCALE);
    }

    public static function add(string $a, string $b): string
    {
        return bcadd(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function mul(string $a, string $b, int $scale = self::SCALE): string
    {
        return bcmul((string) $a, (string) $b, $scale);
    }

    public static function percentage(string $amount, string $percent): string
    {
        // Compute with 4 decimal places then round half-up to 2 decimal places
        $raw = bcdiv(bcmul(self::normalize($amount), (string) $percent, 4), '100', 4);

        return self::roundHalfUp($raw, self::SCALE);
    }

    public static function roundHalfUp(string $value, int $precision = self::SCALE): string
    {
        $negative = str_starts_with($value, '-');
        $abs = $negative ? substr($value, 1) : $value;
        $factor = '0.'.str_repeat('0', $precision).'5';
        $rounded = bcadd($abs, $factor, $precision);

        return ($negative && bccomp($rounded, '0', $precision) !== 0) ? '-'.$rounded : $rounded;
    }

    public static function comp(string $a, string $b): int
    {
        return bccomp(self::normalize($a), self::normalize($b), self::SCALE);
    }

    public static function isPositive(string $amount): bool
    {
        return self::comp($amount, '0.00') > 0;
    }
}
