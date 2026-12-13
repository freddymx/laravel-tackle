<?php

use Tackle\Support\LocalEndpoint;

it('treats loopback addresses as local', function () {
    expect(LocalEndpoint::fromUrl('http://127.0.0.1:8000')->isLocal())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://127.0.0.5:8000')->isLoopback())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://localhost:1234/v1')->isLoopback())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://api.localhost:1234/v1')->isLoopback())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://[::1]:8000/v1')->isLoopback())->toBeTrue();
});

it('treats private network addresses as local', function () {
    expect(LocalEndpoint::fromUrl('http://10.1.2.3:8000')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://172.16.0.1')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://192.168.1.10:13305')->isPrivate())->toBeTrue()
        // Tailscale hands out addresses from the carrier-grade NAT range.
        ->and(LocalEndpoint::fromUrl('http://100.103.128.28:13305')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://169.254.1.1')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://[fd00::1]:8000')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://[fe80::1]:8000')->isPrivate())->toBeTrue()
        // A bare hostname resolves through the local resolver only.
        ->and(LocalEndpoint::fromUrl('http://omarchy:13305')->isPrivate())->toBeTrue()
        ->and(LocalEndpoint::fromUrl('http://server.local:8000')->isPrivate())->toBeTrue();
});

it('keeps addresses outside the private ranges out of local mode', function () {
    expect(LocalEndpoint::fromUrl('https://api.openai.com/v1')->isLocal())->toBeFalse()
        ->and(LocalEndpoint::fromUrl('http://8.8.8.8:8000')->isLocal())->toBeFalse()
        ->and(LocalEndpoint::fromUrl('https://example.com')->isLocal())->toBeFalse()
        ->and(LocalEndpoint::fromUrl('http://server.example.com:8000')->isLocal())->toBeFalse()
        // 172.32 is outside 172.16/12.
        ->and(LocalEndpoint::fromUrl('http://172.32.0.1')->isPrivate())->toBeFalse()
        // 100.128 is outside 100.64/10.
        ->and(LocalEndpoint::fromUrl('http://100.128.0.1')->isPrivate())->toBeFalse();
});

it('normalises the base URL to the version segment the API expects', function () {
    expect(LocalEndpoint::fromUrl('http://127.0.0.1:8000')->base())->toBe('http://127.0.0.1:8000/v1')
        ->and(LocalEndpoint::fromUrl('http://127.0.0.1:8000/')->base())->toBe('http://127.0.0.1:8000/v1')
        ->and(LocalEndpoint::fromUrl('http://127.0.0.1:8000/v1')->base())->toBe('http://127.0.0.1:8000/v1')
        ->and(LocalEndpoint::fromUrl('http://127.0.0.1:8000/v1/')->base())->toBe('http://127.0.0.1:8000/v1')
        ->and(LocalEndpoint::fromUrl('http://host:8000/api')->base())->toBe('http://host:8000/api/v1')
        ->and(LocalEndpoint::fromUrl('http://host:8000/api/v1')->base())->toBe('http://host:8000/api/v1');
});

it('reads the host and port', function () {
    expect(LocalEndpoint::fromUrl('http://127.0.0.1:8000')->host())->toBe('127.0.0.1')
        ->and(LocalEndpoint::fromUrl('http://127.0.0.1:8000')->port())->toBe(8000)
        ->and(LocalEndpoint::fromUrl('http://127.0.0.1')->port())->toBeNull()
        ->and(LocalEndpoint::fromUrl('http://[::1]:8000/v1')->host())->toBe('::1');
});

it('accepts a bare host and port', function () {
    $endpoint = LocalEndpoint::fromUrl('omarchy:13305');

    expect($endpoint->host())->toBe('omarchy')
        ->and($endpoint->port())->toBe(13305)
        ->and($endpoint->base())->toBe('http://omarchy:13305/v1');
});

it('rejects what is not a URL', function () {
    expect(LocalEndpoint::fromUrl(''))->toBeNull()
        ->and(LocalEndpoint::fromUrl('   '))->toBeNull()
        ->and(LocalEndpoint::fromUrl('not a url'))->toBeNull()
        ->and(LocalEndpoint::fromUrl('http://'))->toBeNull();
});
