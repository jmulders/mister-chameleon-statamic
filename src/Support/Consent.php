<?php

namespace MisterChameleon\Statamic\Support;

use Closure;
use Illuminate\Http\Request;

/**
 * What the visitor agreed to, as far as the server can see it.
 *
 * The answer of a cookie banner sits in a cookie of that banner. The site names
 * that cookie in config('mister_chameleon.consent'), or tells it in code with
 * Consent::resolveUsing(). In the browser the script finds the answer itself.
 *
 * Three outcomes, the same as in the browser script:
 *   array  the visitor answered: yes or no per category
 *   null   no answer known: nothing is kept in the browser, and the platform
 *          applies the tenant's own setting
 *
 * 'advertising' (a lead may join an audience at Google, Meta or LinkedIn) is only
 * in the array when the site answers it by name, or after a no to everything. A
 * yes to everything says nothing about it, and the platform counts that as no yes.
 */
class Consent
{
    public const CATEGORIES = ['personalization', 'analytics', 'enrichment'];

    protected static ?Closure $resolver = null;

    /**
     * For a site that knows the answer in code, e.g. in AppServiceProvider::boot():
     *
     *   Consent::resolveUsing(fn (Request $request) => ['personalization' => true, 'advertising' => false]);
     *
     * Return true or false for everything, an array per category (what is missing
     * is a no, except 'advertising', which is then not known), or null when the
     * visitor has not answered.
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        static::$resolver = $resolver;
    }

    public static function isSetInCode(): bool
    {
        return static::$resolver !== null;
    }

    /** @return array{personalization:bool,analytics:bool,enrichment:bool,advertising?:bool}|null */
    public static function of(Request $request): ?array
    {
        $answer = static::$resolver ? (static::$resolver)($request) : self::fromCookie($request);

        if (is_bool($answer)) {
            return $answer ? array_fill_keys(self::CATEGORIES, true) : self::refused();
        }
        if (is_array($answer)) {
            return self::categories(fn (string $name) => ($answer[$name] ?? false) === true, array_key_exists('advertising', $answer));
        }

        // No answer. A browser that asks not to be followed counts as a no.
        if ($request->headers->get('Sec-GPC') === '1' || $request->headers->get('DNT') === '1') {
            return self::refused();
        }

        return config('mister_chameleon.consent.default') === 'always'
            ? array_fill_keys(self::CATEGORIES, true)
            : null;
    }

    /** The banner's cookie: each category is a yes when its text is in there. */
    protected static function fromCookie(Request $request): ?array
    {
        $name = (string) config('mister_chameleon.consent.cookie');
        $value = $name === '' ? null : self::cookie($request, $name);
        if ($value === null || $value === '') {
            return null;
        }

        return self::categories(function (string $category) use ($value) {
            $text = (string) config("mister_chameleon.consent.$category");

            return $text !== '' && str_contains($value, $text);
        }, (string) config('mister_chameleon.consent.advertising') !== '');
    }

    /**
     * A cookie by name. A banner writes its cookie in the browser, unencrypted, and
     * Laravel empties a cookie it cannot decrypt. So the header is read as well.
     */
    protected static function cookie(Request $request, string $name): ?string
    {
        $value = $request->cookie($name);
        if (is_string($value) && $value !== '') {
            return rawurldecode($value);
        }

        foreach (explode(';', (string) $request->headers->get('cookie')) as $pair) {
            [$key, $raw] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($key === $name) {
                return rawurldecode($raw);
            }
        }

        return null;
    }

    /** @return array{personalization:bool,analytics:bool,enrichment:bool,advertising?:bool} */
    protected static function categories(Closure $allowed, bool $withAdvertising): array
    {
        $names = $withAdvertising ? [...self::CATEGORIES, 'advertising'] : self::CATEGORIES;

        return array_combine($names, array_map($allowed, $names));
    }

    /** A no to everything, advertising included. */
    protected static function refused(): array
    {
        return array_fill_keys([...self::CATEGORIES, 'advertising'], false);
    }
}
