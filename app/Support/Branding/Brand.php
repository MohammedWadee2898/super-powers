<?php

namespace App\Support\Branding;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * The company a copy of Super Powers works for, as its subscribers see it:
 * its name (and an English one) and one small logo, shown in the top bar,
 * on the sign-in page, on receipts and on every printout, so a subscriber
 * knows who they pay.
 *
 * Everything else about the look is Super Powers' own and the same for every
 * company (resources/brand/platform.json, theme.css): a company cannot change
 * colours, fonts or the design.
 *
 * The name and logo are kept on the company's local disk (brand/brand.json)
 * and its logo on the public disk under brand/. A new logo replaces the old
 * file, so the company's storage never grows. Until the company sets its
 * own, the adopted install shows its shipped name and logo
 * (resources/brand/default.json) and any other company its registered name
 * with the neutral mark.
 */
class Brand
{
    /** The mark a company shows until it uploads its own logo: no company's. */
    public const NEUTRAL_LOGO = '/images/logo-neutral.svg';

    /** The logo files a company may upload, by extension (no SVG). */
    public const LOGO_TYPES = ['png', 'jpg', 'jpeg', 'webp'];

    /** How long a save waits for another save of the same company to finish, in seconds. */
    public const LOCK_WAIT_SECONDS = 5;

    /** The largest logo, in kilobytes. */
    public const MAX_LOGO_KILOBYTES = 200;

    /** The widest and tallest logo, in pixels. */
    public const MAX_LOGO_PIXELS = 512;

    /** Where the name and logo are kept, on the local disk. */
    private const STORED = 'brand/brand.json';

    /** Where the logo is kept, on the public disk. */
    private const LOGO_DIRECTORY = 'brand';

    /** @var array{name: string, nameEnglish: ?string, logo: ?string}|null */
    private ?array $profile = null;

    /**
     * The company's name, English name and logo (a path on the public disk,
     * or an address under public/ starting with "/"); null for none set.
     *
     * @return array{name: string, nameEnglish: ?string, logo: ?string}
     */
    public function profile(): array
    {
        if ($this->profile !== null) {
            return $this->profile;
        }

        try {
            $stored = json_decode(Storage::disk('local')->get(self::STORED) ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $stored = null;
        }

        $defaults = self::defaults();
        $text = fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;

        return $this->profile = [
            'name' => $text($stored['name'] ?? null) ?? $defaults['name'],
            'nameEnglish' => is_array($stored) ? $text($stored['nameEnglish'] ?? null) : $defaults['nameEnglish'],
            'logo' => $text($stored['logo'] ?? null) ?? $defaults['logo'],
        ];
    }

    /**
     * What every page gets: the company's names, its logo's address and the
     * platform's fixed print colour.
     *
     * @return array{name: string, nameEnglish: ?string, logo: string, printColor: string}
     */
    public function forPage(): array
    {
        return [
            'name' => $this->profile()['name'],
            'nameEnglish' => $this->profile()['nameEnglish'],
            'logo' => $this->logoUrl(),
            'printColor' => self::printColor(),
        ];
    }

    /**
     * Whether the company has uploaded a logo of its own.
     */
    public function hasOwnLogo(): bool
    {
        $logo = $this->profile()['logo'];

        return $logo !== null && ! str_starts_with($logo, '/');
    }

    /**
     * The address of the company's logo: its own, else the neutral mark.
     */
    public function logoUrl(): string
    {
        $logo = $this->profile()['logo'] ?? self::NEUTRAL_LOGO;

        return str_starts_with($logo, '/') ? $logo : Storage::disk('public')->url($logo);
    }

    /**
     * Save the names and, if given, a new logo (validated by the request); the
     * replaced file is deleted. `$removeLogo` goes back to the default mark.
     * One save at a time per company, so a second one never sweeps away the
     * logo the first just stored.
     *
     * @throws ValidationException
     */
    public function update(string $name, ?string $nameEnglish, ?UploadedFile $logo = null, bool $removeLogo = false): void
    {
        $company = tenancy()->initialized ? tenant()->getTenantKey() : 'central';

        try {
            Cache::lock('brand-update:'.$company, 30)->block(self::LOCK_WAIT_SECONDS, function () use ($name, $nameEnglish, $logo, $removeLogo): void {
                $this->profile = null;
                $path = match (true) {
                    $logo !== null => $logo->storeAs(self::LOGO_DIRECTORY, 'logo-'.substr(hash_file('sha256', $logo->getRealPath()), 0, 16).'.'.$logo->extension(), 'public'),
                    $removeLogo => null,
                    default => $this->hasOwnLogo() ? $this->profile()['logo'] : null,
                };

                Storage::disk('local')->put(self::STORED, json_encode(['name' => $name, 'nameEnglish' => $nameEnglish, 'logo' => $path], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $this->profile = null;
                self::removeUnusedLogos($path);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['logo' => __('Another save of the name and logo is in progress. Try again in a moment.')]);
        }
    }

    /**
     * Delete every file under the public disk's brand/ but the logo in use.
     */
    public static function removeUnusedLogos(?string $kept): void
    {
        Storage::disk('public')->delete(array_values(array_filter(
            Storage::disk('public')->files(self::LOGO_DIRECTORY),
            fn (string $file): bool => $file !== $kept,
        )));
    }

    /**
     * The colour of the lines on a printout: Super Powers' navy, the same for every company.
     */
    public static function printColor(): string
    {
        return json_decode((string) file_get_contents(resource_path('brand/platform.json')), true)['colors']['print'];
    }

    /**
     * The name and logo a company has before it sets its own: the adopted
     * install's shipped ones (Tenant::usesInstallDefaults), else the
     * company's registered name and no logo (the neutral mark shows).
     *
     * @return array{name: string, nameEnglish: ?string, logo: ?string}
     */
    public static function defaults(): array
    {
        if (tenancy()->initialized && ! tenant()->usesInstallDefaults()) {
            return ['name' => tenant()->name, 'nameEnglish' => null, 'logo' => null];
        }

        return json_decode((string) file_get_contents(resource_path('brand/default.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
