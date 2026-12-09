<?php

namespace App\Domain\Shared\Http;

use Closure;

/**
 * Guards outgoing requests to addresses other people give us (webhook endpoints, imported photo
 * URLs): https only, standard port, and the host must resolve to public internet addresses.
 * The checked address is pinned for the request, so a DNS change between the check and the
 * call cannot redirect it to a private network.
 */
class SafeUrl
{
    /** @var Closure(string): list<string> */
    private Closure $resolver;

    /**
     * @param  (Closure(string): list<string>)|null  $resolver
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static fn (string $host): array => array_values(gethostbynamel($host) ?: []);
    }

    /** Why the address can't be used, or null when it is fine. */
    public function problem(string $url): ?string
    {
        return $this->check($url)['problem'];
    }

    /**
     * Guzzle options that pin the checked address and refuse redirects.
     *
     * @return array<string, mixed>|null null when the address is not safe
     */
    public function options(string $url): ?array
    {
        $check = $this->check($url);
        if ($check['problem'] !== null || $check['ip'] === null) {
            return null;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);

        return [
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$check['ip']}"]],
        ];
    }

    /**
     * @return array{problem: string|null, ip: string|null}
     */
    private function check(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return ['problem' => 'Use a full https:// address.', 'ip' => null];
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return ['problem' => 'Use the standard https port (443).', 'ip' => null];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['problem' => 'Leave user names and passwords out of the address.', 'ip' => null];
        }
        $host = strtolower($parts['host']);
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return ['problem' => 'Use a domain name, not an IP address.', 'ip' => null];
        }
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || ! str_contains($host, '.')) {
            return ['problem' => 'That address is not on the public internet.', 'ip' => null];
        }
        $ips = ($this->resolver)($host);
        if ($ips === []) {
            return ['problem' => 'We could not find that address.', 'ip' => null];
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['problem' => 'That address points to a private network.', 'ip' => null];
            }
        }

        return ['problem' => null, 'ip' => $ips[0]];
    }
}
