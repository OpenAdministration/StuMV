<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** The login sync used to copy userPassword here; nothing reads the column, LDAP authenticates. */
    public function up(): void
    {
        DB::table('user')->update(['password' => Hash::make(Str::random(40))]);
    }
};
