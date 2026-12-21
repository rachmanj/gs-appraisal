<?php

namespace App\Support;

use Illuminate\Support\Str;

class IndonesianMonth
{
    public const NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Map a month key ("Jan", "Mei", "Des") to its numeric month (1-12).
     */
    public const SHORT_KEYS = [
        'jan' => 1,
        'feb' => 2,
        'mar' => 3,
        'apr' => 4,
        'mei' => 5,
        'jun' => 6,
        'jul' => 7,
        'agu' => 8,
        'sep' => 9,
        'okt' => 10,
        'nov' => 11,
        'des' => 12,
    ];

    public static function numberToName(int $number): string
    {
        return static::NAMES[$number] ?? (string) $number;
    }

    public static function nameToNumber(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        $normalized = Str::lower(trim($name));

        foreach (static::NAMES as $number => $fullName) {
            if ($normalized === Str::lower($fullName)) {
                return $number;
            }
        }

        return null;
    }

    public static function shortKeyToNumber(?string $key): ?int
    {
        if ($key === null) {
            return null;
        }

        return static::SHORT_KEYS[Str::lower(trim($key))] ?? null;
    }
}
