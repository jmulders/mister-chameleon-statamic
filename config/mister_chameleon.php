<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform API
    |--------------------------------------------------------------------------
    |
    | Base URL of the Mister Chameleon platform that resolves per-visitor slot
    | variants and owns the build pipeline (slots, templates, blocks, tokens).
    | The tenant key authenticates this Statamic site to the platform.
    |
    */

    'api_url' => env('MISTER_CHAMELEON_API_URL', 'https://www.misterchameleon.nl'),

    'tenant_key' => env('MISTER_CHAMELEON_TENANT_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Server key
    |--------------------------------------------------------------------------
    |
    | Optional, for `edge` and `hybrid` mode. With it the add-on sends the address
    | of a visitor along, so the platform can recognise the company. Only for a
    | visitor who said yes to that (see 'consent' > 'enrichment' below). Copy it
    | from Setup in the platform and keep it secret: unlike the tenant key it must
    | never be in your html.
    |
    */

    'server_key' => env('MISTER_CHAMELEON_SERVER_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Rendering mode
    |--------------------------------------------------------------------------
    |
    | 'edge'    — server-side resolve variants in Antlers (best SEO, no flash).
    | 'client'  — render the CMS fallback, then swap client-side via the JS
    |             snippet (fastest TTFB, works behind full-page caches/CDNs).
    | 'hybrid'  — server-side resolve for bots/first paint, client refine.
    |
    */

    'mode' => env('MISTER_CHAMELEON_MODE', 'edge'),

    /*
    |--------------------------------------------------------------------------
    | Resolution
    |--------------------------------------------------------------------------
    |
    | timeout       — max seconds to wait for the platform before falling back
    |                 to the CMS-authored default variant (never block a render).
    | cache_ttl     — seconds to cache a resolved variant per visitor+slot.
    | bot_default   — always serve the default variant to detected bots so
    |                 crawlers index stable content.
    |
    */

    'timeout' => env('MISTER_CHAMELEON_TIMEOUT', 1.5),

    'cache_ttl' => env('MISTER_CHAMELEON_CACHE_TTL', 60),

    'bot_default' => env('MISTER_CHAMELEON_BOT_DEFAULT', true),

    /*
    |--------------------------------------------------------------------------
    | Consent
    |--------------------------------------------------------------------------
    |
    | For `edge` and `hybrid` mode. The add-on remembers a visitor only when your
    | cookie banner says yes. Name the cookie your banner keeps the answer in,
    | and per category the text that is in there after a yes.
    |
    | personalization — remember the visitor (the mc_vid cookie, 1 year)
    | analytics       — count the visit in your statistics
    | enrichment      — look up the company behind the visit
    | advertising     — a lead may join your audiences at Google, Meta or LinkedIn.
    |                   Left empty, the platform takes it as no yes
    |
    | default — what to do when no answer is known. 'auto': keep nothing.
    |           'always': remember everyone. Choose that only when your site
    |           arranges the consent in another way.
    |
    */

    'consent' => [
        'default' => env('MISTER_CHAMELEON_CONSENT', 'auto'),
        'cookie' => env('MISTER_CHAMELEON_CONSENT_COOKIE'),
        'personalization' => env('MISTER_CHAMELEON_CONSENT_PERSONALIZATION'),
        'analytics' => env('MISTER_CHAMELEON_CONSENT_ANALYTICS'),
        'enrichment' => env('MISTER_CHAMELEON_CONSENT_ENRICHMENT'),
        'advertising' => env('MISTER_CHAMELEON_CONSENT_ADVERTISING'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Provisioning
    |--------------------------------------------------------------------------
    |
    | When true, the addon pulls platform-managed fieldsets, block templates and
    | design tokens from the platform on `php please mc:sync`, so the CMS stays
    | in lockstep with the platform (single source of truth, no manual drift).
    |
    */

    'provisioning' => [
        'enabled' => env('MISTER_CHAMELEON_PROVISIONING', true),
        'tokens_path' => 'resources/css/mister-chameleon-tokens.css',
    ],

];
