<?php

use Tackle\Support\SecretRedactor;

afterEach(function () {
    SecretRedactor::flush();
    putenv('TACKLE_TEST_API_KEY');
    unset($_ENV['TACKLE_TEST_API_KEY']);
});

function withTestSecret(string $value = 'super-secret-value-123'): void
{
    putenv('TACKLE_TEST_API_KEY='.$value);
    $_ENV['TACKLE_TEST_API_KEY'] = $value;
    SecretRedactor::flush();
}

it('redacts the literal value of a configured credential', function () {
    withTestSecret();

    $redacted = SecretRedactor::redact('the token is super-secret-value-123, thanks');

    expect($redacted)->not->toContain('super-secret-value-123')
        ->and($redacted)->toContain(SecretRedactor::PLACEHOLDER);
});

it('redacts provider key shapes even when they were never in the environment', function () {
    $text = 'anthropic=sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA '
        .'github=ghp_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa '
        .'aws=AKIAIOSFODNN7EXAMPLE '
        .'slack=xoxb-123456789012-abcdefghijkl';

    $redacted = SecretRedactor::redact($text);

    expect($redacted)->not->toContain('sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA')
        ->and($redacted)->not->toContain('ghp_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')
        ->and($redacted)->not->toContain('AKIAIOSFODNN7EXAMPLE')
        ->and($redacted)->not->toContain('xoxb-123456789012-abcdefghijkl');
});

it('redacts a PEM private key block', function () {
    $key = "-----BEGIN RSA PRIVATE KEY-----\nMIIEowIBAAKCAQEA\n-----END RSA PRIVATE KEY-----";

    expect(SecretRedactor::redact($key))->not->toContain('MIIEowIBAAKCAQEA');
});

it('redacts an Authorization header and a connection string password', function () {
    $redacted = SecretRedactor::redact(
        'Authorization: Bearer abcdefghijklmnopqrstuvwxyz mysql://user:hunter2secret@db:3306/app'
    );

    expect($redacted)->not->toContain('abcdefghijklmnopqrstuvwxyz')
        ->and($redacted)->not->toContain('hunter2secret');
});

it('leaves ordinary output alone', function () {
    $code = <<<'PHP'
    <?php

    return ['status' => 'ok', 'retries' => 3, 'label' => 'production'];
    PHP;

    expect(SecretRedactor::redact($code))->toBe($code);
});

it('describes a finding without quoting the value', function () {
    withTestSecret();

    $findings = SecretRedactor::findings('leaked super-secret-value-123 here');

    expect($findings)->not->toBeEmpty();

    foreach ($findings as $finding) {
        expect($finding)->not->toContain('super-secret-value-123');
    }
});

it('keeps suggestive shapes out of the strict findings', function () {
    $text = 'GITHUB_TOKEN=your-token-here';

    expect(SecretRedactor::findings($text))
        ->toContain('an environment variable holding a credential')
        ->and(SecretRedactor::strictFindings($text))
        ->not->toContain('an environment variable holding a credential');
});

it('reports a provider key as a strict finding', function () {
    expect(SecretRedactor::strictFindings('sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA'))
        ->toContain('an Anthropic API key');
});

it('can be turned off', function () {
    config()->set('tackle.guard.redaction.enabled', false);

    $text = 'sk-ant-api03-AAAAAAAAAAAAAAAAAAAAAAAA';

    expect(SecretRedactor::redact($text))->toBe($text);
});
