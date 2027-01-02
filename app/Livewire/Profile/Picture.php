<?php

namespace App\Livewire\Profile;

use App\Ldap\Community;
use App\Ldap\User;
use App\Models\ProfilePicture;
use Flux\Flux;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Picture extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $realm_uid;

    #[Locked]
    public string $currentUsername;

    /** @var TemporaryUploadedFile|null */
    // a few MB can decode to gigabytes, hence the pixel limit
    #[Validate(['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,bmp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'])]
    public $upload = null;

    // Cropper.js's own crop-box selection, in the original image's pixel
    // coordinates (Cropper::getData()) - cropping happens server-side on the
    // originally uploaded file rather than re-uploading a client-cropped
    // canvas export, so there's only one image transfer and no extra
    // re-compression pass.
    public int $cropX = 0;

    public int $cropY = 0;

    public int $cropWidth = 0;

    public int $cropHeight = 0;

    public bool $changing = false;

    public function mount(Community $realm, string $username): void
    {
        $this->authorize('manageProfile', [User::class, $realm, $username]);
        $this->realm_uid = $realm->getShortCode();
        $this->currentUsername = $username;
    }

    protected function findLdapUser(string $username): User
    {
        return User::query()->in(Community::findOrFailByUid($this->realm_uid)->peopleDn())->where('uid', '=', $username)->first() ?? abort(404);
    }

    public function render(): Factory|View
    {
        $user = $this->findLdapUser($this->currentUsername);
        $pictureDB = ProfilePicture::where('user', $this->currentUsername)->where('realm', $this->realm_uid)->first();
        $avatarID = null;
        if ($pictureDB) {
            $avatarID = $pictureDB->file_id;
        }

        return view('livewire.profile.picture', [
            'avatarID' => $avatarID,
            'givenName' => $user->getFirstAttribute('givenName'),
            'sn' => $user->getFirstAttribute('sn'),
        ]);
    }

    public function startChange(): void
    {
        $this->changing = true;
    }

    public function cancelUpload(): void
    {
        $this->reset('upload', 'changing');
    }

    public function savePicture(): RedirectResponse
    {
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);
        $this->validateOnly('upload');
        $this->validate(['cropWidth' => 'integer|min:1', 'cropHeight' => 'integer|min:1']);
        $upload = $this->upload;
        abort_unless($upload instanceof TemporaryUploadedFile, 422);

        // the crop box stays within the image, which the dimensions rule already bounds
        [$imageWidth, $imageHeight] = getimagesize($upload->getRealPath()) ?: abort(422);
        $x = min(max(0, $this->cropX), $imageWidth - 1);
        $y = min(max(0, $this->cropY), $imageHeight - 1);
        $width = max(1, min($this->cropWidth, $imageWidth - $x));
        $height = max(1, min($this->cropHeight, $imageHeight - $y));

        // Cropped independently for each output - toBytes()/toBase64()
        // consume and reset an Image's pipeline, so producing two different
        // final encodings from one instance would silently re-process
        // already-encoded bytes instead of the original pixel data.
        $cropped = fn () => Image::fromPath($upload->getRealPath())
            ->crop($width, $height, $x, $y)
            ->resize(400, 400);

        // both encoded before anything is written, so a failing crop leaves the old picture
        // jpegPhoto is LDAP's own conventional attribute name - it expects
        // an actual JPEG, regardless of what format was uploaded.
        $jpeg = $cropped()->toJpg()->toBase64();
        // Local storage uses WebP - smaller than JPEG at equivalent quality,
        // same format realm branding images are stored in.
        $webp = $cropped()->toWebp()->toBytes();

        $user = $this->findLdapUser($this->currentUsername);
        $previous = ProfilePicture::where('user', $this->currentUsername)->where('realm', $this->realm_uid)->value('file_id');
        $imgID = (string) Str::uuid();
        $disk = Storage::disk('public');
        $disk->put('avatars/'.$imgID.'.webp', $webp);

        try {
            $user->setAttribute('jpegPhoto', $jpeg);
            $user->save();
            ProfilePicture::updateOrCreate(
                ['user' => $this->currentUsername, 'realm' => $this->realm_uid],
                ['file_id' => $imgID],
            );
        } catch (\Throwable $e) {
            $disk->delete('avatars/'.$imgID.'.webp');

            throw $e;
        }

        if ($previous !== null) {
            $disk->delete('avatars/'.$previous.'.webp');
        }
        $user->recordAction('profile.picture_changed', $this->realm_uid);

        $this->reset('upload', 'changing');

        Flux::toast(variant: 'success', text: trans('profile.picture_added'));

        return to_route('profile.picture', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]);
    }

    public function deletePicture(): RedirectResponse
    {
        $this->authorize('manageProfile', [User::class, Community::findOrFailByUid($this->realm_uid), $this->currentUsername]);

        // Remove image URL from LDAP
        $user = $this->findLdapUser($this->currentUsername);
        if ($user->hasAttribute('jpegPhoto')) {
            $user->removeAttribute('jpegPhoto');
            $user->save();
        }

        // Get user image relation from database
        $pictureDB = ProfilePicture::where('user', $this->currentUsername)->where('realm', $this->realm_uid)->first();

        if ($pictureDB !== null) {
            Storage::disk('public')->delete('avatars/'.$pictureDB->file_id.'.webp');
            $pictureDB->delete();
        }
        $user->recordAction('profile.picture_removed', $this->realm_uid);

        Flux::toast(variant: 'success', text: trans('profile.picture_removed'));

        return to_route('profile.picture', ['realm' => $this->realm_uid, 'username' => $this->currentUsername]);
    }
}
