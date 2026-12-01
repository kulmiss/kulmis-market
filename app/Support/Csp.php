<?php

namespace App\Support;

use App\Home\VideoLink;

/**
 * Content-Security-Policy. The storefront's only inline script (theme
 * before paint) is allowed by hash, so cached static pages keep working.
 */
final class Csp
{
    public const THEME_SCRIPT = "(function(){try{var t=localStorage.getItem('km-theme');if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.classList.add('dark')}catch(e){}})();";

    /**
     * Instant navigation: Chrome/Edge fetch a public page as soon as the pointer
     * rests on its link (~200 ms) or a finger touches it. Private and money pages
     * are never fetched ahead. (Other browsers: tiny fallback in app.js.)
     */
    public const SPECULATION_RULES = '{"prefetch":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/account*","/admin*","/logout","/login*","/register","/cart","/checkout","/pay/*","/api/*","/r/*","/*\\\\?*"]}},{"not":{"selector_matches":"[rel~=nofollow], [data-no-prefetch]"}}]},"eagerness":"moderate"}]}';

    public static function themeHash(): string
    {
        return self::hash(self::THEME_SCRIPT);
    }

    private static function hash(string $inline): string
    {
        return "'sha256-".base64_encode(hash('sha256', $inline, true))."'";
    }

    public static function storefront(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' ".self::themeHash().' '.self::hash(self::SPECULATION_RULES),
            // No inline <style> blocks at all; style="" attributes (badge colours, member accent) stay allowed.
            "style-src 'self'",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'",
            // Home page videos: only the YouTube (no-cookie) and Vimeo players, after a tap.
            'frame-src '.implode(' ', VideoLink::HOSTS),
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            ...self::upgrade(),
        ]);
    }

    public static function admin(): string
    {
        // The Home page builder preview is a srcdoc frame: Firefox does not count the shop as
        // 'self' inside it, so the shop's own CSS, pictures and fonts are named by address too.
        $shop = self::shopOrigin();

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            trim("style-src 'self' $shop 'unsafe-inline'"),
            trim("img-src 'self' $shop data: blob:"),
            trim("font-src 'self' $shop"),
            "connect-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
            ...self::upgrade(),
        ]);
    }

    /** @return list<string> */
    /** "https://kulmis.market" (scheme, host and port of APP_URL), or "" when not set. */
    private static function shopOrigin(): string
    {
        $u = parse_url((string) config('app.url'));
        if (! isset($u['scheme'], $u['host']) || ! in_array($u['scheme'], ['http', 'https'], true)) {
            return '';
        }

        return $u['scheme'].'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : '');
    }

    private static function upgrade(): array
    {
        return str_starts_with((string) config('app.url'), 'https://') ? ['upgrade-insecure-requests'] : [];
    }
}
