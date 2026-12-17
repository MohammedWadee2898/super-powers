<?php

namespace App\Providers;

use App\Models\CashBox;
use App\Models\CashBoxPayment;
use App\Models\DisconnectionListItem;
use App\Models\MeterBox;
use App\Models\MeterReading;
use App\Models\SmsSetting;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Api\WebAppSession;
use App\Support\Branches\BranchDomainScope;
use App\Support\Branches\BranchSettings;
use App\Support\Branding\Brand;
use App\Support\Closing\ClosingLedgerSync;
use App\Support\Messaging\LogSmsGateway;
use App\Support\Messaging\SmsGateway;
use App\Support\Messaging\SmsGatewayFactory;
use App\Support\NotCommonPassword;
use App\Support\OperationsAlert;
use App\Support\Platform\PlanFeatures;
use App\Support\Reports\ReportCache;
use App\Support\UserDeviceAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The reading and closing schedules are read by every week and period calculation, so loaded once per request or job.
        // One per request: the sign-in that signs a device out and the response that says so share it.
        $this->app->scoped(UserDeviceAccess::class);
        $this->app->scoped(BranchSettings::class);

        // The company's identity is read once per request: every page, its head and its printouts show it.
        $this->app->scoped(Brand::class);

        // The company's plan is read once per request or job, and again in each company a process enters.
        $this->app->scoped(PlanFeatures::class);

        // SMS go out through the provider set up in the dashboard while it is on, else the gateway named in
        // services.sms.driver; until one is set up they're only logged. The server's account is the adopted install's
        // (Tenant::usesInstallDefaults): any other company sends only through its own.
        $this->app->bind(SmsGateway::class, function (Application $app): SmsGateway {
            $setting = SmsSetting::active();
            $gateways = $app->make(SmsGatewayFactory::class);

            if ($setting !== null) {
                return $gateways->make($setting->gatewayConfig(), $setting->country_code);
            }

            if (tenancy()->initialized && ! tenant()->usesInstallDefaults()) {
                return new LogSmsGateway;
            }

            return match (config('services.sms.driver')) {
                'http' => $gateways->make(config('services.sms.http'), (string) config('services.sms.country_code')),
                default => new LogSmsGateway,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Outside production a relation loaded row by row (N+1) throws, so tests and local use catch it.
        // A test reading a relation itself to check a result is not the app's N+1, so it may.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation, LazyLoadingViolationException $violation): void {
            $caller = collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
                ->first(fn (array $frame): bool => isset($frame['file']) && ! str_starts_with($frame['file'], base_path('vendor')));

            if (! str_starts_with($caller['file'] ?? '', base_path('tests'))) {
                throw $violation;
            }
        });
        BranchDomainScope::register();
        SubscriptionTransaction::observe(ClosingLedgerSync::class);
        Event::listen(function (QueueBusy $event): void {
            report(new RuntimeException("The {$event->connectionName}:{$event->queue} queue has {$event->size} jobs waiting."));
            // The queue is the platform's: the scheduler watches it outside any company, so only the log hears of it there.
            if (tenancy()->initialized) {
                OperationsAlert::notifySuperAdmins('queue-busy', (string) $event->size);
            }
        });
        // A background job that failed for good is one line in the log (its company comes from the log context);
        // the health check counts them for the platform panel. The exception itself is reported by the worker.
        Queue::failing(function (JobFailed $event): void {
            Log::error('A queued job failed.', [
                'job' => $event->job->resolveName(),
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'exception' => $event->exception::class,
            ]);
        });
        // Report figures stay cached until what they count changes (ReportCache).
        SubscriptionTransaction::updated(fn () => ReportCache::touch(ReportCache::HISTORY));
        // A subscription moved to another branch leaves its past lines where they were recorded (BranchReport), so the history stays cached.
        SubscriptionTransaction::created(function (SubscriptionTransaction $line): void {
            if ($line->created_at?->lt(now()->subMinute())) {
                ReportCache::touch(ReportCache::HISTORY);
            }
        });
        foreach ([SubscriptionTransaction::class, MeterReading::class, CashBox::class, CashBoxPayment::class, Subscription::class, MeterBox::class, DisconnectionListItem::class] as $model) {
            $model::saved(fn () => ReportCache::touch(ReportCache::ACTIVITY));
            $model::deleted(fn () => ReportCache::touch(ReportCache::ACTIVITY));
        }
        // Checked here, offline: long enough, letters and digits, and not a common or personal word.
        Password::defaults(fn (): Password => Password::min(10)->letters()->numbers()->rules([new NotCommonPassword]));

        // The company's name and logo: every plan has them, set by the Super Admin.
        Gate::define('manage-brand', fn (User $user): bool => $user->isSuperAdmin());
        Gate::define('view-billing', fn (User $user): bool => $user->isSuperAdmin());

        $this->defineApiV2RateLimits();
        $this->useHttpsUrls();
    }

    /**
     * In production with an https APP_URL every generated address (links,
     * redirects, signed URLs) is https, even when the TLS proxy in front
     * hands the request on as plain http. Behind a trusted proxy
     * (config/trustedproxy.php; Laravel Cloud's is trusted already) the
     * forwarded scheme and host are used too.
     */
    public function useHttpsUrls(): void
    {
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }

    /**
     * API v2's request limits: per address before sign-in, per token after
     * (the token's hash, as the limits run before the token is checked: the
     * APK's bearer token, or the web app's cookie, so people on one network
     * never share a limit), each inside its company. Signing in has its own
     * limits in the session controller.
     */
    private function defineApiV2RateLimits(): void
    {
        $company = fn (): string => (string) (tenant()?->getTenantKey() ?? 'central');
        $byAddress = fn (Request $request): string => $company().'|'.$request->ip();
        $byToken = function (Request $request) use ($company): string {
            $token = WebAppSession::token($request);

            return $company().'|'.($token !== null ? hash('sha256', $token) : $request->ip());
        };

        RateLimiter::for('v2-resolve', fn (Request $request): Limit => Limit::perMinute(20)->by($byAddress($request)));
        RateLimiter::for('v2-public', fn (Request $request): Limit => Limit::perMinute(60)->by($byAddress($request)));
        // The app asks the version now and then to know it can reach the server: many phones behind one address must not use up v2-public.
        RateLimiter::for('v2-version', fn (Request $request): Limit => Limit::perMinute(600)->by($byAddress($request)));
        RateLimiter::for('v2-read', fn (Request $request): Limit => Limit::perMinute(240)->by($byToken($request)));
        RateLimiter::for('v2-write', fn (Request $request): Limit => Limit::perMinute(60)->by($byToken($request)));
        RateLimiter::for('v2-sync', fn (Request $request): Limit => Limit::perMinute(60)->by($byToken($request)));
        RateLimiter::for('v2-sms', fn (Request $request): Limit => Limit::perMinute(20)->by($byToken($request)));
        RateLimiter::for('v2-diagnostics', fn (Request $request): Limit => Limit::perMinute(6)->by($byToken($request)));
    }
}
