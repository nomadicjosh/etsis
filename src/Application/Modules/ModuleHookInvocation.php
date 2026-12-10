<?php

declare(strict_types=1);

namespace Application\Modules;

/** @internal One named invocation, never forwarded to the global dispatcher. */
final class ModuleHookInvocation
{
    public function __construct(
        public readonly string $name,
        public readonly array $arguments,
        public mixed $value = null,
    ) {
    }
}
