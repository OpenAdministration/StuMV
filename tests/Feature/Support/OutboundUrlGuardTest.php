<?php

use App\Rules\PublicHttpsUrl;
use App\Support\Http\OutboundUrlGuard;
use App\Support\Http\OutboundUrlRejected;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Validator;
use Psr\Http\Message\RequestInterface;

beforeEach(function (): void {
    config(['services.outbound.allow_private_networks' => false]);
});

test('urls pointing at this server\'s own network or plain http are rejected', function (string $url): void {
    expect(OutboundUrlGuard::isAllowed($url))->toBeFalse();
})->with([
    'loopback' => 'https://127.0.0.1/.well-known/openid-configuration',
    'metadata' => 'https://169.254.169.254/latest/meta-data',
    'private' => 'https://10.0.0.5:8001/3.1/lists',
    'cgnat' => 'https://100.64.0.1/',
    'ipv6 loopback' => 'https://[::1]/',
    'ipv4-mapped ipv6' => 'https://[::ffff:127.0.0.1]/',
    'plain http' => 'http://1.1.1.1/',
    'no host' => 'https:///path',
]);

test('a public https url is allowed', function (): void {
    expect(OutboundUrlGuard::resolve('https://1.1.1.1/x'))->toBe(['1.1.1.1']);
});

test('the guard can be relaxed for development', function (): void {
    config(['services.outbound.allow_private_networks' => true]);

    expect(OutboundUrlGuard::isAllowed('http://127.0.0.1:8080/'))->toBeTrue();
});

test('the middleware refuses private targets and pins curl to the checked address', function (): void {
    $seen = [];
    $stack = HandlerStack::create(new MockHandler([
        function (RequestInterface $request, array $options) use (&$seen): Response {
            $seen = $options;

            return new Response(200);
        },
    ]));
    $stack->push(OutboundUrlGuard::middleware());
    $client = new Client(['handler' => $stack]);

    $client->get('https://1.1.1.1/jwks');
    expect($seen['curl'][CURLOPT_RESOLVE])->toBe(['1.1.1.1:443:1.1.1.1']);

    expect(fn () => $client->get('https://127.0.0.1/jwks'))->toThrow(OutboundUrlRejected::class);
});

test('admin-configured urls are validated', function (): void {
    expect(Validator::make(['url' => 'https://127.0.0.1/'], ['url' => [new PublicHttpsUrl]])->fails())->toBeTrue()
        ->and(Validator::make(['url' => 'https://1.1.1.1/'], ['url' => [new PublicHttpsUrl]])->passes())->toBeTrue();
});
