<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Waktu
{
    public const ZONA = 'Asia/Makassar';

    public static function wita(?CarbonInterface $time, string $format = 'd/m/Y H:i'): string
    {
        return $time ? $time->copy()->timezone(self::ZONA)->format($format) : '-';
    }
}
