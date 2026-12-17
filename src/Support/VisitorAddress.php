<?php

namespace MisterChameleon\Statamic\Support;

use Illuminate\Http\Request;

/**
 * The visitor's own address, for recognising the company behind a visit.
 *
 * In `edge` and `hybrid` mode this server asks the platform for the texts, so the
 * platform sees the address of this server. The visitor's address goes along only
 * when the site has a server key and the visitor said yes to enrichment. The
 * platform believes it only with that key: the tenant key is public.
 */
class VisitorAddress
{
    /** The address to send, or null when it may not or cannot be sent. */
    public static function of(Request $request, ?array $consent): ?string
    {
        if (! config('mister_chameleon.server_key') || ($consent['enrichment'] ?? false) !== true) {
            return null;
        }

        return self::isBehindUnknownProxy($request) ? null : $request->ip();
    }

    /**
     * Whether Laravel sees the address of a proxy instead of the visitor's. Then
     * TrustProxies is not set up. Sending it would make every visitor look like a
     * server in a data centre, so nothing is sent.
     */
    public static function isBehindUnknownProxy(Request $request): bool
    {
        $ip = (string) $request->ip();
        $cloudflare = (string) $request->headers->get('CF-Connecting-IP');

        return ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || ($cloudflare !== '' && @inet_pton($cloudflare) !== @inet_pton($ip));
    }
}
