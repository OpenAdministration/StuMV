<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('committee_welcome_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('realm')->index();
            $table->foreign('realm')->references('uid')->on('realms')->cascadeOnDelete();
            $table->string('committee_dn')->unique();
            $table->boolean('enabled')->default(false);
            $table->text('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('committee_welcome_messages');
    }
};
