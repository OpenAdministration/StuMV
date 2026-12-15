<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // left behind by a failed run on MariaDB, which creates the table before adding its foreign keys
        Schema::dropIfExists('identity_provider_links');

        // the key may be char(36) from before MariaDB 10.7, where foreignUuid() now means native uuid
        $providerKey = collect(Schema::getColumns('realm_identity_providers'))->firstWhere('name', 'id')
            ?? throw new RuntimeException('realm_identity_providers has no id column.');

        Schema::create('identity_provider_links', function (Blueprint $table) use ($providerKey): void {
            $table->id();
            $column = $providerKey['type_name'] === 'char'
                ? $table->char('provider_id', 36)
                : $table->uuid('provider_id');
            if ($providerKey['collation'] !== null) {
                $column->collation($providerKey['collation']);
            }
            $table->foreign('provider_id')->references('id')->on('realm_identity_providers')->cascadeOnDelete();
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
