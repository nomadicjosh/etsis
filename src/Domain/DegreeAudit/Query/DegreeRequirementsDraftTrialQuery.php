<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Catalog\ValueObject\ComponentCourseSharing;
use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\ValueObject\EntityId;

/** Tests a working requirements draft against one student without recording anything. */
final readonly class DegreeRequirementsDraftTrialQuery implements Query
{
    public function __construct(
        public EntityId $template,
        public EntityId $student,
        public EntityId $assignment,
        public AuditRequirementsV3 $definition,
        public bool $useGroupDrafts,
        public array $companions,
        public ?ComponentCourseSharing $sharing,
    ) {
    }
}
