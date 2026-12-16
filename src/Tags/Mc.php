<?php

namespace MisterChameleon\Statamic\Tags;

use Statamic\Facades\Blink;
use Statamic\Tags\Tags;
use MisterChameleon\Statamic\Support\PlatformClient;
use MisterChameleon\Statamic\Support\VisitorContext;

/**
 * The add-on's tags, all under one handle so they are written as {{ mc:… }}.
 *
 *   {{ mc:slot type="hero" default="hero_default" }}  a personalised block
 *   {{ mc:ad type="cta" }}                            a place for an ad
 *   {{ mc:snippet }}                                  the browser script, once, before </body>
 */
class Mc extends Tags
{
    protected static $handle = 'mc';

    /** Ad types of the platform (its lib/ads/hosted-ads.ts). */
    public const AD_TYPES = ['hero', 'cta', 'feature', 'proof', 'conversion', 'notification'];

    /**
     * {{ mc:slot type="hero" default="hero_default" }}
     *
     * Resolves a personalised context-slot variant for the current visitor via the
     * platform decision engine and renders it. Three rendering paths, picked by
     * config('mister_chameleon.mode'):
     *
     *   edge   — resolve server-side now, emit final HTML (best SEO, no flash).
     *   client — emit the CMS default wrapped in a swap marker; the JS snippet
     *            asks the platform and swaps in the browser (cache/CDN friendly).
     *   hybrid — server-side default + a data-attribute so the snippet can refine.
     *
     * On any failure it renders the CMS-authored default variant — personalisation
     * never blocks or breaks a page.
     */
    public function slot()
    {
        $slotType = (string) ($this->params->get('type') ?? '');
        if ($slotType === '') {
            return '';
        }

        // Adaptive form blocks ({{ mc:slot type="form:contact" }}) are always
        // rendered by the browser snippet — they are interactive (submit +
        // validation + thank-you), so there is no server-side/edge path. Emit a
        // data-mc-block container the snippet fills + wires, regardless of mode.
        // Requires {{ mc:snippet }} to be present on the page.
        if (str_starts_with($slotType, 'form:')) {
            Blink::put('mc-form', true);

            return sprintf('<div data-mc-block="%s"></div>', e($slotType));
        }

        $default = (string) ($this->params->get('default') ?? $slotType . '_default');
        $mode = (string) config('mister_chameleon.mode', 'edge');

        $page = [
            'collection' => (string) ($this->context->get('collection') ?? 'pages'),
            'slug' => (string) ($this->context->get('slug') ?? ''),
            'locale' => (string) ($this->context->get('site') ?? app()->getLocale()),
            // Editor-set meta keywords for interest-profile scoring (mirrors what
            // the JS snippet reads from <meta name="keywords">).
            'keywords' => $this->pageKeywords(),
        ];

        // Client-only mode: never call the platform server-side. Emit the CMS
        // default inside a swap marker the snippet upgrades in the browser. The
        // script also keeps the visitor id, after it has checked the consent: a
        // page that may come from a cache must not hand out a cookie.
        if ($mode === 'client') {
            VisitorContext::forgetUnwanted(request());

            return $this->wrap($slotType, $default, $this->renderVariant($slotType, $default, []), $mode);
        }

        $visitor = VisitorContext::fromRequest(request());

        // edge / hybrid: bots always get the stable default.
        $resolved = ($visitor['is_bot'] && config('mister_chameleon.bot_default', true))
            ? null
            : app(PlatformClient::class)->resolveSlot($slotType, $default, $page, $visitor);

        $variantKey = $resolved['variant_key'] ?? $default;
        $content = $resolved['content'] ?? [];

        $html = $this->renderVariant($slotType, $variantKey, $content);

        return $this->wrap($slotType, $variantKey, $html, $mode);
    }

    /**
     * {{ mc:ad type="cta" }}  or  {{ mc:ad type="cta" }}shown when no ad fits{{ /mc:ad }}
     *
     * A place for an ad from the ad network. The browser fills it, in every mode,
     * so a cached page keeps showing current ads. Needs {{ mc:snippet }} further
     * down the page, and "Ads on this site" switched on in the platform. Without
     * an ad the block keeps the content of the tag pair, or stays empty.
     */
    public function ad(): string
    {
        $type = (string) $this->params->get('type');
        $type = in_array($type, self::AD_TYPES, true) ? $type : 'cta';

        // The editor sees where the ad goes. No real ad, so no counted view.
        if (request()->isLivePreview()) {
            $note = str_starts_with(app()->getLocale(), 'nl')
                ? 'Hier kan een advertentie staan. Past er geen, dan ziet een bezoeker niets.'
                : 'An advertisement can show here. Visitors see nothing when no ad fits.';

            return '<div style="border:2px dashed #cbd5e1;border-radius:8px;padding:24px;text-align:center;color:#475569">' . e($note) . '</div>';
        }

        Blink::put('mc-ad', true);

        return sprintf('<div data-mc-block="ad:%s">%s</div>', $type, $this->isPair ? trim((string) $this->parse()) : '');
    }

    /**
     * {{ mc:snippet }}  — place once before </body>.
     *
     * In `client` / `hybrid` mode this loads the Mister Chameleon UNIVERSAL snippet
     * from the platform — the exact same runtime the WordPress plugin uses. It
     * mints/reads a first-party visitor id, reports a pageview to the decision
     * engine (POST /api/snippet/decide), and swaps every [data-mc-slot] and
     * [data-mc-block] element in the browser.
     *
     * In `edge` mode variants are already resolved server-side by {{ mc:slot }}
     * (which also records context via POST /api/v1/slot), so the script loads only
     * on a page with an ad or a form, which the browser has to fill. It does not
     * hide the page while it works. With ads="true" or forms="true" it loads
     * anyway: for an ad or a form inside a {{ cache }} tag, or below this tag.
     *
     * NOTE: `hybrid`, and `edge` on a page with a form, run BOTH the server-side
     * resolve and this script, so that pageview is recorded twice.
     */
    public function snippet(): string
    {
        $tenant = (string) config('mister_chameleon.tenant_key', '');
        if ($tenant === '') {
            return '';
        }

        $extra = '';
        if ((string) config('mister_chameleon.mode', 'edge') === 'edge') {
            $form = Blink::get('mc-form') || $this->params->bool('forms');
            $ad = Blink::get('mc-ad') || $this->params->bool('ads');
            if (! $form && ! $ad) {
                return '';
            }
            // Only ads: say so, then the script asks for ads and records no pageview.
            $extra = ($form ? '' : ' data-mc-ad-network') . ' data-mc-no-hide';
        }

        return sprintf(
            '<script async src="%s/api/snippet.js" data-site-key="%s"%s></script>',
            e(rtrim((string) config('mister_chameleon.api_url'), '/')),
            e($tenant),
            $extra,
        );
    }

    /**
     * The page's editor-set meta keywords, normalised to a lowercased array.
     * Looks in the common fields (keywords / seo_keywords / meta_keywords) and
     * the SEO Pro `seo` array. Empty when the page has none.
     */
    protected function pageKeywords(): array
    {
        $raw = $this->context->get('keywords')
            ?? $this->context->get('seo_keywords')
            ?? $this->context->get('meta_keywords');

        if (! $raw) {
            $seo = $this->context->get('seo');
            if (is_array($seo) && isset($seo['keywords'])) {
                $raw = $seo['keywords'];
            }
        }

        if (! $raw) {
            return [];
        }

        $parts = is_array($raw) ? $raw : preg_split('/,+/', (string) $raw);

        return array_values(array_filter(array_map(
            fn ($k) => strtolower(trim((string) $k)),
            $parts ?: [],
        )));
    }

    /**
     * Render a slot variant through the platform-managed block partial. The
     * partial is provisioned by the platform (single source of truth), so the
     * markup matches the live site exactly.
     */
    protected function renderVariant(string $slotType, string $variantKey, array $content): string
    {
        $view = "mister-chameleon::blocks.context_slot";

        return (string) view()->exists($view)
            ? view($view, [
                'slot_type' => $slotType,
                'variant_key' => $variantKey,
                'content' => $content,
            ])->render()
            : '';
    }

    /** Wrap output so the client snippet can locate and (in client/hybrid) swap it. */
    protected function wrap(string $slotType, string $variantKey, string $html, string $mode): string
    {
        $attrs = sprintf(
            'data-mc-slot="%s" data-mc-variant="%s" data-mc-mode="%s"',
            e($slotType),
            e($variantKey),
            e($mode),
        );

        return "<div {$attrs}>{$html}</div>";
    }
}
