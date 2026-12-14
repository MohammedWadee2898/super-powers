<?php

namespace App\Support\Platform;

use App\Models\PlatformSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The Super Powers identity the landing page and the panel show: the
 * defaults in resources/brand/platform.json, with the name and logos the
 * owner set in the panel on top (kept in the central database, the logo
 * files on the public disk under platform/).
 */
class PlatformIdentity
{
    private const KEY = 'identity';

    /** @var list<string> */
    public const NAMES = ['name', 'nameEnglish', 'tagline'];

    /** @var list<string> */
    public const LOGOS = ['main', 'light', 'icon'];

    /**
     * @return array{name: string, nameEnglish: string, shortName: string, tagline: string, logos: array<string, ?string>}
     */
    public function forPage(): array
    {
        $defaults = json_decode((string) file_get_contents(resource_path('brand/platform.json')), true);
        $saved = $this->saved();
        $logos = $defaults['logos'];

        foreach (self::LOGOS as $variant) {
            if (isset($saved['logos'][$variant])) {
                $logos[$variant] = Storage::disk('public')->url($saved['logos'][$variant]);
            }
        }

        return [...$defaults['company'], ...array_intersect_key($saved, array_flip(self::NAMES)), 'logos' => $logos];
    }

    /**
     * Save the names and replace the logos given; a replaced file is removed.
     *
     * @param  array<string, ?string>  $names
     * @param  array<string, UploadedFile>  $logos
     */
    public function update(array $names, array $logos): void
    {
        $saved = $this->saved();
        $replaced = [];

        foreach ($logos as $variant => $file) {
            $replaced[] = $saved['logos'][$variant] ?? null;
            $saved['logos'][$variant] = $file->store('platform', 'public');
        }

        // A name left empty keeps the platform's default.
        $names = array_filter(array_intersect_key($names, array_flip(self::NAMES)), fn (?string $name): bool => filled($name));
        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => [...array_diff_key($saved, array_flip(self::NAMES)), ...$names]]);
        Storage::disk('public')->delete(array_filter($replaced));
    }

    /**
     * @return array<string, mixed>
     */
    private function saved(): array
    {
        return PlatformSetting::query()->find(self::KEY)?->value ?? [];
    }
}
