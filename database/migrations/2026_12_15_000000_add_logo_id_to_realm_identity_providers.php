<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('realm_identity_providers', function (Blueprint $table): void {
            // Filename only, under storage/app/public/identity-provider-logos/.
            $table->string('logo_id')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('realm_identity_providers', function (Blueprint $table): void {
            $table->dropColumn('logo_id');
        });
    }
};
