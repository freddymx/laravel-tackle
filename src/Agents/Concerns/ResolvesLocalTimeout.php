<?php

namespace Tackle\Agents\Concerns;

use Tackle\Support\LocalMode;

/**
 * Gives an agent the request timeout a local server can live with.
 *
 * laravel/ai asks the agent for its timeout before every request and falls
 * back to 60 seconds. A local server may be loading the model on that very
 * first request, and 60 seconds is not always enough — so in local mode the
 * request gets the configured local timeout instead.
 */
trait ResolvesLocalTimeout
{
    public function timeout(): int
    {
        return LocalMode::active() ? LocalMode::timeout() : LocalMode::DEFAULT_TIMEOUT;
    }
}
