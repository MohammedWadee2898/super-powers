<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each bank or e-wallet says which it is (BankKind), which picks its icon.
 * The ones already there are sorted by name: محفظة، «باي»، Pay or Wallet
 * make an e-wallet, anything else a bank; the company can change it after.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banks', function (Blueprint $table): void {
            $table->string('kind', 16)->default('bank')->after('name');
        });

        DB::table('banks')->orderBy('id')->get(['id', 'name'])
            ->filter(fn (object $bank): bool => preg_match('/محفظ|باي|pay|wallet/iu', $bank->name) === 1)
            ->each(fn (object $bank) => DB::table('banks')->where('id', $bank->id)->update(['kind' => 'wallet']));
    }

    public function down(): void
    {
        Schema::table('banks', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
