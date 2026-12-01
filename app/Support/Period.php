<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * One paid month, the same day of the month every time.
 *
 * Paying on 31 January gives access until 28 February (February is short).
 * The next month must end on 31 March, not 28 March: without the "anchor"
 * the member would lose 3 paid days on every short month.
 */
final class Period
{
    /**
     * @param  Carbon  $start  where the new month starts (the old end when renewing early)
     * @param  Carbon|null  $previousStart  start of the month that ended at $start, if any
     */
    public static function oneMonthFrom(Carbon $start, ?Carbon $previousStart = null): Carbon
    {
        $tz = (string) config('app.timezone');
        $from = $start->copy()->timezone($tz);
        $end = $from->copy()->addMonthNoOverflow();

        if ($previousStart !== null) {
            $anchor = $previousStart->copy()->timezone($tz);
            // Only a start that was cut short by a short month (last day of its month,
            // same time of day as the month before it) is moved back to the anchor day.
            $wasCut = $from->day === $from->daysInMonth && $anchor->day > $from->day
                && $anchor->format('H:i:s') === $from->format('H:i:s');
            if ($wasCut) {
                $end->day(min($anchor->day, $end->daysInMonth));
            }
        }

        return $end->timezone($start->getTimezone());
    }

    /**
     * Full months from $since to $now, counted the way paid months end:
     * 31 January → 28 February is one month, 31 January → 30 April is three.
     * (Carbon's diffInMonths would say 2.98 on 30 April, so streaks and the
     * loyalty reward came a day late for members who started on the 29th-31st.)
     */
    public static function fullMonthsBetween(Carbon $since, Carbon $now): int
    {
        $tz = (string) config('app.timezone');
        $from = $since->copy()->timezone($tz);
        $to = $now->copy()->timezone($tz);
        if ($to->lt($from)) {
            return 0;
        }
        $months = max(0, ($to->year - $from->year) * 12 + $to->month - $from->month);
        while ($months > 0 && $from->copy()->addMonthsNoOverflow($months)->gt($to)) {
            $months--;
        }

        return $months;
    }
}
