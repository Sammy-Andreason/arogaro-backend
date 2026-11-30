<?php

namespace Tests\Unit\Enums;

use App\Enums\ZodiacSign;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ZodiacSignTest extends TestCase
{
    /**
     * @return array<string, array{string, ZodiacSign}>
     */
    public static function cuspDates(): array
    {
        return [
            '03-20' => ['2001-03-20', ZodiacSign::Pisces],
            '03-21' => ['2001-03-21', ZodiacSign::Aries],
            '12-21' => ['2001-12-21', ZodiacSign::Sagittarius],
            '12-22' => ['2001-12-22', ZodiacSign::Capricorn],
            '01-19' => ['2001-01-19', ZodiacSign::Capricorn],
            '01-20' => ['2001-01-20', ZodiacSign::Aquarius],
            '02-29' => ['2000-02-29', ZodiacSign::Pisces],
        ];
    }

    #[DataProvider('cuspDates')]
    public function test_maps_cusp_dates_to_correct_sign(string $date, ZodiacSign $expected): void
    {
        $this->assertSame($expected, ZodiacSign::fromBirthday(CarbonImmutable::parse($date)));
    }
}
