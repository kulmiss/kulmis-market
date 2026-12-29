<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The address part of a name ("Handwoven Gabi" → handwoven-gabi). Str::slug() keeps
 * Latin letters only, so a name in Amharic became "" and every Amharic category or tag
 * got the same empty address. Those get a short code made from the name instead
 * (the same name always gives the same code).
 */
final class Slug
{
    public static function from(string $name, string $fallback, string $separator = '-'): string
    {
        $slug = Str::slug($name, $separator);
        if ($slug !== '') {
            return $slug;
        }
        $name = trim(mb_strtolower($name));

        return $name === '' ? $fallback : $fallback.$separator.substr(hash('sha256', $name), 0, 8);
    }

    /** $base, or $base-2, $base-3… : the first one that $taken() says is free. */
    public static function unique(string $base, callable $taken): string
    {
        $slug = $base;
        for ($i = 2; $taken($slug); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
