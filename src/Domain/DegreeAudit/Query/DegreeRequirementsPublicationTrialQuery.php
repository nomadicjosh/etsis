<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Catalog\ValueObject\ComponentCourseSharing;
use Domain\Shared\ValueObject\EntityId;

/** Tests an exact published requirements version against one student without recording anything. */
final readonly class DegreeRequirementsPublicationTrialQuery implements Query
{
    public function __construct(
        public EntityId $template,
        public EntityId $version,
        public EntityId $student,
        public EntityId $assignment,
        public array $companions,
        public ?ComponentCourseSharing $sharing,
        public bool $includeExceptions,
    ) {
    }
}
