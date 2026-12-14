<?php

namespace App\Livewire\Concerns;

use App\Support\SafeSvg;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Shared by NewOidcClient/EditOidcClient - both need the exact same logo
 * storage behavior (SVG sanitized, everything else rasterized to WebP; same
 * folder, same max dimensions), so keeping it in one place is what stops
 * them from drifting out of sync, mirroring App\Livewire\Settings\EditRealmBranding's
 * own logo handling.
 */
trait StoresOidcClientLogo
{
    private function storeOidcClientLogo(TemporaryUploadedFile $upload): string
    {
        if (strtolower((string) $upload->getClientOriginalExtension()) === 'svg') {
            $filename = Str::uuid().'.svg';
            SafeSvg::store($upload, 'oidc-client-logos/'.$filename, 'logo');

            return $filename;
        }

        $filename = Str::uuid().'.webp';
        Storage::disk('public')->put(
            'oidc-client-logos/'.$filename,
            Image::fromPath($upload->getRealPath())->scale(width: 512, height: 512)->toWebp()->toBytes(),
        );

        return $filename;
    }

    private function deleteOidcClientLogo(?string $filename): void
    {
        if ($filename) {
            Storage::disk('public')->delete('oidc-client-logos/'.$filename);
        }
    }
}
