<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // "remember me" is gone; cookies issued before must not keep working
    public function up(): void
    {
        DB::table('user')->update(['remember_token' => null]);
    }

    public function down(): void {}
};
