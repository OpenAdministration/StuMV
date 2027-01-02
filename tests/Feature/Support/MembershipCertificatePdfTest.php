<?php

use App\Models\RealmContact;
use App\Support\Pdf\CoverLetter;
use App\Support\Pdf\LetterPlaceholders;
use App\Support\Pdf\MembershipCertificatePdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

function fakeMembership(string $role, string $committee, string $from = '2019-02-07'): array
{
    $committeeEntry = new readonly class($committee)
    {
        public function __construct(private string $description) {}

        public function getFirstAttribute(string $attribute): string
        {
            return $this->description;
        }
    };

    $roleEntry = new readonly class($role, $committeeEntry)
    {
        public function __construct(private string $description, private object $committee) {}

        public function getFirstAttribute(string $attribute): string
        {
            return $this->description;
        }

        public function committee(): object
        {
            return $this->committee;
        }
    };

    return ['role' => $roleEntry, 'from' => $from, 'until' => ''];
}

test('a table spanning several pages repeats its head but tags it only once', function (): void {
    $memberships = array_map(fn (int $i): array => fakeMembership('Rolle '.$i, 'Gremium'), range(1, 80));

    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, $memberships);

    preg_match('#/Type /Pages .*?/Count (\d+)#s', $pdf, $pages);

    expect((int) $pages[1])->toBeGreaterThan(1)
        ->and(substr_count($pdf, '/S /TH'))->toBe(3)
        ->and(substr_count($pdf, '/S /TR'))->toBe(81)
        ->and(substr_count($pdf, '/S /H2'))->toBe(1);
});

test('memberships are grouped by committee, each under its name', function (): void {
    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [
        fakeMembership('Vorsitz', 'Haushaltsausschuss', '2024-10-01'),
        fakeMembership('Sprecher:in', 'Studierendenrat', '2025-04-01'),
        fakeMembership('Mitglied', 'Studierendenrat', '2024-04-01'),
        fakeMembership('Mitglied', 'Ältestenrat', '2026-01-01'),
    ]);

    expect(substr_count($pdf, '/S /H2'))->toBe(3)
        ->and(substr_count($pdf, '/S /Table'))->toBe(3)
        ->and(substr_count($pdf, '/S /TH'))->toBe(9)
        ->and(substr_count($pdf, '/S /TR'))->toBe(7);
});

test('headings are set in Merriweather', function (): void {
    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [fakeMembership('Vorsitz', 'Haushaltsausschuss')]);

    expect($pdf)->toMatch('#/BaseFont /[A-Z]{6}\+Merriweather-Bold#');
});

test('a certificate without memberships still has a table head', function (): void {
    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, []);

    expect(substr_count($pdf, '/S /TH'))->toBe(3)
        ->and($pdf)->not->toContain('/S /TD')
        ->and($pdf)->not->toContain('/S /H2');
});

test('a cover letter is put on its own page in front of the certificate', function (): void {
    $letter = new CoverLetter(
        'Studierendenrat',
        new RealmContact(['street' => 'Carl-Zeiss-Straße', 'house_number' => '3', 'postal_code' => '07743', 'city' => 'Jena', 'office_building' => 'Haus auf der Mauer', 'office_room' => '105', 'email' => 'stura@example.test', 'phone' => '03641 930990', 'website' => 'https://stura.example.test', 'bank_name' => 'Sparkasse Jena', 'iban' => 'DE89370400440532013000', 'bic' => 'HELADEF1JEN']),
        "Thüringer Landtag\n99096 Erfurt",
        '<p>Sehr geehrte Damen und Herren,</p><p>anbei die <em>Übersicht</em>:</p><ul><li>Gremium</li></ul><p>Mit freundlichen Grüßen</p><script>alert(1)</script>',
        senderUnit: 'Sprecher:innen',
        building: 'Haus auf der Mauer',
        room: '105',
        email: 'sprecher@example.test',
        phone: '03641 930990',
        website: 'https://sprecher.example.test',
        subject: 'Tätigkeitsbescheinigung',
        headerTitle: 'Studierendenrat',
        headerSubtitle: 'der Friedrich-Schiller-Universität Jena',
    );

    $without = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [fakeMembership('Rolle', 'Gremium')]);
    $with = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [fakeMembership('Rolle', 'Gremium')], $letter);

    preg_match('#/Type /Pages .*?/Count (\d+)#s', $with, $pages);

    // title, subtitle, return address, recipient, unit and four contact entries, date, subject and three paragraphs
    expect((int) $pages[1])->toBe(2)
        ->and(substr_count($with, '/S /P') - substr_count($without, '/S /P'))->toBe(14)
        ->and(substr_count($with, '/S /H1'))->toBe(1)
        ->and(substr_count($with, '/S /TH'))->toBe(3)
        ->and(substr_count($with, '/S /LI'))->toBe(1)
        // phone, email and website in the info block and again in the footer
        ->and(substr_count($with, '/S /Link'))->toBe(6)
        ->and($with)->toContain('/URI (tel:03641930990)', '/URI (mailto:sprecher@example.test)', '/URI (https://sprecher.example.test)', '/URI (https://stura.example.test)');
});

test('an svg logo is embedded as vector graphic, its outline kept behind the fill', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 100"><path d="M10 10 H190 V90 H10 Z" style="fill:#18181b;stroke:#ffffff;stroke-width:8;paint-order:stroke markers fill"/></svg>');
    $letter = new CoverLetter('Studierendenrat', null, 'Landtag', '<p>Text</p>', logoPath: 'logo.svg');

    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], $letter);

    expect($pdf)->not->toContain('/Subtype /Image');
});

test('the letter body keeps emphasis, lists and rules and drops everything else', function (): void {
    expect(CoverLetter::sanitizeBody('<p onclick="x"><strong>a</strong><a href="https://x">b</a></p><script>c</script><ul><li>d</li></ul><hr>'))
        ->toBe('<p><strong>a</strong>b</p><ul><li>d</li></ul><hr />')
        ->and(CoverLetter::bodyIsEmpty('<p>&nbsp;</p>'))->toBeTrue()
        ->and(CoverLetter::bodyIsEmpty('<p>x</p>'))->toBeFalse()
        ->and(CoverLetter::bodyIsEmpty('<p></p>'))->toBeTrue();
});

test('hyphenation patterns of the locale are loaded once and cached', function (): void {
    app()->setLocale('de');
    $key = 'pdf.hyphenation.de.'.filemtime(resource_path('hyphenation/hyph-de-1996.tex'));
    Cache::forget($key);

    (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [fakeMembership('Rolle', 'Fachschaftsratskoordinationsausschuss')]);

    expect(Cache::get($key))->toBeArray()->not->toBeEmpty();
});

test('a locale without patterns still renders', function (): void {
    app()->setLocale('fr');

    expect((new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, []))->toStartWith('%PDF-');
});

test('a signature placeholder becomes room to sign instead of a paragraph', function (): void {
    $render = fn (string $body): string => (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], new CoverLetter('Studierendenrat', null, 'Landtag', $body));

    $plain = $render('<p>Mit freundlichen Grüßen</p><p>Helen Würflein</p>');
    $signed = $render('<p>Mit freundlichen Grüßen</p><p>[signature]</p><p>Helen Würflein</p>');
    $named = $render('<p>Mit freundlichen Grüßen</p><p>[signature;function=Sprecherin;name=Helen Würflein]</p>');

    expect(substr_count($signed, '/S /P'))->toBe(substr_count($plain, '/S /P'))
        ->and(substr_count($named, '/S /P'))->toBe(substr_count($plain, '/S /P') + 1)
        ->and(LetterPlaceholders::splitAtSignatures('<p>a</p><p> [signature] </p><p>b</p>'))->toBe([['<p>a</p>', []], ['<p>b</p>', null]])
        ->and(LetterPlaceholders::splitAtSignatures('<p>[signature;function=Sprecher:in;name=Max &amp; Moritz]</p>'))->toBe([['', ['Max & Moritz', 'Sprecher:in']], ['', null]])
        ->and(LetterPlaceholders::signatureMisplaced('<p>Gruß [signature]</p>'))->toBeTrue()
        ->and(LetterPlaceholders::signatureMisplaced('<p>[signature;rank=1]</p>'))->toBeTrue()
        ->and(LetterPlaceholders::signatureMisplaced('<p>[signature;name=[sender.name];function=Sprecher:in]</p>'))->toBeFalse()
        ->and(LetterPlaceholders::signatureMisplaced('<p>Gruß</p><p>[signature]</p>'))->toBeFalse();
});

test('a rule in the letter text is drawn as an artifact', function (): void {
    $render = fn (string $body): string => (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], new CoverLetter('Studierendenrat', null, 'Landtag', $body));

    $without = $render('<p>a</p><p>b</p>');
    $with = $render('<p>a</p><hr><p>b</p>');

    // marked content lives in the compressed page streams
    $artifacts = function (string $pdf): int {
        preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $pdf, $streams);

        return array_sum(array_map(fn (string $stream): int => substr_count((string) @gzuncompress($stream), '/Artifact'), $streams[1]));
    };

    expect($artifacts($with))->toBe($artifacts($without) + 1)
        ->and(substr_count($with, '/S /P'))->toBe(substr_count($without, '/S /P'));
});

describe('raster and fallback logos', function (): void {
    beforeEach(fn () => Storage::fake('public'));

    $render = fn (string $path): string => (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], new CoverLetter('Studierendenrat', null, 'Landtag', '<p>Text</p>', logoPath: $path));

    test('png and webp logos are embedded as images', function (string $file) use ($render): void {
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        str_ends_with($file, '.webp') ? imagewebp($image) : imagepng($image);
        Storage::disk('public')->put($file, (string) ob_get_clean());

        expect($render($file))->toContain('/Subtype /Image');
    })->with(['logo.png', 'logo.webp']);

    test('an svg the library cannot paint is rasterized', function () use ($render): void {
        Storage::disk('public')->put('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100"><text x="10" y="50" font-size="40">AB</text></svg>');

        expect($render('logo.svg'))->toContain('/Subtype /Image');
    });

    test('an svg the vector path cannot take falls back to rasterizing', function (string $svg) use ($render): void {
        Storage::disk('public')->put('logo.svg', $svg);

        expect($render('logo.svg'))->toStartWith('%PDF-');
    })->with([
        'malformed xml' => ['<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100"><g></svg>'],
        'no size' => ['<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>'],
    ]);

    test('an unreadable or missing logo is left out', function (string $file, ?string $content) use ($render): void {
        if ($content !== null) {
            Storage::disk('public')->put($file, $content);
        }

        expect($render($file))->not->toContain('/Subtype /Image');
    })->with([
        'garbage png' => ['logo.png', 'not an image'],
        'garbage webp' => ['logo.webp', 'not an image'],
        'missing file' => ['missing.png', null],
    ]);
});

test('a signature that no longer fits moves to the next page', function (): void {
    $render = fn (string $tail): string => (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], new CoverLetter('Studierendenrat', null, 'Landtag', str_repeat('<p>Zeile</p>', 17).$tail));
    $pages = function (string $pdf): int {
        preg_match('#/Type /Pages .*?/Count (\d+)#s', $pdf, $count);

        return (int) $count[1];
    };

    expect($pages($render('<p>[signature;name=Helen Würflein]</p>')))->toBe($pages($render('<p>Helen Würflein</p>')) + 1);
});

test('a letter text running over a page keeps clear of the footer and the top margin', function (): void {
    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [], new CoverLetter(
        'Studierendenrat',
        new RealmContact(['street' => 'Carl-Zeiss-Straße', 'house_number' => '3', 'postal_code' => '07743', 'city' => 'Jena', 'email' => 'stura@example.test', 'iban' => 'DE89370400440532013000']),
        'Landtag',
        str_repeat('<p>Ein langer Absatz, der umbrechen muss, damit der Brief über die erste Seite hinausläuft.</p>', 25),
    ));

    // text baselines per page, in points from the bottom edge
    preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $pdf, $streams);
    $pages = [];
    foreach ($streams[1] as $stream) {
        $content = (string) @gzuncompress($stream);
        if (preg_match_all('#[\d.]+ ([\d.]+) Td#', $content, $baselines) > 0) {
            $pages[] = array_map(floatval(...), $baselines[1]);
        }
    }

    $footerZone = fn (array $baselines): array => array_values(array_map(round(...), array_filter($baselines, fn (float $y): bool => $y < 120)));

    expect(count($pages))->toBeGreaterThanOrEqual(3)
        ->and($footerZone($pages[0]))->toEqualCanonicalizing($footerZone($pages[1]))
        ->and(max($pages[1]))->toBeLessThan((297 - 20) * 72 / 25.4);
});

test('a committee heading never stays alone at the bottom of a page', function (): void {
    $memberships = array_merge(...array_map(
        fn (int $i): array => array_map(fn (int $r): array => fakeMembership('Rolle '.$r, 'Gremium '.$i), range(1, 3)),
        range(1, 15),
    ));

    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, $memberships);

    preg_match('#/Type /Pages .*?/Count (\d+)#s', $pdf, $pages);
    expect((int) $pages[1])->toBeGreaterThan(1)
        ->and(substr_count($pdf, '/S /H2'))->toBe(15);
});

test('a role without a name still gets its row', function (): void {
    $pdf = (new MembershipCertificatePdf)->render('Tätigkeiten', 'Max Mustermann', null, [fakeMembership('', 'Gremium')]);

    expect($pdf)->toStartWith('%PDF-');
});
