<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;

/** Record the signed-in student's online directory privacy choice. */
final readonly class ChooseDirectoryPrivacyCommand implements Command
{
    public function __construct(
        public DirectoryPrivacyChoice $choice,
    ) {
    }
}
