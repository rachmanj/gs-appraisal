<?php

namespace App\Support;

class NumberFormat
{
    /**
     * Trim a decimal-string (e.g. "5.0000", "0.0000") to its shortest
     * human-readable form ("5", "0"), never returning an empty string.
     */
    public static function trim(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $s = trim($value);

        if ($s === '') {
            return '';
        }

        if (str_contains($s, '.')) {
            $s = rtrim(rtrim($s, '0'), '.');
        }

        return $s === '' || $s === '-' ? '0' : $s;
    }
}
