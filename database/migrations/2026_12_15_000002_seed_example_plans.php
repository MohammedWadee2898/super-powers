<?php

use Database\Seeders\PlatformPlanSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * The example plans, so a fresh platform's landing page has plans to show
 * until the owner edits them in the panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PlatformPlanSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
