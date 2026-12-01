<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Reading a field as text BEFORE validation (to clean a phone number or an
 * email first): only real text is used. A list or object sent by a broken or
 * hostile client stays as it is, so validation answers "422", never a crash.
 */
final class Input
{
    public static function text(Request $request, string $key): ?string
    {
        $v = $request->input($key);

        return is_string($v) || is_int($v) || is_float($v) ? (string) $v : null;
    }

    /** Phone in the +251 form when it looks like one; anything else unchanged (validation decides). */
    public static function phone(Request $request, string $key = 'phone'): mixed
    {
        return Phone::normalize(self::text($request, $key)) ?? $request->input($key);
    }

    /** Email in lower case without spaces; empty → null; not text → unchanged (validation decides). */
    public static function email(Request $request, string $key = 'email'): mixed
    {
        $v = $request->input($key);
        if (! is_string($v)) {
            return $v; // null stays null; a list stays a list (validation says no)
        }

        return trim($v) === '' ? null : mb_strtolower(trim($v));
    }
}
