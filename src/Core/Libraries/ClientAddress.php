<?php

declare(strict_types=1);

namespace IgniterShop\Core\Libraries;

/**
 * What a rate limit counts a client by.
 *
 * An IPv4 address is one client. An IPv6 client usually gets a whole /64
 * from its provider and may pick any address in it, so a throttle keyed on
 * the full address could be sidestepped by rotating addresses: IPv6 is
 * counted by its /64 network. An IPv4-mapped IPv6 address counts as the
 * IPv4 address it carries.
 *
 * Public API: add-ons key their own throttles with key().
 */
final class ClientAddress
{
    /**
     * Bytes of an IPv6 address that identify one client (a /64).
     */
    public const int IPV6_PREFIX_BYTES = 8;

    /**
     * The throttle bucket of an address: the IPv4 address itself, or the
     * IPv6 /64 network (`2001:db8:1:2::/64`). Anything that is not an IP
     * address is returned as it is.
     */
    public static function bucket(string $address): string
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $address;
        }

        $packed = (string) inet_pton($address);

        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        $network = substr($packed, 0, self::IPV6_PREFIX_BYTES) . str_repeat("\0", 16 - self::IPV6_PREFIX_BYTES);

        return inet_ntop($network) . '/' . (self::IPV6_PREFIX_BYTES * 8);
    }

    /**
     * A cache-safe throttle key part for the address (a hash of its bucket).
     */
    public static function key(string $address): string
    {
        return md5(self::bucket($address));
    }

    /**
     * Whether the address is the local machine (127.0.0.0/8, ::1, or an
     * IPv4-mapped loopback address).
     */
    public static function isLoopback(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $bucket = self::bucket($address);

        if (filter_var($bucket, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return str_starts_with($bucket, '127.');
        }

        return inet_pton($address) === inet_pton('::1');
    }
}
