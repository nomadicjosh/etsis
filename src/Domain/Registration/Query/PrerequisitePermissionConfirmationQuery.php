<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a prerequisite exception decision the caller recorded under the reviewed proof. */
final readonly class PrerequisitePermissionConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $section,
        public EntityId $stream,
        public EntityId $operation,
        public ?array $approval,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
