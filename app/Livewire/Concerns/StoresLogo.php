<?php

namespace App\Livewire\Concerns;

use App\Support\SafeSvg;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Logo uploads: SVG sanitized, everything else rasterized to WebP, on the public disk. */
trait StoresLogo
{
    private function storeLogo(TemporaryUploadedFile $upload, string $folder): string
    {
        if (strtolower((string) $upload->getClientOriginalExtension()) === 'svg') {
            $filename = Str::uuid().'.svg';
            SafeSvg::store($upload, $folder.'/'.$filename, 'logo');

            return $filename;
        }

        $filename = Str::uuid().'.webp';
        Storage::disk('public')->put(
            $folder.'/'.$filename,
            Image::fromPath($upload->getRealPath())->scale(width: 512, height: 512)->toWebp()->toBytes(),
        );

        return $filename;
    }

    private function deleteLogo(?string $filename, string $folder): void
    {
        if ($filename) {
            Storage::disk('public')->delete($folder.'/'.$filename);
        }
    }
}
