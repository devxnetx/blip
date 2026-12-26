<?php

namespace App\Support;

class EmbedUrl
{
    /**
     * Test seam. Receives a hostname and returns its addresses.
     *
     * @var (callable(string): list<string>)|null
     */
    public static $addresses = null;

    public static function publicHttps(string $url): string
    {
        return self::resolve($url)['url'];
    }

    /**
     * The checked address, with the exact IP that was checked. The fetch must use that IP,
     * because a second lookup could answer with a private one.
     *
     * @return array{url: string, host: string, ip: string}
     */
    public static function resolve(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new EmbedException('Адресът трябва да е публичен https.');
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new EmbedException('Адресът трябва да е публичен https.');
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ($host === '' || self::blockedName($host)) {
            throw new EmbedException('Адресът трябва да е публичен https.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::lookup($host);

        if ($ips === []) {
            throw new EmbedException('Адресът не се отваря.');
        }

        foreach ($ips as $ip) {
            if (! self::publicAddress($ip)) {
                throw new EmbedException('Адресът трябва да е публичен https.');
            }
        }

        return ['url' => $url, 'host' => $host, 'ip' => $ips[0]];
    }

    private static function blockedName(string $host): bool
    {
        return $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || $host === 'metadata.google.internal';
    }

    /**
     * @return list<string>
     */
    private static function lookup(string $host): array
    {
        if (self::$addresses !== null) {
            return (self::$addresses)($host);
        }

        $found = [];
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip'])) {
                    $found[] = $record['ip'];
                }
                if (isset($record['ipv6'])) {
                    $found[] = $record['ipv6'];
                }
            }
        }

        if ($found === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $found = $v4;
            }
        }

        return $found;
    }

    private static function publicAddress(string $ip): bool
    {
        $ip = strtolower($ip);
        if (str_starts_with($ip, '::ffff:')) {
            $ip = substr($ip, 7);
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
