# Changelog

All notable changes to `mister-chameleon/statamic` are documented here.
This project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.8.1] — Unreleased

### Fixed
- **A rejected form no longer goes on.** The add-on listened on `FormSubmitted`, which fires before
  Statamic accepts the submission: a spam or captcha listener that came later could still reject it,
  while the address was already on its way to the platform. It now listens on `SubmissionCreated`,
  which fires only for an accepted submission (after it is saved, or at that point for a form that
  does not store submissions; for a form with more pages once, at the end). A honeypot hit still
  never goes on, and a submission marked as spam (Statamic 6) is skipped.
- **Forms are passed on with Laravel 10 (Statamic 5).** `EncryptCookies::except()` only exists from
  Laravel 11, so on Laravel 10 the app's EncryptCookies middleware could not decrypt the plain
  `mc_vid` the browser script writes and turned it into nothing: no form was passed on, and in
  `client` mode the add-on even removed the script's cookie as unreadable. The add-on now calls
  `disableFor('mc_vid')` on the app's middleware when Laravel makes it (all versions), and reads
  the raw `Cookie` header as a last resort, with the same strict rule as the platform (8 to 100
  letters, digits, `-` and `_`).
- A field of type email now wins over a field whose handle says email.
- Labels count too, not only handles: "Your name", "Je naam", "Uw naam" and `your_name` are found.
- The form's **title** goes along as its name, as the WordPress plugin sends it, so a flow that
  filters on the form name works the same on both. The handle when there is no title.
- The call that passes a form on is capped at 2 seconds (was 5) and follows no redirects. It runs
  after the response, but outside PHP-FPM the visitor waits for it.

## [1.8.0] — 2026-12-18

### Added
- **Your own forms make a known lead.** When a visitor sends a Statamic form on your site, the
  add-on passes the email address, a name and a company on to the platform, after the page is
  sent. From the next page on the visitor is a known lead, and flows that start on "a form" run.
  In every mode. Needs `MISTER_CHAMELEON_SERVER_KEY` (Setup in the platform) and the platform
  endpoint `/api/v1/form` (jmulders/mister-chameleon#944). Without the key nothing changes.
- Only for a visitor with the `mc_vid` cookie, which is set only after a yes to personalisation,
  and never after a no in your cookie banner. The platform checks consent once more. The rest of
  the form stays on your site, and nothing of it is logged.

## [1.7.0] — 2026-12-17

### Added
- **Taking consent back reaches the platform.** When a visitor who said yes before refuses, the
  add-on removed the `mc_vid` cookie and told nobody, so an earlier yes to advertising stayed for
  up to 90 days. Now the platform hears it once, after the page is sent. A lead then leaves your
  audiences at Google, Meta and LinkedIn at the next sync. There is nothing to set up.

## [1.6.0] — 2026-12-17

### Added
- **The answer to advertising goes along.** The platform only puts somebody who filled in a form
  in an audience at Google, Meta or LinkedIn after a yes to advertising. Name the text of your
  cookie banner in `MISTER_CHAMELEON_CONSENT_ADVERTISING`, or pass `'advertising' => true` in
  `Consent::resolveUsing()`. Without it nothing else changes, and those people stay out of your
  audiences. With a published `config/mister_chameleon.php`, add the `advertising` line there.

## [1.5.0] — 2026-12-17

### Added
- **Recognising companies works in `edge` and `hybrid` mode.** There the platform saw the
  address of your server, never the visitor's. With `MISTER_CHAMELEON_SERVER_KEY` in `.env`
  (copy it from Setup in the platform) the add-on sends the visitor's address along, only after
  a yes to enrichment. Without the key nothing changes. The company is known from the second
  page of a visit. Run `php artisan config:clear` after it. `client` mode needs nothing: there
  the browser script does it.
- A "Recognising companies" line on the control-panel page, which says what is missing.

## [1.4.0] — 2026-12-16

### Added
- **Personal links of leads work in `edge` and `hybrid` mode.** Somebody who follows a personal
  link from an email or a letter is recognised, with consent, so your rules can use the company,
  the letter and the step in a flow. `client` mode needs no update: there the browser script does it.

## [1.3.0] — 2026-12-16

### Changed
- **No visitor cookie without consent.** In every mode the server set the `mc_vid` cookie
  (1 year) on the first page, without looking at the visitor's answer to the cookie banner,
  and did not tell the platform about consent. Now `edge` and `hybrid` set it only after a
  yes, and pass the answer on. A cookie that is there without a yes is removed.
  **To do when you update a site in `edge` or `hybrid` mode:** name your banner's cookie in
  `.env` (see "Privacy and consent" in the README). Until then visitors are not remembered
  on the server. Campaign, referrer, device and time keep working. Run
  `php artisan config:clear` after it.
- In `client` mode the server sets no cookie at all. The browser script keeps the id.

### Added
- `MISTER_CHAMELEON_CONSENT_*` settings, `Consent::resolveUsing()`, and a "Consent" line on
  the control-panel page.

### Fixed
- A page with several slots gave a new visitor a different id per slot, so one visitor
  could count as several.
- The `mc_vid` cookie was encrypted, so in `hybrid` mode the browser script could not read it.
- For a minute a visitor could get the choice of another campaign or language
  on the same page. Everything the choice depends on is now part of the cache key.

## [1.2.0] — 2026-12-16

### Added
- **Ads.** `{{ mc:ad type="cta" }}` marks a place for an ad from the ad network, in
  every rendering mode. As a tag pair it shows its content when no ad fits. An
  "Advertisement" block for the page builder comes with it (`mrc_ad_block`, and a set
  in `mc_page_blocks`). Live Preview shows a note in its place. Needs "Ads on this
  site" in the platform, set to every ad account that approved the site.
- `{{ mc:snippet }}` takes `ads="true"` and `forms="true"`, to load the script in `edge`
  mode for an ad or a form it cannot see (inside `{{ cache }}`, or below the tag).

### Fixed
- **`{{ mc:slot }}` and `{{ mc:snippet }}` rendered nothing.** The tags were registered
  as `slot` and `snippet`, without the `mc` the documentation uses. They are now methods
  of one `mc` tag. The unintended `{{ slot }}` and `{{ snippet }}` are gone: if you used
  those, add `mc:`.
- Forms (`{{ mc:slot type="form:…" }}`) stayed empty in `edge` mode, because
  `{{ mc:snippet }}` loaded nothing there. It now loads the script on a page with a form
  or an ad.

## [1.1.0] — 2026-09-04

### Added
- **Control-panel page.** A native "Mister Chameleon" screen in the Statamic CP
  (`/cp/mister-chameleon`, with its own nav item) showing whether the add-on is
  connected and the effective configuration — tenant key (masked), API URL, mode,
  timeout, cache TTL, provisioning — plus links to the platform dashboard, docs
  and support. Read-only and env-driven; it makes no network call on load, so it
  is always fast and safe to open.
- **Adaptive form blocks.** `{{ mc:slot type="form:<key>" }}` now emits a
  `data-mc-block` container for the browser snippet to fill and wire. Forms are
  interactive — submit, validation, thank-you — so they have no server-side path
  and render client-side in every mode, `edge` included. Requires
  `{{ mc:snippet }}` on the page.

## [1.0.0] — 2026-07-23

### Added
- `{{ mc:slot }}` now sends the page's editor-set meta keywords (from the
  `keywords` / `seo_keywords` / `meta_keywords` field, or SEO Pro's `seo.keywords`)
  to the platform as `page.keywords`, so interest-profile scoring works in
  edge mode — matching what the JS snippet reads from `<meta name="keywords">`.

### Changed
- `VisitorContext` now mints and persists a stable first-party `mc_vid` cookie
  (random UUID, 1 year, SameSite=Lax) and sends it in `tokens.mc_vid` as the
  platform's primary session key. This replaces the daily-rotating fingerprint as
  the identity, so behavioural context (funnel stage, interest, returning
  visitor) accumulates across pageviews and days, and no longer collides between
  people behind the same IP/User-Agent. The fingerprint remains a coarse fallback.

### Fixed
- `{{ mc:snippet }}` in `client`/`hybrid` mode now loads the universal snippet at
  `/api/snippet.js` (with `data-site-key`) — the same runtime as the WordPress
  plugin — instead of the non-existent `/snippet/v1.js`. In `edge` mode the tag
  is now correctly a no-op (variants are resolved server-side).

### Added (initial release)
- Initial addon scaffold.
- `{{ mc:slot }}` Antlers tag — per-visitor context-slot resolution (edge / client / hybrid).
- `{{ mc:snippet }}` Antlers tag — client runtime for client/hybrid modes.
- `PlatformClient` — decision-engine API client (`POST /api/v1/slot`).
- `VisitorContext` — privacy-first first-party signal builder.
- `php please mc:sync` — pulls platform-managed fieldsets, block templates and design tokens (`/api/v1/provision/manifest`).
- Context-slot fieldset, starter block template and design tokens (offline fallbacks until first sync).

[Unreleased]: https://github.com/jmulders/mister-chameleon-statamic/compare/v1.2.0...HEAD
[1.2.0]: https://github.com/jmulders/mister-chameleon-statamic/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/jmulders/mister-chameleon-statamic/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/jmulders/mister-chameleon-statamic/releases/tag/v1.0.0
