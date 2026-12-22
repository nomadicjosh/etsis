<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;

/** The accepted privacy choice's receipt; records nothing. */
final readonly class ChosenDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public DirectoryPrivacyChoice $choice,
    ) {
    }
}
