<?php

namespace Tackle\Support;

/**
 * Removes secret material from text before it leaves the process.
 *
 * The agent reads files, runs commands and queries the database, and every
 * one of those results goes straight into the model's context — and from
 * there into a transcript on disk, a commit, or a public GitHub comment. A
 * single leaked key is therefore a leaked key in four places at once.
 *
 * PathGuard already refuses to read .env and storage/*. That stops the
 * obvious path; it does not stop a secret that lives in config/services.php,
 * in a log line, in the output of a command that dumped its environment, or
 * in a stack trace. Those all reach the model verbatim.
 *
 * This is the net under all of them. It works on two signals:
 *
 * 1. Literal values. Every configured secret in the environment (a name
 *    that reads like a credential, with a value long enough to be one) and
 *    the app/config secrets Tackle itself holds are collected once and
 *    replaced wherever they appear. This is precise: it matches the real
 *    value, not a guess about what it looks like.
 * 2. Shape. Provider key formats (sk-ant-…, ghp_…, AKIA…, xox…-…), PEM
 *    private key blocks, Authorization headers and DSNs with an inline
 *    password are matched by their well-known shapes, so a hardcoded key
 *    that was never in the environment is still caught.
 *
 * What it does NOT do: guess. A secret that looks like an ordinary string
 * in an ordinary file is not detected — a redaction heuristic aggressive
 * enough to find those would also destroy ordinary code output. Detection
 * is the job of the commit-time scan, which is allowed to refuse a commit;
 * here the job is only to not make things worse.
 *
 * Never leak the secret itself in a message. A refusal that quotes the value
 * it found would move the problem rather than solve it.
 */
final class SecretRedactor
{
    /** The replacement written over anything that matched. */
    public const PLACEHOLDER = '[REDACTED]';

    /**
     * A secret shorter than this is not worth redacting: it collides with
     * ordinary output ("production", "testing", "sqlite") far more often
     * than it protects a real credential.
     */
    private const MIN_LENGTH = 8;

    /**
     * Pattern => [regex, replacement, confidence].
     *
     * The key is the label reported when the pattern matches; the matched
     * value is never included in any message.
     *
     * Confidence separates the patterns that are safe to act on from the
     * ones that are only worth redacting:
     *
     * - high: the shape is unambiguous. A commit containing one of these is
     *   refused.
     * - low:  the shape is suggestive. Redacting it is harmless; refusing a
     *   commit over it would block ordinary work (a README that shows
     *   GITHUB_TOKEN=your-token-here is not a leak).
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const PATTERNS = [
        'a PEM private key' => ['/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s', self::PLACEHOLDER, 'high'],
        'an Anthropic API key' => ['/\bsk-ant-[A-Za-z0-9_-]{16,}/', self::PLACEHOLDER, 'high'],
        'an OpenAI API key' => ['/\bsk-(?:proj-)?[A-Za-z0-9_-]{32,}/', self::PLACEHOLDER, 'high'],
        'a GitHub token' => ['/\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{20,}/', self::PLACEHOLDER, 'high'],
        'a GitHub fine-grained token' => ['/\bgithub_pat_[A-Za-z0-9_]{20,}/', self::PLACEHOLDER, 'high'],
        'an AWS access key id' => ['/\bAKIA[0-9A-Z]{16}\b/', self::PLACEHOLDER, 'high'],
        'a Slack token' => ['/\bxox[baprs]-[A-Za-z0-9-]{10,}/', self::PLACEHOLDER, 'high'],
        'a Google API key' => ['/\bAIza[0-9A-Za-z_-]{30,}/', self::PLACEHOLDER, 'high'],
        'a Stripe key' => ['/\b(?:sk|rk)_(?:live|test)_[A-Za-z0-9]{16,}/', self::PLACEHOLDER, 'high'],
        'a Laravel application key' => ['/\bbase64:[A-Za-z0-9+\/=]{20,}/', self::PLACEHOLDER, 'high'],
        'an Authorization header' => ['/\b(Bearer|Basic|Token)\s+([A-Za-z0-9._~+\/=-]{12,})/i', '$1 '.self::PLACEHOLDER, 'high'],
        'a connection string with a password' => ['/\b([a-z][a-z0-9+.\-]*:\/\/[^\s:@\/]+:)([^\s@\/]{3,})(@)/i', '$1'.self::PLACEHOLDER.'$3', 'high'],
        'an environment variable holding a credential' => ['/^([A-Z0-9_]*(?:KEY|SECRET|TOKEN|PASSWORD|PASSWD|CREDENTIAL)[A-Z0-9_]*\s*=\s*)(\S{6,})$/m', '$1'.self::PLACEHOLDER, 'low'],
    ];

    /** @var list<string>|null */
    private static ?array $values = null;

    /** @var array<string, string> value => the name it came from */
    private static array $named = [];

    /**
     * Redact every secret in the text.
     */
    public static function redact(string $text): string
    {
        if ($text === '' || ! self::enabled()) {
            return $text;
        }

        foreach (self::values() as $value) {
            $text = str_replace($value, self::PLACEHOLDER, $text);
        }

        foreach (self::PATTERNS as [$pattern, $replacement]) {
            $text = (string) preg_replace($pattern, $replacement, $text);
        }

        return $text;
    }

    /**
     * Describe what was found, without ever quoting the value.
     *
     * @return list<string>
     */
    public static function findings(string $text, bool $strict = false): array
    {
        if ($text === '' || ! self::enabled()) {
            return [];
        }

        $found = [];

        foreach (self::values() as $value) {
            if (str_contains($text, $value)) {
                $found[] = 'the value of '.self::$named[$value].' (configured secret)';
            }
        }

        foreach (self::PATTERNS as $label => [$pattern, , $confidence]) {
            if ($confidence === 'low' && $strict) {
                continue;
            }

            if (preg_match($pattern, $text) === 1) {
                $found[] = $label;
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * Describe only what is safe to act on.
     *
     * A commit may be refused over these; the low-confidence patterns are
     * suggestive enough that refusing over them would block ordinary work.
     *
     * @return list<string>
     */
    public static function strictFindings(string $text): array
    {
        return self::findings($text, strict: true);
    }

    /**
     * True when the text contains something that looks like a secret.
     */
    public static function contains(string $text): bool
    {
        return self::findings($text) !== [];
    }

    public static function enabled(): bool
    {
        return (bool) config('tackle.guard.redaction.enabled', true);
    }

    /**
     * The literal secret values to look for: environment variables whose
     * names read like credentials, plus the secrets Tackle itself holds.
     *
     * @return list<string>
     */
    private static function values(): array
    {
        if (self::$values !== null) {
            return self::$values;
        }

        $values = [];

        foreach (self::environmentSecrets() as $name => $value) {
            $values[$value] = $name;
        }

        foreach (self::configSecrets() as $name => $value) {
            $values[$value] = $name;
        }

        self::$named = $values;
        self::$values = array_keys($values);

        return self::$values;
    }

    /**
     * Environment variables that look like credentials.
     *
     * @return array<string, string> name => value
     */
    private static function environmentSecrets(): array
    {
        $candidates = [];

        foreach ([$_ENV, $_SERVER] as $bag) {
            foreach ($bag as $name => $value) {
                if (is_string($name) && is_string($value)) {
                    $candidates[$name] = $value;
                }
            }
        }

        // getenv() sees the real process environment, which Dotenv does not
        // always mirror into the superglobals.
        $fromProcess = getenv();

        if (is_array($fromProcess)) {
            foreach ($fromProcess as $name => $value) {
                if (is_string($name) && is_string($value)) {
                    $candidates[$name] = $value;
                }
            }
        }

        $secrets = [];

        foreach ($candidates as $name => $value) {
            $value = trim($value);

            if (strlen($value) < self::MIN_LENGTH || ! self::looksLikeCredential($name)) {
                continue;
            }

            $secrets[$name] = $value;
        }

        return $secrets;
    }

    /**
     * The secrets Tackle itself holds, by config path.
     *
     * @return array<string, string> name => value
     */
    private static function configSecrets(): array
    {
        $paths = [
            'app.key' => 'APP_KEY',
            'tackle.github.token' => 'GITHUB_TOKEN',
            'tackle.healing.github_token' => 'HEALING_GITHUB_TOKEN',
            'tackle.sentry.auth_token' => 'SENTRY_AUTH_TOKEN',
            'tackle.nightwatch.secret' => 'TACKLE_NIGHTWATCH_SECRET',
        ];

        $secrets = [];

        foreach ($paths as $path => $name) {
            $value = config($path);

            if (is_string($value) && strlen(trim($value)) >= self::MIN_LENGTH) {
                $secrets[$name] = trim($value);
            }
        }

        return $secrets;
    }

    /**
     * Whether an environment variable name reads like a credential.
     */
    private static function looksLikeCredential(string $name): bool
    {
        return preg_match(
            '/(?:^|_)(?:API_?KEY|KEY|SECRET|TOKEN|PASSWORD|PASSWD|CREDENTIALS?|DSN|PRIVATE_?KEY|ACCESS_?KEY)(?:_|$)/i',
            $name,
        ) === 1;
    }

    /**
     * Forget the collected secrets. For tests.
     */
    public static function flush(): void
    {
        self::$values = null;
        self::$named = [];
    }
}
