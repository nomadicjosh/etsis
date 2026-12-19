<?php

declare(strict_types=1);

namespace Application\Provider\Context;

use Codefy\Framework\Support\CodefyServiceProvider;

/**
 * Wiring for one bounded context. A context binds the ports its own domain declares to their adapters;
 * a context that installs an adapter into another context's port says so beside the binding.
 */
abstract class ContextServiceProvider extends CodefyServiceProvider
{
    /** @return array<class-string, class-string> port => adapter */
    abstract public function ports(): array;

    final public function register(): void
    {
        foreach ($this->ports() as $port => $adapter) {
            $this->codefy->alias($port, $adapter);
        }
        $this->wire();
    }

    /** Constructor definitions and delegates for this context's services and adapters. */
    protected function wire(): void
    {
    }
}
