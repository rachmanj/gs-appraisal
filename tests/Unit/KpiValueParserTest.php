<?php

namespace Tests\Unit;

use App\Support\KpiValueParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KpiValueParserTest extends TestCase
{
    #[DataProvider('emptyMarkerProvider')]
    public function test_empty_markers_parse_to_all_null(string $value): void
    {
        $this->assertSame(
            ['realisasi' => null, 'realisasi_month' => null, 'raw_value' => null],
            KpiValueParser::parseRealisasi($value)
        );
    }

    public static function emptyMarkerProvider(): array
    {
        return [
            'lowercase na' => ['na'],
            'uppercase NA' => ['NA'],
            'padded #N/A' => [' #N/A '],
            'n/a' => ['n/a'],
            'hash na' => ['#na'],
            'tidak ada' => ['tidak ada'],
            'hyphen' => ['-'],
            'en dash' => ['–'],
        ];
    }

    public function test_month_name_still_parses_to_realisasi_month(): void
    {
        $this->assertSame(
            ['realisasi' => null, 'realisasi_month' => 3, 'raw_value' => 'Maret'],
            KpiValueParser::parseRealisasi('Maret')
        );
    }

    public function test_numeric_still_parses_to_realisasi(): void
    {
        $this->assertSame(
            ['realisasi' => 99.94, 'realisasi_month' => null, 'raw_value' => '99.94'],
            KpiValueParser::parseRealisasi('99.94')
        );
    }
}
