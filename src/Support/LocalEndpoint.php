<?php

namespace Tackle\Support;

/**
 * A URL that may point at an AI server running on the user's own machine or
 * LAN, and what kind of "own machine" it is.
 *
 * The distinction matters because a local server behaves nothing like a cloud
 * one: it needs no API key, it cannot charge for tokens, and its context
 * window is whatever the machine can hold. LocalMode turns this classification
 * into those adjustments.
 *
 * A URL alone decides. Loopback and private ranges are local; a public
 * hostname is not, whatever it happens to serve.
 */
class LocalEndpoint
{
    private function __construct(
        private readonly string $url,
        private readonly string $scheme,
        private readonly string $host,
        private readonly ?int $port,
        private readonly string $path,
    ) {}

    /**
     * Parse a URL into an endpoint, or null when it is not one.
     *
     * A bare host:port is accepted — "omarchy:13305" means the same as
     * "http://omarchy:13305", and requiring the scheme would make the
     * configuration of a LAN server needlessly awkward.
     */
    public static function fromUrl(string $url): ?self
    {
        $url = trim($url);

        // Whitespace means the caller passed prose, not an address. parse_url
        // is lenient enough to accept "http://not a url" as a host.
        if ($url === '' || preg_match('/\s/', $url) === 1) {
            return null;
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'http://'.$url;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $host = strtolower(trim((string) $parts['host'], '[]'));
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        // The OpenAI-compatible API lives under /v1. A path that already
        // names a version is left alone; anything else gets the suffix the
        // driver's relative "chat/completions" path needs.
        if ($path === '') {
            $path = '/v1';
        } elseif (! preg_match('#/v\d+$#', $path)) {
            $path .= '/v1';
        }

        return new self($url, $scheme, $host, $port, $path);
    }

    /**
     * The base URL every call is made against, always ending in the version
     * segment the API expects.
     */
    public function base(): string
    {
        $authority = $this->host;

        if ($this->port !== null) {
            $authority .= ':'.$this->port;
        }

        return $this->scheme.'://'.$authority.$this->path;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): ?int
    {
        return $this->port;
    }

    /**
     * The machine itself: 127.0.0.0/8, ::1, localhost, or a .localhost name.
     */
    public function isLoopback(): bool
    {
        if ($this->host === 'localhost' || str_ends_with($this->host, '.localhost')) {
            return true;
        }

        if ($this->host === '::1' || $this->host === '0:0:0:0:0:0:0:1') {
            return true;
        }

        $long = ip2long($this->host);

        return $long !== false && ($long & 0xff000000) === 0x7f000000;
    }

    /**
     * Somewhere on the local network: RFC1918, carrier-grade NAT (which is
     * how Tailscale hands out addresses), link-local, the IPv6 equivalents,
     * and single-label hostnames such as "omarchy".
     */
    public function isPrivate(): bool
    {
        if ($this->isLoopback()) {
            return true;
        }

        $long = ip2long($this->host);

        if ($long !== false) {
            return ($long & 0xff000000) === 0x0a000000          // 10/8
                || ($long & 0xfff00000) === 0xac100000            // 172.16/12
                || ($long & 0xffff0000) === 0xc0a80000            // 192.168/16
                || ($long & 0xffff0000) === 0xa9fe0000            // 169.254/16
                || ($long & 0xffc00000) === 0x64400000;           // 100.64/10
        }

        if (str_contains($this->host, ':')) {
            // fc00::/7 (unique local) and fe80::/10 (link local).
            return str_starts_with($this->host, 'fc')
                || str_starts_with($this->host, 'fd')
                || preg_match('#^fe[89ab]#', $this->host) === 1;
        }

        // A single-label name resolves through the local resolver only, and
        // .local is mDNS. Both are the network, not the internet.
        return ! str_contains($this->host, '.')
            || str_ends_with($this->host, '.local');
    }

    /**
     * A server the user runs, as opposed to one they rent.
     */
    public function isLocal(): bool
    {
        return $this->isLoopback() || $this->isPrivate();
    }

    /**
     * A short label for tables and messages.
     */
    public function label(): string
    {
        return $this->base();
    }
}
