<?php

namespace App\Http\Middleware;

use App\Enums\PlanFeature;
use App\Support\Platform\PlanFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSupportedMobileApp
{
    public const OUTDATED_MESSAGE = 'نسخة التطبيق على هذا الجهاز قديمة. حدّث التطبيق إلى آخر نسخة ثم أعد المحاولة؛ القراءات والمسودات المحفوظة على الجهاز تبقى كما هي.';

    /**
     * The header in which the field app sends its build number (its Android
     * versionCode; the Flutter app's last release was build 9). Builds made
     * before the header existed send none, and count as build 0.
     */
    public const BUILD_HEADER = 'X-App-Build';

    /** The routes any build may call: signing out. */
    protected const SIGN_OUT_ROUTES = ['mobile.logout', 'mobile.v1.logout'];

    /**
     * Turn away a field app older than `powercollect.mobile_app_min_build`,
     * with a 426 that says to update and where to download the app, so an
     * old app is never sent replies it no longer understands. Signing out
     * stays open to any build. With no minimum set, every build is served.
     * A company whose plan leaves the app out is refused first.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The field app is a feature of the company's plan; signing out stays open.
        if (! $request->routeIs('mobile.logout', 'mobile.v1.logout') && ! app(PlanFeatures::class)->allows(PlanFeature::MobileApp)) {
            return response()->json(['message' => 'تطبيق الهاتف غير متاح في خطة شركتك. تواصل مع إدارة الشركة.'], Response::HTTP_FORBIDDEN);
        }

        $minimumBuild = (int) config('powercollect.mobile_app_min_build');

        if ($minimumBuild > 0 && ! $request->routeIs(...static::SIGN_OUT_ROUTES) && $this->build($request) < $minimumBuild) {
            return $this->outdated();
        }

        return $next($request);
    }

    protected function outdated(): Response
    {
        return response()->json([
            'message' => self::OUTDATED_MESSAGE,
            'download_url' => config('powercollect.mobile_app_url'),
        ], Response::HTTP_UPGRADE_REQUIRED);
    }

    protected function build(Request $request): int
    {
        $build = (string) $request->header(self::BUILD_HEADER, '');

        return ctype_digit($build) ? (int) $build : 0;
    }
}
