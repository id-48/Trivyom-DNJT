<?php
declare(strict_types=1);

namespace App\Services;

final class Money
{
    public static function toCents(?string $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }
        $normalized = str_replace([',', ' '], '', $amount);
        if (!is_numeric($normalized)) {
            return 0;
        }
        return (int) round(((float) $normalized) * 100);
    }

    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function add(string ...$amounts): string
    {
        $sum = '0.00';
        foreach ($amounts as $a) {
            $sum = bcadd($sum, self::normalize($a), 2);
        }
        return $sum;
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub(self::normalize($a), self::normalize($b), 2);
    }

    public static function normalize(?string $amount): string
    {
        if ($amount === null || $amount === '') {
            return '0.00';
        }
        $n = str_replace([',', ' ', '$'], '', $amount);
        if (!is_numeric($n)) {
            return '0.00';
        }
        return number_format((float) $n, 2, '.', '');
    }

    public static function equals(string $a, string $b): bool
    {
        return bccomp(self::normalize($a), self::normalize($b), 2) === 0;
    }

    public static function parseMoneyToken(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $s = trim($raw);
        $neg = false;
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $neg = true;
            $s = $m[1];
        }
        $s = str_replace(['$', ',', ' '], '', $s);
        if ($s === '' || !is_numeric($s)) {
            return null;
        }
        $val = number_format(abs((float) $s), 2, '.', '');
        return $neg ? $val : $val;
    }
}
