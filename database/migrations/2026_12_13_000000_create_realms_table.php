<?php

use App\Ldap\Community;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** activity_logs is left out on purpose: entries may outlive their realm. */
    private const array REFERENCING_COLUMNS = [
        'account_deletion_marks' => 'realm',
        'group_mailman_lists' => 'realm',
        'invitations' => 'realm',
        'mailman_domain_realms' => 'realm',
        'membership_export_templates' => 'realm',
        'oauth_clients' => 'community_uid',
        'password_reset_tokens' => 'realm',
        'profile_pictures' => 'realm',
        'realm_branding' => 'realm',
        'realm_contacts' => 'realm',
        'realm_identity_providers' => 'realm',
        'realm_security_settings' => 'realm',
        'realm_terms' => 'realm',
        'realm_terms_versions' => 'realm',
        'role_user_relation' => 'realm',
        'terms_acceptances' => 'realm',
        'user' => 'realm',
        'user_additional_emails' => 'realm',
    ];

    public function up(): void
    {
        Schema::create('realms', function (Blueprint $table): void {
            $table->string('uid')->primary();
        });

        // rows of realms already gone from LDAP get one too, so no data is lost here
        $uids = Community::query()->get()->map(fn (Community $community): string => $community->getShortCode());
        foreach (self::REFERENCING_COLUMNS as $table => $column) {
            $uids = $uids->merge(DB::table($table)->whereNotNull($column)->distinct()->pluck($column));
        }
        foreach ($uids->unique()->chunk(500) as $chunk) {
            DB::table('realms')->insertOrIgnore($chunk->map(fn (string $uid): array => ['uid' => $uid])->all());
        }

        foreach (self::REFERENCING_COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $table) use ($column): void {
                $table->foreign($column)->references('uid')->on('realms')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::REFERENCING_COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $table) use ($column): void {
                $table->dropForeign([$column]);
            });
        }

        Schema::dropIfExists('realms');
    }
};
