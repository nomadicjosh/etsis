<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Review a standing change and seal its proof; records nothing.
 *
 * @param list<mixed> $rows
 * @param array<string,mixed>|null $proposal
 */
final readonly class StudentStandingReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        #[\SensitiveParameter] public array $rows,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        public bool $historicalEvidence,
        #[\SensitiveParameter] public ?array $proposal,
    ) {
    }
}
