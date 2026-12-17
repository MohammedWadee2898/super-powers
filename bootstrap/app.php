<?php

use App\Http\Middleware\AuthenticateApiV2Token;
use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureBranchDomainAccess;
use App\Http\Middleware\EnsureFinancialAuditorAccess;
use App\Http\Middleware\EnsureIdempotentOperation;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsurePlatformArea;
use App\Http\Middleware\EnsureSupportedApiV2App;
use App\Http\Middleware\EnsureSupportedMobileApp;
use App\Http\Middleware\EnsureUserDeviceAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\ResolveBranchDomain;
use App\Http\Middleware\ResolveBranchView;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Api\ApiError;
use App\Support\Api\ApiErrors;
use App\Support\Tenancy\MissingCompanyDatabase;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'mobile.auth' => AuthenticateMobileToken::class,
            'mobile.supported' => EnsureSupportedMobileApp::class,
            'platform.area' => EnsurePlatformArea::class,
            'v2.auth' => AuthenticateApiV2Token::class,
            'v2.supported' => EnsureSupportedApiV2App::class,
            'v2.idempotent' => EnsureIdempotentOperation::class,
            'v2.feature' => EnsurePlanFeature::class,
        ]);
        // The platform panel has its own sign-in, apart from the company's.
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->routeIs('platform.*', 'central-*') ? route('platform.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request): string => $request->routeIs('platform.*', 'central-*') ? route('platform.companies.index') : route('dashboard'));
        // Every response, the API's and the error pages' too, carries the security headers.
        $middleware->append(SecurityHeaders::class);
        $middleware->prepend(ResolveBranchDomain::class);
        // The company is found by the address first (prepended last, so it runs first): the branch domains are looked up inside it.
        $middleware->prepend(IdentifyTenant::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureBranchDomainAccess::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveBranchView::class);
        // The app's token is checked before a route's record is looked up, so a visitor cannot learn which records exist.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateMobileToken::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateApiV2Token::class);
        // The company routes are not served on the platform's own domains, and a session is only good in the company it began in.
        $middleware->api(prepend: [PreventAccessFromCentralDomains::class]);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ScopeSessions::class);
        $middleware->web(prepend: [PreventAccessFromCentralDomains::class], append: [
            ScopeSessions::class,
            EnsureBranchDomainAccess::class,
            ResolveBranchView::class,
            EnsureAccountIsActive::class,
            EnsurePasswordChanged::class,
            EnsureUserDeviceAccess::class,
            EnsureFinancialAuditorAccess::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A company whose database is missing is that company's problem: a 503 page or JSON error, logged with its id.
        $exceptions->report(function (Throwable $exception) {
            if (MissingCompanyDatabase::matches($exception)) {
                MissingCompanyDatabase::report($exception);

                return false;
            }
        });
        $exceptions->render(fn (Throwable $exception, Request $request) => MissingCompanyDatabase::matches($exception) ? MissingCompanyDatabase::render($request) : null);

        // API v2 answers every error in its one shape, in Arabic, with a stable code.
        $exceptions->dontReport(ApiError::class);
        $exceptions->render(fn (Throwable $exception, Request $request) => ApiErrors::render($exception, $request));

        // No permission, not found, expired and the like are Arabic pages in the app's own layout, with a way back;
        // opening a page without permission says only that it is not open to the account, with the way back.
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response) {
            // Outside a company (the platform's domains, an unknown or stopped company) there is no company layout to show.
            if (! tenancy()->initialized) {
                return null;
            }

            $showsPage = in_array($response->statusCode(), [403, 404, 405, 419, 429], true)
                || (in_array($response->statusCode(), [500, 503], true) && ! config('app.debug'));

            if ($showsPage && ! $response->request->is('api/*') && ! $response->request->expectsJson()) {
                $page = $response->render('Error', [
                    'status' => $response->statusCode(),
                    'blank' => $response->statusCode() === 403 && $response->request->isMethodSafe(),
                ])->withSharedData()->toResponse($response->request);

                // The headers that tell the caller what to do next (the methods allowed, when to retry) stay.
                foreach (['Allow', 'Retry-After'] as $name) {
                    if ($response->response->headers->has($name)) {
                        $page->headers->set($name, $response->response->headers->get($name));
                    }
                }

                return $page;
            }
        });
    })->create();
