<?php

declare(strict_types=1);

namespace Domain\Graduation\Command;

use Codefy\CommandBus\Command;

/** Records one reviewed ceremony group of conferrals. */
final readonly class ConfirmGraduationGroupCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public array $reviews,
    ) {
    }
}
