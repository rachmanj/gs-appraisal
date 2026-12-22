<?php

namespace App\Support;

use Illuminate\Support\Str;

class KpiValueParser
{
    private const EMPTY_MARKERS = ['na', 'n/a', '#n/a', '#na', 'tidak ada', '-', '–'];

    /**
     * Parse a realisasi value from the 2025 Excel extraction into its DB columns.
     *
     * - numeric         -> realisasi (decimal)
     * - Indonesian month name -> realisasi_month (1-12), realisasi null
     * - anything else (NA, dates, empty) -> realisasi null
     * The original value is always kept in raw_value when present.
     *
     * @return array{realisasi: ?float, realisasi_month: ?int, raw_value: ?string}
     */
    public static function parseRealisasi(mixed $value): array
    {
        if (is_int($value) || is_float($value)) {
            return [
                'realisasi' => (float) $value,
                'realisasi_month' => null,
                'raw_value' => (string) $value,
            ];
        }

        $text = trim((string) $value);

        if ($text === '' || in_array(Str::lower($text), self::EMPTY_MARKERS, true)) {
            return ['realisasi' => null, 'realisasi_month' => null, 'raw_value' => null];
        }

        $month = IndonesianMonth::nameToNumber($text);
        if ($month !== null) {
            return ['realisasi' => null, 'realisasi_month' => $month, 'raw_value' => $text];
        }

        if (is_numeric($text)) {
            return ['realisasi' => (float) $text, 'realisasi_month' => null, 'raw_value' => $text];
        }

        return ['realisasi' => null, 'realisasi_month' => null, 'raw_value' => $text];
    }

    /**
     * Parse a target value into target_number / target_month.
     *
     * @return array{target_number: ?float, target_month: ?int}
     */
    public static function parseTarget(mixed $value): array
    {
        if (is_int($value) || is_float($value)) {
            return ['target_number' => (float) $value, 'target_month' => null];
        }

        $text = trim((string) $value);

        if ($text === '') {
            return ['target_number' => null, 'target_month' => null];
        }

        $month = IndonesianMonth::nameToNumber($text);
        if ($month !== null) {
            return ['target_number' => null, 'target_month' => $month];
        }

        if (is_numeric($text)) {
            return ['target_number' => (float) $text, 'target_month' => null];
        }

        return ['target_number' => null, 'target_month' => null];
    }
}
