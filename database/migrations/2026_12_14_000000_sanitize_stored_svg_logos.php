<?php

use App\Models\PassportClient;
use App\Models\RealmBranding;
use App\Support\SafeSvg;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /** Logos stored before uploads were sanitized; one that cannot be cleaned is dropped. */
    public function up(): void
    {
        $disk = Storage::disk('public');
        $folders = ['realm-branding' => RealmBranding::class, 'oidc-client-logos' => PassportClient::class];

        foreach ($folders as $folder => $model) {
            foreach ($disk->files($folder) as $path) {
                if (! str_ends_with(strtolower($path), '.svg')) {
                    continue;
                }

                $clean = SafeSvg::sanitize((string) $disk->get($path));
                if ($clean !== null) {
                    $disk->put($path, $clean);

                    continue;
                }

                $disk->delete($path);
                $model::query()->where('logo_id', basename($path))->update(['logo_id' => null]);
            }
        }
    }
};
