<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('realm_terms', function (Blueprint $table): void {
            $table->id();
            $table->string('realm')->unique();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        // every published text is kept, so it stays clear what someone agreed to
        Schema::create('realm_terms_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('realm')->index();
            $table->text('content');
            $table->timestamps();
        });

        Schema::create('terms_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('realm_terms_version_id')->constrained()->cascadeOnDelete();
            $table->string('realm');
            $table->string('username');
            $table->timestamp('created_at')->nullable();
            $table->unique(['realm_terms_version_id', 'realm', 'username']);
            $table->index(['realm', 'username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_acceptances');
        Schema::dropIfExists('realm_terms_versions');
        Schema::dropIfExists('realm_terms');
    }
};
