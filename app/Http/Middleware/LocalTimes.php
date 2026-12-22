<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Illuminate\Support\Carbon;

/**
 * The shop keeps every time in its own time zone (Africa/Addis_Ababa).
 * Browsers send times in UTC ("2027-03-10T07:00:00.000Z" = 10:00 in Addis
 * Ababa). Saved as-is, a sale set for 10:00 would start at 07:00. Any input
 * that is a date-time WITH a zone (Z or ±hh:mm) is turned into the same
 * moment in shop time ("2027-03-10 10:00:00"). Plain dates and times without
 * a zone are already shop time and are left alone; other text is untouched.
 */
class LocalTimes extends TransformsRequest
{
    private const ZONED = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/';

    protected function transform($key, $value)
    {
        if (! is_string($value) || strlen($value) > 40 || preg_match(self::ZONED, $value) !== 1) {
            return $value;
        }
        try {
            return Carbon::parse($value)->timezone((string) config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $value; // not a real date (e.g. month 13): let validation say so
        }
    }
}
