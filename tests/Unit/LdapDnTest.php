<?php

use App\Ldap\Committee;
use App\Ldap\Domain;

/**
 * Pure unit coverage (no framework boot, no directory access) for the LDAP
 * distinguished-name helpers.
 */
test('the domains dn root is built from the community uid', function (): void {
    expect(Domain::dnRoot('testcom'))
        ->toBe('ou=Domains,ou=testcom,ou=Communities,{base}');
});

test('a committee dn nests under its parent committees', function (): void {
    expect(Committee::dnFrom('testcom', 'child'))
        ->toBe('ou=child,ou=Committees,ou=testcom,ou=Communities,{base}')
        ->and(Committee::dnFrom('testcom', 'child', parentDn: 'ou=parent,ou=Committees,dc=x'))
        ->toBe('ou=child,ou=parent,ou=Committees,dc=x');
});

test('the committee path runs from the top-level committee down to the committee itself', function (): void {
    $committee = new Committee;
    $committee->setDn('ou=child,ou=parent,ou=Committees,ou=testcom,ou=Communities,dc=stumv,dc=de');

    expect($committee->committeePath())->toBe(['parent', 'child'])
        ->and($committee->parentCommitteePath())->toBe(['child']);
});
