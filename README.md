# Mister Chameleon for Statamic

Per-visitor website personalisation for Statamic, powered by the [Mister Chameleon](https://www.misterchameleon.nl) platform.

The CMS keeps doing what it's good at — modelling and editing content. The platform owns the **build pipeline** (slots, templates, blocks, styling, design tokens) and the **decision engine** (which variant a given visitor sees, experiments, analytics). This addon is the thin runtime that renders platform-managed slots **natively in Antlers** and resolves variants from the platform per request.

Because rendering happens inside Statamic, the CP's native **Live Preview just works** — no headless cross-origin bridge.

## Install

This is a **private, licensed package** distributed via Private Packagist. Your
Mister Chameleon onboarding e-mail contains your Composer repository URL and
access token.

**1. Add the private repository** to your project's `composer.json`:

```json
{
  "repositories": [
    { "type": "composer", "url": "https://repo.packagist.com/<your-org>/" }
  ]
}
```

**2. Authenticate** (do this once; the token is in your onboarding e-mail — never
commit it):

```bash
composer config --global --auth http-basic.repo.packagist.com token <your-token>
```

**3. Require the package** (pin to a version range so updates are predictable):

```bash
composer require mister-chameleon/statamic:^1.0
php artisan vendor:publish --tag=mister-chameleon-config
php artisan vendor:publish --tag=mister-chameleon-blocks
```

**4. Add your credentials to `.env`:**

```dotenv
MISTER_CHAMELEON_API_URL=https://www.misterchameleon.nl
MISTER_CHAMELEON_TENANT_KEY=your-tenant-key
# edge = server-side render (best SEO, no flash). client = swap in the browser
# after your cache/CDN (recommended for an existing, cached site). hybrid = both.
MISTER_CHAMELEON_MODE=client
```

> **Existing site behind a cache/CDN?** Use `client`. Server-side `edge` rendering
> conflicts with full-page caching (a cached page is not re-resolved per visitor).
> Platform-provisioned sites we build for you default to `edge`.

Pull the platform-managed blocks, fieldsets and design tokens:

```bash
php please mc:sync
php please stache:clear
```

## Usage

Add a personalised slot anywhere in a template:

```antlers
{{ mc:slot type="hero" default="hero_default" }}
```

Include the runtime once, before `</body>` (needed for `client`/`hybrid` modes and impression tracking):

```antlers
{{ mc:snippet }}
```

`{{ mc:snippet }}` is also needed for forms and ads, in every mode. In `edge` mode it loads the script only on a page that has one of those.

### Ads

Show ads from the Mister Chameleon ad network on your site:

```antlers
{{ mc:ad type="cta" }}

{{ mc:ad type="hero" }}
    <p>Shown when no ad fits.</p>
{{ /mc:ad }}
```

- `type` is one of `hero`, `cta`, `feature`, `proof`, `conversion` or `notification`.
- In the platform, switch on **Platform → Ads → Ads on this site** and choose "Every ad account that approved this site". Without that the block keeps its own content.
- Keep `{{ mc:snippet }}` below the ads, before `</body>`. If an ad sits inside a `{{ cache }}` tag, write `{{ mc:snippet ads="true" }}`.
- Does your site only show ads and no personalised blocks? Set `MISTER_CHAMELEON_MODE=edge`: then the script asks for ads and nothing else.
- Two ads of the same type on one page show the same ad.

Editors can place an ad themselves with the **Advertisement** block of `mc_page_blocks`. Render it in your loop over `page_blocks`:

```antlers
{{ if type == 'ad_block' }}{{ partial:mister-chameleon::blocks.ad_block }}{{ /if }}
```

### Fallback content

Author the fallback content in the entry using the **Mister Chameleon — Context Slot** fieldset. That fallback is what bots and offline-fallback renders receive, so the page is always complete and SEO-safe.

## Rendering modes

| Mode     | Where the decision happens         | Best for |
|----------|------------------------------------|----------|
| `edge`   | Server-side, in Antlers, per render | SEO, no flash of default content |
| `client` | In the browser via the snippet      | Full-page caches / CDNs |
| `hybrid` | Server default + client refine      | Cached pages that still want first-paint personalisation |

In every mode, if the platform is slow or unreachable the addon renders the CMS-authored default. **Personalisation never blocks or breaks a page.**

## How it fits together

```
┌─────────────────────────┐         ┌──────────────────────────────┐
│  Statamic (this addon)   │         │  Mister Chameleon platform   │
│  • content + editing     │  POST   │  • decision engine           │
│  • native Antlers render │ ──────► │  • experiments + analytics   │
│  • Live Preview          │  /slot  │  • build pipeline (mc:sync)  │
└─────────────────────────┘ ◄────── └──────────────────────────────┘
        renders blocks        variant      single source of truth
```

The platform is the **single source of truth** for blocks and styling: `php please mc:sync` writes the platform's templates, fieldsets and tokens into the site, so the two never drift.

## Privacy and consent

Without consent the add-on remembers nothing about a visitor. The choice is made on the visit itself: referrer, UTM, device class and time. No cookie is set.

With consent for personalisation the visitor gets a first-party `mc_vid` cookie: a random UUID, kept for 1 year on **your** domain and not shared across sites. Then the platform also knows a returning visitor, their interests and the phase they are in. When the visitor changes the answer to no, the cookie is removed and the platform hears it, so a lead also leaves your ad audiences.

**`client` mode.** The browser script reads the answer of your cookie banner itself. There is nothing to set up here.

**`edge` and `hybrid` mode.** The choice is made on the server, which can only see the cookie your banner keeps the answer in. Name it in `.env`, with the text that is in it after a yes:

```dotenv
MISTER_CHAMELEON_CONSENT_COOKIE=CookieConsent
MISTER_CHAMELEON_CONSENT_PERSONALIZATION=preferences:true
MISTER_CHAMELEON_CONSENT_ANALYTICS=statistics:true
MISTER_CHAMELEON_CONSENT_ENRICHMENT=marketing:true
MISTER_CHAMELEON_CONSENT_ADVERTISING=marketing:true
```

These values are an example. Every banner writes its own cookie: accept all cookies on your site, open the developer tools of your browser, look at the cookies and copy what is in there. A category you leave out counts as a no. `ENRICHMENT` is looking up the company behind a visit. `ADVERTISING` is sharing somebody who filled in a form with Google, Meta or LinkedIn, for your audiences there. Without a yes to that, they stay out.

Do you know the answer in code? Then say so in `AppServiceProvider::boot()`:

```php
use MisterChameleon\Statamic\Support\Consent;

Consent::resolveUsing(fn ($request) => [
    'personalization' => $request->user()?->accepts_personalization === true,
    'advertising'     => $request->user()?->accepts_advertising === true,
]);
```

Return `null` when the visitor has not answered. The **Mister Chameleon** screen in the control panel shows what is set up.

`MISTER_CHAMELEON_CONSENT=always` remembers every visitor without an answer. Use it only when your site arranges the consent in another way. A browser that sends Global Privacy Control or Do Not Track still counts as a no.

### Recognising companies

In `client` mode the browser talks to the platform itself and there is nothing to set up. In `edge` and `hybrid` mode your server does the asking, so the platform sees the address of your server. To recognise the company behind a visit, let the add-on send the visitor's address along:

```dotenv
MISTER_CHAMELEON_SERVER_KEY=your-server-key
```

Copy the line from **Setup** in the platform and run `php artisan config:clear`. Keep this key secret. The tenant key is in your html, this one must never be.

- The address is sent only for a visitor who said yes to personalisation and to `ENRICHMENT` above. The platform uses it to look up the company. Mention this in your privacy statement.
- Is there a proxy or Cloudflare in front of your site? Then set up [trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) in Laravel, or your site sees the proxy instead of the visitor. The add-on then sends nothing, and the **Mister Chameleon** screen in the control panel says so.
- The company is known from the second page of a visit. The first page does not wait for the lookup.

### Your own forms

With `MISTER_CHAMELEON_SERVER_KEY` set, a Statamic form sent on your site goes on to the platform (`POST /api/v1/form`, after the response). The visitor is then a known lead from the next page on, and flows that start on a form run. This works in every mode.

- Only the email address, a name and a company go along, with the form's title (its handle when it has none, as the WordPress plugin sends the form's name) and the page path. Fields whose handle or label is `email`, `naam`, `name`, "Your name", "Je naam", `voornaam`/`achternaam`, `company` or `bedrijf` are found, and a field of type email always wins.
- Only a submission Statamic accepted goes on: the add-on listens on `SubmissionCreated`, so a spam or captcha listener on `FormSubmitted` can still reject it first. A honeypot hit, or a submission marked as spam, never goes on.
- Only for a visitor with the `mc_vid` cookie (set after a yes to personalisation) and never after a no in your cookie banner. The platform keeps the form only for a visitor it saw with consent before.
- Mention this in your privacy statement.

Detected bots always receive the default variant and never a cookie.

## Requirements

- PHP 8.2+
- Statamic 5 or 6
- A Mister Chameleon platform tenant
