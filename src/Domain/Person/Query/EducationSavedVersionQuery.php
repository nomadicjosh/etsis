<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The version an education save or review by this actor left. */
final readonly class EducationSavedVersionQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $entries,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $staffPerson = null,
        public string $action = 'details_updated',
        public string $entryKey = '',
        public ?EntityId $expectedOwner = null,
    ) {
    }
}
