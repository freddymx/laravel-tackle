<?php

namespace Tackle\Tests\Fakes;

use Tackle\Contracts\InteractionPolicy;

/**
 * A policy that answers the way a person at a terminal would.
 *
 * The real TerminalInteraction needs a TTY, and the policy that --yes binds
 * is deliberately not a person: it is not interactive. A test that wants a
 * human to say yes needs something in between, and this is it.
 *
 * It also records what it was asked, so a test can assert that the warning
 * the agent triggered was the destructive one and not some other question.
 */
final class FakeInteraction implements InteractionPolicy
{
    /** @var list<string> */
    public array $asked = [];

    public int $confirmations = 0;

    public function __construct(
        private bool $answer = true,
        private bool $interactive = true,
        private string $remember = 'always',
    ) {}

    public function confirm(string $label, bool $default = true, ?string $hint = null): bool
    {
        $this->confirmations++;
        $this->asked[] = $label;

        return $this->answer;
    }

    /**
     * Not part of the InteractionPolicy contract. Tools discover it with
     * method_exists() and fall back to confirm() when it is absent.
     */
    public function confirmWithAlways(string $label, ?string $hint = null): string
    {
        $this->confirmations++;
        $this->asked[] = $label;

        return $this->remember;
    }

    public function choose(string $question, array $options, bool $multiple = false): string
    {
        return '';
    }

    public function isInteractive(): bool
    {
        return $this->interactive;
    }

    public function deniedCount(): int
    {
        return $this->answer ? 0 : $this->confirmations;
    }
}
