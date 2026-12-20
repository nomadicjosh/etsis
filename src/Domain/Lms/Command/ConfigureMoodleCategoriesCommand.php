<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;

/** Choose which SIS record supplies Moodle course categories. */
final readonly class ConfigureMoodleCategoriesCommand implements Command
{
    public function __construct(
        public string $source,
        public int $version,
    ) {
    }
}
