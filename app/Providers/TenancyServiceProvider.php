<?php

namespace App\Providers;

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Stancl\Tenancy\Listeners\BootstrapTenancy;
use Stancl\Tenancy\Listeners\RevertToCentralContext;

/**
 * Switches the application between the platform (central) and a company
 * (tenant): entering a company runs the bootstrappers in config/tenancy.php,
 * leaving it reverts them, and what was resolved for one company (its
 * identity, its branch settings) is forgotten. Creating a company never
 * creates its database by itself: `tenants:create` and `tenants:adopt` do.
 */
class TenancyServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        Event::listen(TenancyInitialized::class, BootstrapTenancy::class);
        Event::listen(TenancyEnded::class, RevertToCentralContext::class);
        Event::listen([TenancyBootstrapped::class, RevertedToCentralContext::class], function (): void {
            $this->app->forgetScopedInstances();
            $this->forgetOpenedSessions();
        });

        // The platform's own pages: the web stack without the company's middleware.
        $router->middlewareGroup('central', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            SubstituteBindings::class,
        ]);

        // Loaded before the company routes, so on a central domain its routes are matched first.
        $this->loadRoutesFrom(base_path('routes/central.php'));
    }

    /**
     * A session store keeps the connection it was opened on, and a guard the
     * user it found; in a process that serves more than one company (a test,
     * a worker) the next company opens its own. A fresh request has opened
     * neither when its company is found.
     */
    private function forgetOpenedSessions(): void
    {
        if ($this->app->resolved('session')) {
            $this->app['session']->forgetDrivers();
            $this->app->forgetInstance('session.store');
            $this->app->forgetInstance('redirect');
            Redirect::clearResolvedInstance('redirect');
        }

        if ($this->app->resolved('auth')) {
            $this->app['auth']->forgetGuards();
        }
    }
}
