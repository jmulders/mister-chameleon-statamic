<?php

namespace MisterChameleon\Statamic\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Statamic\Facades\Blink;

/**
 * Builds the per-visitor signal context the decision engine needs, from the
 * incoming request. Privacy-first: only coarse, first-party signals, no
 * cross-site identifiers. The visitor's address goes along only with a yes to
 * looking up the company (see VisitorAddress).
 *
 * ─── Identity ─────────────────────────────────────────────────────────────────
 *
 *   Only with consent for personalisation (see Consent) the visitor gets a
 *   first-party `mc_vid` cookie: a random UUID, 1 year, SameSite=Lax. It lets the
 *   platform build up context across pageviews and days: funnel stage, interest,
 *   returning visitor. It is sent as `tokens.mc_vid`. Somebody who came in on the
 *   personal link of a lead brings a code along, sent as `tokens.mc_l`.
 *
 *   Without that consent no cookie is set or sent, and one that is still there is
 *   removed. The choice is then made on this visit alone: campaign, referrer,
 *   device and time. When the visitor said no, the platform hears once that this id
 *   took its consent back, so a lead also leaves your ad audiences.
 *
 *   The daily fingerprint (sha256 of ip|ua|date) keeps the slots of one page
 *   together in the cache of this site. It is sent along unless the visitor said
 *   no, and the platform uses it only for a tenant that says consent is arranged.
 */
class VisitorContext
{
    /** First-party visitor-id cookie name. Readable by the client snippet too. */
    public const COOKIE = 'mc_vid';

    public static function fromRequest(Request $request): array
    {
        $ua = (string) $request->userAgent();
        $consent = Consent::of($request);
        $isBot = self::isBot($ua);
        self::reportWithdrawal($request, $consent);
        $id = self::visitorId($request, ! $isBot && ($consent['personalization'] ?? false));
        // What is found is kept under the id, so without one there is nothing to look up for.
        $address = $id === null ? null : VisitorAddress::of($request, $consent);

        return [
            'fingerprint' => ($consent['personalization'] ?? true) ? self::fingerprint($request) : '',
            'referrer' => (string) $request->headers->get('referer', ''),
            'utm' => self::utm($request),
            'device' => self::device($ua),
            'is_bot' => $isBot,
            // Stable first-party id — the platform's primary session key.
            'tokens' => $id === null ? [] : ['mc_vid' => $id] + self::leadToken($request),
            'consent' => $consent,
        ] + ($address === null ? [] : ['ip' => $address]);
    }

    /**
     * Removes an `mc_vid` the visitor did not agree to, or that no one can read:
     * until 1.2 it was set without asking, and encrypted. For `client` mode, where
     * the browser script keeps the id and the server only cleans up.
     */
    public static function forgetUnwanted(Request $request): void
    {
        $consent = Consent::of($request);
        self::reportWithdrawal($request, $consent);
        $refused = ($consent['personalization'] ?? null) === false;
        if ($request->cookies->has(self::COOKIE) && ($refused || self::storedId($request) === null)) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }

    /**
     * The visitor id, or null without consent. Read from the mc_vid cookie. When
     * absent a UUID is made and put in a 1-year first-party cookie, once per
     * request: a page with six slots is one visitor.
     */
    protected static function visitorId(Request $request, bool $allowed): ?string
    {
        if (! $allowed) {
            if ($request->cookies->has(self::COOKIE)) {
                Cookie::queue(Cookie::forget(self::COOKIE));
            }

            return null;
        }

        return self::storedId($request) ?? Blink::once('mc-visitor-id', function () use ($request) {
            $id = (string) Str::uuid();

            // name, value, minutes, path, domain, secure, httpOnly, raw, sameSite.
            // httpOnly=false so the client snippet (client/hybrid mode) can read the
            // SAME id; secure only on HTTPS; SameSite=Lax (first-party).
            Cookie::queue(cookie(
                self::COOKIE,
                $id,
                60 * 24 * 365,
                '/',
                null,
                $request->isSecure(),
                false,
                false,
                'lax'
            ));

            return $id;
        });
    }

    /**
     * Tells the platform that this visitor said yes before and says no now. The
     * cookie goes in the same response, so it happens once. Sent after the page
     * is, so nobody waits for it.
     */
    protected static function reportWithdrawal(Request $request, ?array $consent): void
    {
        if (($consent['personalization'] ?? null) !== false || ($id = self::storedId($request)) === null) {
            return;
        }

        Blink::once('mc-consent-withdrawn', function () use ($id) {
            app()->terminating(fn () => app(PlatformClient::class)->withdraw($id));

            return true;
        });
    }

    /** The id in the `mc_vid` cookie, or null. Set only after a yes to personalisation. */
    public static function cookieId(Request $request): ?string
    {
        return self::storedId($request);
    }

    /**
     * The id in the cookie, when it looks like one: the same rule as the platform's.
     *
     * Read through Laravel first. When that gives nothing usable, from the raw
     * Cookie header: on Laravel 10 an app's EncryptCookies middleware that does not
     * skip `mc_vid` cannot decrypt the plain id the browser script writes and
     * replaces it with null. The raw value counts only when it passes the same
     * strict rule, so an encrypted value (or anything else) never does.
     */
    protected static function storedId(Request $request): ?string
    {
        $id = $request->cookie(self::COOKIE);

        return is_string($id) && self::isId($id) ? $id : self::rawCookieId((string) $request->headers->get('cookie', ''));
    }

    /** The first `mc_vid` in a raw Cookie header that is a valid id, or null. */
    public static function rawCookieId(string $header): ?string
    {
        foreach (explode(';', $header) as $pair) {
            $parts = explode('=', $pair, 2);
            if (count($parts) !== 2 || trim($parts[0]) !== self::COOKIE) {
                continue;
            }
            $value = rawurldecode(trim($parts[1], " \t\""));
            if (self::isId($value)) {
                return $value;
            }
        }

        return null;
    }

    /** 8 to 100 letters, digits, - and _: a UUID or the script's mc_… id. */
    protected static function isId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{8,100}$/', $id) === 1;
    }

    /**
     * The code a personal link of a lead puts in the address (`mc_l`). Signed by
     * the platform and valid for a quarter of an hour, so it means nothing here.
     * Only passed on together with an id, so never without consent.
     */
    protected static function leadToken(Request $request): array
    {
        $token = $request->query('mc_l');

        return is_string($token) && preg_match('/^[A-Za-z0-9_.-]{20,400}$/', $token) ? ['mc_l' => $token] : [];
    }

    protected static function fingerprint(Request $request): string
    {
        // Anonymous, non-reversible, rotates daily. Coarse fallback only.
        return substr(hash('sha256', implode('|', [
            $request->ip(),
            $request->userAgent(),
            now()->format('Y-m-d'),
        ])), 0, 24);
    }

    protected static function utm(Request $request): array
    {
        $out = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'] as $k) {
            if ($request->filled($k)) {
                $out[str_replace('utm_', '', $k)] = (string) $request->query($k);
            }
        }
        return $out;
    }

    protected static function device(string $ua): string
    {
        if (preg_match('/mobile|android|iphone|ipod/i', $ua)) return 'mobile';
        if (preg_match('/ipad|tablet/i', $ua)) return 'tablet';
        return 'desktop';
    }

    protected static function isBot(string $ua): bool
    {
        return (bool) preg_match('/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|quora|pinterest|vkshare|w3c_validator|lighthouse/i', $ua);
    }
}
