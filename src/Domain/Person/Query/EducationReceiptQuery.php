<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an education decision this actor recorded at a version. */
final readonly class EducationReceiptQuery implements Query
{
    public function __construct(
        public ?EntityId $staffPerson,
        public int $version,
        #[\SensitiveParameter] public ?array $submission = null,
        public ?EntityId $expectedOwner = null,
    ) {
    }
}
