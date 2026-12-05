<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Roles and domains live in LDAP; these 2022 tables have had no model since.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('role');
        Schema::dropIfExists('domain');
    }

    public function down(): void
    {
        Schema::create('role', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->nullable();
            $table->string('committee_dn');
            $table->timestamps();
        });

        Schema::create('domain', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 128)->unique('name');
            $table->string('realm_uid', 32);
            $table->boolean('for_registration');
            $table->timestamps();
            $table->string('uid')->unique()->nullable();
            $table->string('domain')->nullable();
        });
    }
};
