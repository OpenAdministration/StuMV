<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('realm_security_settings')->where('two_factor_mode', 'off')->update(['two_factor_mode' => 'optional']);

        Schema::table('realm_security_settings', function (Blueprint $table): void {
            $table->string('two_factor_mode')->default('optional')->change();
        });
    }

    public function down(): void
    {
        Schema::table('realm_security_settings', function (Blueprint $table): void {
            $table->string('two_factor_mode')->default('off')->change();
        });
    }
};
