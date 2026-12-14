<?php

use App\Support\Branding\Brand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * A company keeps only its name, English name and main logo (Brand): its
 * stored identity is cut down to them, and the other logos it had (for dark
 * backgrounds, the browser and printing) are deleted. Colours, design,
 * tokens and CSS are dropped. Safe on every company and on a second run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $stored = json_decode(Storage::disk('local')->get('brand/brand.json') ?? 'null', true);

        if (! is_array($stored) || ! isset($stored['company'])) {
            return;
        }

        // Only a shipped image or a file stored by the brand screen; anything else (a hand-edited path) is dropped.
        $logo = $stored['logos']['main'] ?? null;
        $logo = match (true) {
            is_string($logo) && preg_match('~^/images/[\w./-]+$~', $logo) === 1 && ! str_contains($logo, '..') => $logo,
            is_string($logo) && preg_match('~^brand/[\w.-]+$~', $logo) === 1 && ! str_contains($logo, '..') && Storage::disk('public')->exists($logo) => $logo,
            default => null,
        };

        Storage::disk('local')->put('brand/brand.json', json_encode([
            'name' => $stored['company']['name'] ?? null,
            'nameEnglish' => $stored['company']['nameEnglish'] ?? null,
            'logo' => $logo,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        Brand::removeUnusedLogos($logo);
    }

    public function down(): void
    {
        //
    }
};
