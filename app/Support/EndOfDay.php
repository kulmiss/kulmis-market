<?php

namespace App\Support;

/**
 * "Ends on 13 March" (a date with no time) means until the end of 13 March,
 * not 00:00 at its start: the coupon or banner must still work that day.
 */
final class EndOfDay
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function apply(array $data, string $key = 'ends_at'): array
    {
        if (is_string($data[$key] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data[$key]) === 1) {
            $data[$key] .= ' 23:59:59';
        }

        return $data;
    }
}
