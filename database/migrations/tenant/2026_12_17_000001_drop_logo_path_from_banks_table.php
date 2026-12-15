<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Banks and e-wallets are drawn with an icon by kind, not an image: the
 * uploaded logos under the public disk's bank-logos/ folder (and only that
 * folder) are deleted, and the column that named them is dropped. Safe on
 * every company and on a second run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Storage::disk('public')->deleteDirectory('bank-logos');

        if (Schema::hasColumn('banks', 'logo_path')) {
            Schema::table('banks', function (Blueprint $table): void {
                $table->dropColumn('logo_path');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('banks', 'logo_path')) {
            Schema::table('banks', function (Blueprint $table): void {
                $table->string('logo_path')->nullable()->after('name');
            });
        }
    }
};
