<?php

namespace App\Providers;

use App\Http\Middleware\HandlePlatformInertiaRequests;
use App\Http\Middleware\UsePlatformGuard;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use RuntimeException;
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

        // Every log line written inside a company names it (its code; nothing about a person).
        Event::listen(TenancyBootstrapped::class, fn (TenancyBootstrapped $event) => Context::add('tenant', $event->tenancy->tenant->getTenantKey()));
        Event::listen(RevertedToCentralContext::class, fn () => Context::forget('tenant'));

        // A suspended company's queued work does not run (its company was entered for the job just before): the job
        // fails with the reason, kept with the failed jobs to retry once the company is back. A job run at once
        // (sync) is the operator's own work inside the company, and cannot be stopped here.
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            // A company being restored from a backup: its job waits two minutes and is not run now.
            if ($event->connectionName !== 'sync' && tenancy()->initialized && tenant()->isRestoring()) {
                $event->job->release(120);
                $event->job->delete();

                return;
            }

            if ($event->connectionName !== 'sync' && tenancy()->initialized && ! tenant()->isActive()) {
                Log::warning('A job of the suspended company '.tenant('id').' was not run.', ['job' => $event->job->resolveName()]);
                $event->job->fail(new RuntimeException('The company '.tenant('id').' is suspended; its job was not run.'));
            }
        });

        // The platform's own pages (the landing page and the panel): the web stack without the company's middleware.
        $router->middlewareGroup('central', [
            UsePlatformGuard::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            SubstituteBindings::class,
            HandlePlatformInertiaRequests::class,
        ]);

        // Loaded before the company routes, so on a central domain its routes are matched first.
        $this->loadRoutesFrom(base_path('routes/central.php'));
        // The web app, on both the platform's and the companies' addresses.
        $this->loadRoutesFrom(base_path('routes/app.php'));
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
