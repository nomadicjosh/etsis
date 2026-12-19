<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review granting, changing or revoking a prerequisite exception; it seals a proof and changes nothing. */
final readonly class PrerequisitePermissionReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $section,
        public ?string $expiresAt,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
