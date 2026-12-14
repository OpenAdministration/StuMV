<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The login session a token belongs to, kept across refreshes (sid, auth_time, amr of the ID token). */
    public function up(): void
    {
        Schema::table('oauth_access_tokens', function (Blueprint $table): void {
            $table->string('oidc_sid', 100)->nullable()->index();
            $table->unsignedBigInteger('oidc_auth_time')->nullable();
            $table->json('oidc_amr')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_access_tokens', function (Blueprint $table): void {
            $table->dropIndex(['oidc_sid']);
            $table->dropColumn(['oidc_sid', 'oidc_auth_time', 'oidc_amr']);
        });
    }

    public function getConnection(): ?string
    {
        return $this->connection ?? config('passport.connection');
    }
};
