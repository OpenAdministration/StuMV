<x-profile-layout :realm="$realm_uid" :username="$currentUsername" :name="$givenName.' '.$sn">
    <div class="max-w-7xl mx-auto space-y-6">
        <flux:callout variant="warning" icon="circle-alert" heading="{{ __('profile.note_profile_pictures_public') }}" />

        <div x-data="cropper">
            <div>
                @if($upload && $upload->isPreviewable())
                    <cropper-canvas
                        wire:key="cropper-image"
                        x-ref="canvas"
                        x-init="initCropper()"
                        background
                        class="h-[15rem] xl:h-[20rem]"
                    >
                        <cropper-image src="{{ $upload->temporaryUrl() }}"></cropper-image>
                        <cropper-shade hidden></cropper-shade>
                        <cropper-handle action="select" plain></cropper-handle>
                        <cropper-selection
                            x-ref="selection"
                            initial-coverage="0.5"
                            aspect-ratio="1"
                            movable
                            resizable
                        >
                            <cropper-grid role="grid" bordered covered></cropper-grid>
                            <cropper-crosshair centered></cropper-crosshair>
                            <cropper-handle action="move" theme-color="rgba(255, 255, 255, 0.35)"></cropper-handle>
                            <cropper-handle action="n-resize"></cropper-handle>
                            <cropper-handle action="e-resize"></cropper-handle>
                            <cropper-handle action="s-resize"></cropper-handle>
                            <cropper-handle action="w-resize"></cropper-handle>
                            <cropper-handle action="ne-resize"></cropper-handle>
                            <cropper-handle action="nw-resize"></cropper-handle>
                            <cropper-handle action="se-resize"></cropper-handle>
                            <cropper-handle action="sw-resize"></cropper-handle>
                        </cropper-selection>
                    </cropper-canvas>
                @elseif($avatarID && ! $changing)
                    <img class="h-[15rem] xl:h-[20rem] rounded-md shadow-sm border border-zinc-200 dark:border-zinc-700" src="{{ asset('storage/avatars/' . $avatarID . '.webp') }}" alt="Profile picture of {{ $givenName }} {{ $sn }}">
                @else
                    <flux:file-upload wire:model="upload" accept="image/*">
                        <flux:file-upload.dropzone
                            :heading="__('common.drop_file_here')"
                            text="JPEG, PNG, WebP"
                            class="h-[15rem] xl:h-[20rem]"
                        />
                    </flux:file-upload>
                    <flux:error name="upload" />
                @endif
            </div>
            <div class="mt-6 flex items-center justify-end gap-x-3">
                @if($upload && $upload->isPreviewable())
                    <flux:button
                        icon="ban"
                        wire:click="cancelUpload"
                    >
                        {{ __('common.cancel') }}
                    </flux:button>
                    <flux:button
                        variant="primary"
                        icon="save"
                        loading
                        x-bind:data-loading="saving || null"
                        x-bind:disabled="saving"
                        @click="cropPicture()"
                    >
                        {{ __('common.save') }}
                    </flux:button>
                @elseif($avatarID && ! $changing)
                    <flux:button
                        variant="danger"
                        icon="trash-2"
                        wire:click="deletePicture"
                    >
                        {{ __('profile.remove_picture') }}
                    </flux:button>
                    <flux:button
                        variant="primary"
                        icon="pencil"
                        wire:click="startChange"
                    >
                        {{ __('profile.change_picture') }}
                    </flux:button>
                @elseif($changing)
                    <flux:button
                        icon="ban"
                        wire:click="cancelUpload"
                    >
                        {{ __('common.cancel') }}
                    </flux:button>
                @endif
            </div>
        </div>
    </div>
</x-profile-layout>
