<?php

namespace App\Support\Messaging;

use Closure;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Keeps the SMS provider's address on the public internet, so a company
 * cannot point the server at itself, its private network or the cloud's
 * metadata service (SSRF). The address must be https (http too outside
 * production), and every address its host resolves to must be public.
 * `check()` runs when the settings are saved and again before each send,
 * and the send is pinned to the address checked, so a name that changes
 * its answer in between (DNS rebinding) cannot slip through.
 */
class ProviderUrlGuard
{
    /**
     * Loopback, private, link-local, shared, reserved, multicast and
     * documentation ranges, IPv4 and IPv6. IPv6 forms that carry an IPv4
     * address (mapped, NAT64, 6to4) are unwrapped and checked as IPv4.
     *
     * @var list<string>
     */
    private const BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::/96', '100::/64', '2001::/23', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @var (Closure(string): list<string>)|null */
    private static ?Closure $resolver = null;

    /**
     * Resolve host names with `$resolver` instead of the system's DNS
     * (tests); null restores the system's.
     *
     * @param  (Closure(string): list<string>)|null  $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * Why `$url` may not be used, or null when it may.
     */
    public static function problem(string $url): ?string
    {
        try {
            self::check($url);
        } catch (SmsDeliveryFailed $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The public address to send `$url`'s requests to, as curl's
     * `CURLOPT_RESOLVE` entry ("host:port:address"), or null when the host
     * is itself an IP address (nothing to resolve, nothing to pin). A name
     * that does not resolve is a temporary refusal: at send time it may be
     * the resolver, worth trying again; when saving it is still refused.
     *
     * @throws SmsDeliveryFailed when the address is not allowed
     */
    public static function check(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $allowedSchemes = app()->isProduction() ? ['https'] : ['https', 'http'];

        if (! in_array($scheme, $allowedSchemes, true) || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            throw new SmsDeliveryFailed(app()->isProduction()
                ? __('The SMS gateway\'s address must start with https://.')
                : __('The SMS gateway\'s address must start with https:// or http://.'));
        }

        $host = trim(strtolower($parts['host']), '[]');
        $addresses = self::addresses($host);

        if ($addresses === []) {
            throw new SmsDeliveryFailed(__('The SMS gateway\'s address could not be found.'), isTemporary: true);
        }

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                throw new SmsDeliveryFailed(__('The SMS gateway\'s address points to a private or internal network.'));
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $pinned = str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0];

        return "{$host}:{$port}:{$pinned}";
    }

    /**
     * Whether `$address` is a public IPv4 or IPv6 address.
     */
    public static function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $embedded = self::embeddedIpv4($address);

        if ($embedded !== null) {
            return self::isPublic($embedded);
        }

        return ! IpUtils::checkIp($address, self::BLOCKED_RANGES);
    }

    /**
     * The IPv4 address an IPv4-mapped (::ffff:a.b.c.d), IPv4-compatible,
     * NAT64 (64:ff9b::/96) or 6to4 (2002::/16) address carries, if any.
     */
    private static function embeddedIpv4(string $address): ?string
    {
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return null;
        }

        $bytes = inet_pton($address);
        $prefix12 = substr($bytes, 0, 12);

        return match (true) {
            $prefix12 === str_repeat("\0", 10)."\xff\xff" => inet_ntop(substr($bytes, 12, 4)),
            $prefix12 === "\0\x64\xff\x9b".str_repeat("\0", 8) => inet_ntop(substr($bytes, 12, 4)),
            substr($bytes, 0, 2) === "\x20\x02" => inet_ntop(substr($bytes, 2, 4)),
            default => null,
        };
    }

    /**
     * Every address `$host` stands for: itself when it is an IP address,
     * else its A and AAAA records. The system resolver also turns the odd
     * IPv4 spellings (2130706433, 0x7f.1) into their dotted form.
     *
     * @return list<string>
     */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        if (self::$resolver !== null) {
            return array_values((self::$resolver)($host));
        }

        $addresses = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($addresses));
    }
}
