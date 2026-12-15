<?php

use App\Services\Oidc\ConsentScopeSummary;
use OpenIDConnect\ClaimExtractor;

test('each released claim becomes a labelled row', function (): void {
    $summary = new ConsentScopeSummary(new ClaimExtractor);
    $describe = fn (array $claims): array => (fn (array $claims): array => $this->describe($claims))->call($summary, $claims);

    $rows = $describe([
        'name' => 'Max Mustermann',
        'picture' => 'https://stumv.test/avatar.webp',
        'email' => 'max@example.test',
        'email_verified' => true,
        'phone_number' => '+49 3641 0',
        'address' => ['street_address' => 'Hauptstraße 1', 'postal_code' => '07743', 'locality' => 'Jena'],
        'groups' => ['StuRa', 'FSR'],
    ]);

    expect(array_column($rows, 'value', 'label'))->toBe([
        __('auth.claim_name') => 'Max Mustermann',
        __('auth.claim_picture') => 'https://stumv.test/avatar.webp',
        __('auth.claim_email') => 'max@example.test ('.__('auth.claim_email_verified_suffix').')',
        __('auth.claim_phone_number') => '+49 3641 0',
        __('auth.claim_address') => 'Hauptstraße 1, 07743, Jena',
        __('auth.claim_groups') => 'StuRa, FSR',
    ])->and(array_column($rows, 'image', 'label')[__('auth.claim_picture')])->toBeTrue();
});

test('an unverified address has no suffix and an empty address is left out', function (): void {
    $summary = new ConsentScopeSummary(new ClaimExtractor);
    $describe = fn (array $claims): array => (fn (array $claims): array => $this->describe($claims))->call($summary, $claims);

    expect(array_column($describe(['email' => 'max@example.test', 'address' => ['country' => 'DE']]), 'value'))
        ->toBe(['max@example.test']);
});
