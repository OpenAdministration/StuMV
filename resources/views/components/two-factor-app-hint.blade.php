<flux:callout color="zinc">
    <flux:callout.text>{{ __('profile.two_factor.app_hint') }}</flux:callout.text>
    <x-slot name="actions" class="flex-wrap">
        <flux:button size="sm" href="https://apps.apple.com/app/freeotp-authenticator/id872559395" target="_blank" rel="noopener noreferrer" icon:trailing="external-link">App Store</flux:button>
        <flux:button size="sm" href="https://play.google.com/store/apps/details?id=org.fedorahosted.freeotp" target="_blank" rel="noopener noreferrer" icon:trailing="external-link">Google Play</flux:button>
        <flux:button size="sm" href="https://f-droid.org/packages/org.fedorahosted.freeotp/" target="_blank" rel="noopener noreferrer" icon:trailing="external-link">F-Droid</flux:button>
    </x-slot>
</flux:callout>
