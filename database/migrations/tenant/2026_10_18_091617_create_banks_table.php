<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('logo_path')->nullable();
            $table->boolean('is_receiver')->default(true);
            $table->boolean('is_sender')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach ([
            ['بنك فلسطين', true],
            ['محفظة بالباي', true],
            ['جوال باي', true],
            ['البنك الإسلامي الفلسطيني', true],
            ['البنك الإسلامي العربي', true],
            ['بنك القدس', false],
        ] as [$name, $receiver]) {
            DB::table('banks')->insert(['name' => $name, 'is_receiver' => $receiver, 'is_sender' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('banks');
    }
};
