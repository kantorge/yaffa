<?php

namespace App\Services;

use App\Exceptions\UnresolvableEndpointUrlException;
use App\Exceptions\UnsafeEndpointUrlException;
use Illuminate\Support\Str;

/**
 * Blocks outbound requests to loopback, private, and link-local hosts to
 * prevent SSRF. Shared by every provider that fetches a user-supplied URL
 * (generic API price provider, web scraping price provider, ...).
 */
class PublicEndpointUrlValidator
{
    /**
     * @return array<int, string> the resolved IP addresses for the host (never empty)
     *
     * @throws UnsafeEndpointUrlException also when the host does not resolve, as there is nothing to verify or pin
     */
    public static function assertPublic(string $url, bool $allowPrivate = false): array
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || Str::trim($host) === '') {
            throw new UnsafeEndpointUrlException('Endpoint URL must include a valid host.');
        }

        $normalizedHost = Str::lower(mb_trim($host, '[]'));

        if ($normalizedHost === 'localhost' && ! $allowPrivate) {
            throw new UnsafeEndpointUrlException('Endpoint URL must resolve to a public IP address.');
        }

        $resolvedIps = self::resolveIps($normalizedHost);

        if ($resolvedIps === []) {
            throw new UnresolvableEndpointUrlException('Endpoint URL host could not be resolved.');
        }

        foreach ($resolvedIps as $resolvedIp) {
            if (self::isDisallowedIp($resolvedIp, $allowPrivate)) {
                throw new UnsafeEndpointUrlException('Endpoint URL must resolve to a public IP address.');
            }
        }

        return $resolvedIps;
    }

    /**
     * Pins the connection to the already-validated IP address(es) so a short-TTL DNS
     * record can't resolve to a different (internal) address between validation and
     * the actual request (DNS-rebinding TOCTOU).
     *
     * @param  array<int, string>  $resolvedIps
     * @return array<int, mixed> a `curl` request option (empty if there's nothing to pin)
     */
    public static function buildDnsPinningCurlOptions(string $endpointUrl, array $resolvedIps): array
    {
        if ($resolvedIps === []) {
            return [];
        }

        $host = parse_url($endpointUrl, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return [];
        }

        $scheme = parse_url($endpointUrl, PHP_URL_SCHEME);
        $port = parse_url($endpointUrl, PHP_URL_PORT) ?? (Str::lower((string) $scheme) === 'http' ? 80 : 443);

        $addresses = array_map(
            static fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip,
            $resolvedIps
        );

        return [
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', mb_trim($host, '[]'), $port, implode(',', $addresses))],
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function resolveIps(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $resolvedIps = [];

        // Emits a warning (an ErrorException under Laravel) when the lookup fails; treat that as unresolved.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $ipAddress = $record['ip'] ?? $record['ipv6'] ?? null;

                if (is_string($ipAddress) && $ipAddress !== '') {
                    $resolvedIps[] = $ipAddress;
                }
            }
        }

        if ($resolvedIps === []) {
            $ipv4Addresses = gethostbynamel($host);

            if (is_array($ipv4Addresses)) {
                foreach ($ipv4Addresses as $ipv4Address) {
                    if ($ipv4Address !== '') {
                        $resolvedIps[] = $ipv4Address;
                    }
                }
            }
        }

        return array_values(array_unique($resolvedIps));
    }

    private static function isDisallowedIp(string $ipAddress, bool $allowPrivate = false): bool
    {
        $normalizedIpAddress = Str::lower($ipAddress);

        // Alibaba Cloud metadata address (inside the CGNAT range): never allowed.
        if ($normalizedIpAddress === '100.100.100.200') {
            return true;
        }

        // Operator opt-in (e.g. LAN LLM server): private/loopback allowed, link-local/metadata never.
        if ($allowPrivate) {
            if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
                return true;
            }

            $packed = inet_pton($ipAddress);
            // '8bit' = byte semantics: $packed is binary, UTF-8 character counting would let addresses slip through.
            // Unwrap IPv4-mapped IPv6 (::ffff:a.b.c.d) so the IPv4 checks apply.
            if (mb_strlen($packed, '8bit') === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
                $ipv4 = inet_ntop(mb_substr($packed, 12, null, '8bit'));

                return $ipv4 === '100.100.100.200' || self::isDisallowedIp($ipv4, true);
            }

            return str_starts_with($normalizedIpAddress, '169.254.')
                // fe80::/10 link-local
                || (mb_strlen($packed, '8bit') === 16 && (ord($packed[0]) === 0xfe) && (ord($packed[1]) & 0xc0) === 0x80)
                || in_array($normalizedIpAddress, ['0.0.0.0', '::'], true);
        }

        if (in_array($normalizedIpAddress, ['::1', '0:0:0:0:0:0:0:1'], true)) {
            return true;
        }

        return filter_var(
            $ipAddress,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false;
    }
}
