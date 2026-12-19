<?php

namespace MisterChameleon\Statamic;

use Statamic\Providers\AddonServiceProvider;
use Statamic\Facades\CP\Nav;
use Illuminate\Cookie\Middleware\EncryptCookies;
use MisterChameleon\Statamic\Tags\Mc;
use MisterChameleon\Statamic\Console\SyncCommand;
use MisterChameleon\Statamic\Support\PlatformClient;
use MisterChameleon\Statamic\Support\VisitorContext;
use MisterChameleon\Statamic\Listeners\ForwardFormSubmission;
use Statamic\Events\SubmissionCreated;

class ServiceProvider extends AddonServiceProvider
{
    /**
     * Antlers tags shipped by the addon.
     *
     *   {{ mc:slot type="hero" }}      — render a personalised context slot
     *   {{ mc:ad type="cta" }}         — a place for an ad from the ad network
     *   {{ mc:snippet }}               — the browser script
     */
    protected $tags = [
        Mc::class,
    ];

    protected $commands = [
        SyncCommand::class,
    ];

    /**
     * A form of the site itself goes on to the platform, with the server key and
     * consent, once Statamic accepted it (see ForwardFormSubmission).
     */
    protected $listen = [
        SubmissionCreated::class => [
            ForwardFormSubmission::class,
        ],
    ];

    /**
     * Front-end routes shipped by the addon. Statamic registers these with the
     * `web` middleware at the site root (before its content catch-all), so the
     * Live Preview bridge is available at /mc-live-preview without each tenant
     * needing to define it in their own routes/web.php.
     */
    protected $routes = [
        'web' => __DIR__ . '/../routes/web.php',
        'cp'  => __DIR__ . '/../routes/cp.php',
    ];

    /**
     * Block render partials + fieldsets are published into the host site so the
     * platform's build pipeline (mc:sync) can keep them in lockstep.
     */
    public function bootAddon()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/mister_chameleon.php', 'mister_chameleon');

        $this->publishes([
            __DIR__ . '/../config/mister_chameleon.php' => config_path('mister_chameleon.php'),
        ], 'mister-chameleon-config');

        $this->publishes([
            __DIR__ . '/../resources/fieldsets' => resource_path('fieldsets'),
            __DIR__ . '/../resources/views/blocks' => resource_path('views/vendor/mister-chameleon/blocks'),
            __DIR__ . '/../resources/css' => resource_path('css'),
        ], 'mister-chameleon-blocks');

        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'mister-chameleon');

        // The browser script has to read the visitor id, so it is not encrypted.
        // It is a random number. Laravel 11 and up: EncryptCookies::except().
        // Laravel 10 (Statamic 5) has no except(), so the app's own EncryptCookies
        // middleware is told when the container makes it (disableFor() exists on
        // every version). Otherwise it turns the script's plain cookie into null
        // and encrypts the one this add-on sets. VisitorContext also reads the raw
        // Cookie header as a last resort.
        if (method_exists(EncryptCookies::class, 'except')) {
            EncryptCookies::except(VisitorContext::COOKIE);
        }
        $this->app->resolving(EncryptCookies::class, function ($middleware) {
            if (method_exists($middleware, 'disableFor')) {
                $middleware->disableFor(VisitorContext::COOKIE);
            }
        });

        // A native CP entry for the add-on (Tools section) — the equivalent of a
        // WordPress plugin settings/details screen.
        Nav::extend(function ($nav) {
            $nav->tools('Mister Chameleon')
                ->route('mister_chameleon.index')
                ->icon('earth');
        });
    }

    public function register()
    {
        parent::register();

        // Single shared platform client (decision engine API) per request.
        $this->app->singleton(PlatformClient::class, function () {
            return new PlatformClient(
                baseUrl: config('mister_chameleon.api_url'),
                tenantKey: config('mister_chameleon.tenant_key'),
                timeout: (float) config('mister_chameleon.timeout', 1.5),
                cacheTtl: (int) config('mister_chameleon.cache_ttl', 60),
                serverKey: config('mister_chameleon.server_key'),
            );
        });
    }
}
