<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review academic dates or period for a transfer award and seal its proof. */
final readonly class TransferAcademicDetailsReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        #[\SensitiveParameter] public ?string $academicOn,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $completedOn,
        #[\SensitiveParameter] public ?string $effectiveOn,
        public EntityId $term,
    ) {
    }
}
