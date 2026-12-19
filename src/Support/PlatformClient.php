<?php

namespace MisterChameleon\Statamic\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Thin client for the Mister Chameleon decision-engine API.
 *
 * Contract (POST {api_url}/api/v1/slot):
 *   headers: { Authorization: "Bearer <tenant_key>", Content-Type: application/json,
 *              X-MC-Server-Key: <server_key> }   // only together with visitor.ip
 *   body: {
 *     slot_type:            "hero" | "proof" | "cta" | ...,
 *     default_variant_key:  string,        // CMS-authored fallback
 *     page:                 { collection, slug, locale },
 *     visitor: {
 *       fingerprint, referrer, utm: {...}, geo, device, is_bot,
 *       tokens: {...},                     // first-party signal tokens
 *       ip                                 // only with consent for enrichment and a server key
 *     },
 *     consent: { personalization, analytics, enrichment, advertising? } | null   // null: no answer known
 *   }
 *   200 → {
 *     variant_key: string,
 *     is_default:  boolean,
 *     content:     object,                 // resolved field values for the slot
 *     experiment:  { id, variant } | null
 *   }
 *
 * Never throws to the template: on timeout/error it returns null so the caller
 * renders the CMS-authored default. Personalisation must never block a render.
 */
class PlatformClient
{
    /** Seconds for the call that passes a form on: the visitor may wait for it. */
    public const FORM_TIMEOUT = 2;

    public function __construct(
        protected string $baseUrl,
        protected ?string $tenantKey,
        protected float $timeout = 1.5,
        protected int $cacheTtl = 60,
        protected ?string $serverKey = null,
    ) {
    }

    /**
     * Resolve a slot variant for the current visitor.
     *
     * @return array{variant_key:string,is_default:bool,content:array,experiment:?array}|null
     */
    public function resolveSlot(string $slotType, string $defaultVariantKey, array $page, array $visitor): ?array
    {
        if (! $this->tenantKey) {
            return null; // not configured → fall back to CMS default
        }

        // Consent is a field of its own in the request.
        $consent = $visitor['consent'] ?? null;
        unset($visitor['consent']);

        // The same visitor, page and signals within the TTL reuse one decision, so
        // a page stays the same when it is loaded again. Everything the choice
        // depends on is in the key: another campaign, language or answer to the
        // cookie banner is a new question.
        $cacheKey = 'mc:slot:' . md5((string) json_encode([
            $slotType, $defaultVariantKey, $page, $visitor, $consent,
        ], JSON_PARTIAL_OUTPUT_ON_ERROR));

        if ($this->cacheTtl > 0 && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $res = Http::withToken($this->tenantKey)
                ->withHeaders(isset($visitor['ip']) ? ['X-MC-Server-Key' => $this->serverKey] : [])
                ->timeout($this->timeout)
                ->acceptJson()
                ->asJson()
                ->post(rtrim($this->baseUrl, '/') . '/api/v1/slot', [
                    'slot_type' => $slotType,
                    'default_variant_key' => $defaultVariantKey,
                    'page' => $page,
                    'visitor' => $visitor,
                    'consent' => $consent,
                ]);

            if (! $res->ok()) {
                return null;
            }

            $data = $res->json();
            if (! is_array($data) || ! isset($data['variant_key'])) {
                return null;
            }

            $resolved = [
                'variant_key' => (string) $data['variant_key'],
                'is_default' => (bool) ($data['is_default'] ?? true),
                'content' => (array) ($data['content'] ?? []),
                'experiment' => $data['experiment'] ?? null,
            ];

            if ($this->cacheTtl > 0) {
                Cache::put($cacheKey, $resolved, $this->cacheTtl);
            }

            return $resolved;
        } catch (\Throwable $e) {
            Log::debug('[mister-chameleon] slot resolve failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * A form of the site itself was sent (POST /api/v1/form). Needs the server key:
     * the tenant key is public. The body holds only the visitor, the form, the
     * page, the address, a name and a company (see SiteForm). Never throws, and
     * logs nothing of the body.
     *
     * At most FORM_TIMEOUT seconds. It runs after the response, but outside
     * PHP-FPM (mod_php, a plain PHP server) the visitor still waits for it.
     */
    public function submitForm(array $payload): void
    {
        if (! $this->tenantKey || ! $this->serverKey) {
            return;
        }

        try {
            $res = Http::withToken($this->tenantKey)
                ->withHeaders(['X-MC-Server-Key' => $this->serverKey])
                ->connectTimeout(self::FORM_TIMEOUT)
                ->timeout(self::FORM_TIMEOUT)
                ->withoutRedirecting()
                ->acceptJson()
                ->asJson()
                ->post(rtrim($this->baseUrl, '/') . '/api/v1/form', $payload);

            if (! $res->successful()) {
                Log::warning('[mister-chameleon] form not passed on: HTTP ' . $res->status());
            }
        } catch (\Throwable $e) {
            Log::warning('[mister-chameleon] form not passed on: ' . get_class($e));
        }
    }

    /** The visitor with this id took back the consent to be remembered. Never throws. */
    public function withdraw(string $visitorId): void
    {
        if (! $this->tenantKey) {
            return;
        }

        try {
            $res = Http::timeout(5)
                ->retry(2, 300, throw: false)
                ->acceptJson()
                ->asJson()
                ->post(rtrim($this->baseUrl, '/') . '/api/v1/withdraw', ['siteKey' => $this->tenantKey, 'visitorId' => $visitorId]);

            if (! $res->successful()) {
                Log::warning('[mister-chameleon] withdrawal of consent not saved: HTTP ' . $res->status());
            }
        } catch (\Throwable $e) {
            Log::warning('[mister-chameleon] withdrawal of consent not saved: ' . $e->getMessage());
        }
    }
}
