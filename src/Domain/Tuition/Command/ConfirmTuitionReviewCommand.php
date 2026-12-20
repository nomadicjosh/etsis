<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;

/** Record the reviewed tuition schedule, assignment, repricing or invoice. */
final readonly class ConfirmTuitionReviewCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
