<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realm_security_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('realm')->unique();
            $table->string('two_factor_mode')->default('off');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('realm_security_settings');
    }
};
