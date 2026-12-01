<?php

namespace Tests\Unit;

use App\Support\Period;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PeriodTest extends TestCase
{
    /** @return array<string, array{string, string, int}> */
    public static function months(): array
    {
        return [
            'same day next month' => ['2027-01-15 10:00', '2027-02-15 10:00', 1],
            'one minute short' => ['2027-01-15 10:00', '2027-02-15 09:59', 0],
            '31 Jan to 28 Feb is one month' => ['2027-01-31 10:00', '2027-02-28 10:00', 1],
            '31 Jan to 30 Apr is three months' => ['2027-01-31 10:00', '2027-04-30 10:00', 3],
            '31 Jan to 29 Apr is two months' => ['2027-01-31 10:00', '2027-04-29 23:59', 2],
            'leap day to 28 Feb next year' => ['2028-02-29 12:00', '2029-02-28 12:00', 12],
            'over new year' => ['2027-12-31 23:50', '2028-03-31 23:50', 3],
            'not started yet' => ['2027-05-01 10:00', '2027-04-01 10:00', 0],
        ];
    }

    #[DataProvider('months')]
    public function test_full_months_match_how_paid_months_end(string $from, string $to, int $expected): void
    {
        $tz = config('app.timezone');
        $this->assertSame($expected, Period::fullMonthsBetween(Carbon::parse($from, $tz), Carbon::parse($to, $tz)));
    }

    public function test_one_month_from_keeps_the_anchor_day(): void
    {
        $tz = config('app.timezone');
        $feb = Period::oneMonthFrom(Carbon::parse('2027-01-31 10:00', $tz));
        $this->assertSame('2027-02-28 10:00', $feb->format('Y-m-d H:i'));
        $mar = Period::oneMonthFrom($feb, Carbon::parse('2027-01-31 10:00', $tz));
        $this->assertSame('2027-03-31 10:00', $mar->format('Y-m-d H:i'));
        // A real 28th start (not cut short) stays on the 28th.
        $this->assertSame('2027-03-28 10:00', Period::oneMonthFrom($feb, Carbon::parse('2027-01-28 10:00', $tz))->format('Y-m-d H:i'));
    }
}
