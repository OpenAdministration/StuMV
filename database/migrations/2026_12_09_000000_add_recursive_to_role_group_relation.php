<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_group_relation', function (Blueprint $table): void {
            // only for "all roles" entries (role_dn cn=*,<committee>): includes the committees below
            $table->boolean('recursive')->default(false)->after('role_dn');
        });
    }

    public function down(): void
    {
        Schema::table('role_group_relation', function (Blueprint $table): void {
            $table->dropColumn('recursive');
        });
    }
};
