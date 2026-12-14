<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_provider_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('provider_id')->constrained('realm_identity_providers')->cascadeOnDelete();
            $table->string('external_sub');
            $table->foreignId('user_id')->constrained('user')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['provider_id', 'external_sub']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_provider_links');
    }
};
