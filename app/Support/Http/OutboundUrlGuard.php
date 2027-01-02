<?php

namespace App\Support\Http;

use Psr\Http\Message\RequestInterface;

/**
 * Guards requests to URLs realm admins configure (identity providers,
 * back-channel logout) against reaching this server's own network.
 */
final class OutboundUrlGuard
{
    /**
     * @return list<string> the host's public IPs; empty when private networks are allowed
     *
     * @throws OutboundUrlRejected
     */
    public static function resolve(string $url): array
    {
        if (config('services.outbound.allow_private_networks')) {
            return [];
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])) {
            throw new OutboundUrlRejected("Only https URLs are allowed: {$url}");
        }

        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::lookup($host);

        if ($ips === []) {
            throw new OutboundUrlRejected("Host could not be resolved: {$host}");
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new OutboundUrlRejected("Host resolves to a non-public address: {$host}");
            }
        }

        return $ips;
    }

    public static function isAllowed(string $url): bool
    {
        try {
            self::resolve($url);

            return true;
        } catch (OutboundUrlRejected) {
            return false;
        }
    }

    /** Guzzle middleware: checks every request and pins curl to the checked IP, so DNS rebinding can't swap it. */
    public static function middleware(): callable
    {
        return static fn (callable $handler): callable => static function (RequestInterface $request, array $options) use ($handler) {
            $ips = self::resolve((string) $request->getUri());

            if ($ips !== []) {
                $uri = $request->getUri();
                $ip = str_contains($ips[0], ':') ? "[{$ips[0]}]" : $ips[0];
                $options['curl'][CURLOPT_RESOLVE] = [$uri->getHost().':'.($uri->getPort() ?? 443).':'.$ip];
            }

            return $handler($request, $options);
        };
    }

    /** @return list<string> */
    private static function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        )));
    }
}
