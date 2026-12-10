<?php

declare(strict_types=1);

namespace Application\Modules;

final readonly class ModulesReady
{
    /** @param array<string, string> $versions Active module ID to installed version. */
    public function __construct(public array $versions)
    {
    }
}
