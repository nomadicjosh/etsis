<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Change the advising record retention period at the version that was read. */
final readonly class SaveAdvisingRetentionPolicyCommand implements Command
{
    public function __construct(
        public int $years,
        public int $version,
    ) {
    }
}
