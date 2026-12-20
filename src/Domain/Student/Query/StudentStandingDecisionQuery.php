<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Read back a confirmed standing decision; records nothing.
 *
 * @param list<mixed> $rows
 * @param array<string,mixed>|null $proposal
 */
final readonly class StudentStandingDecisionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $operation,
        #[\SensitiveParameter] public array $rows,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
        public bool $historicalEvidence,
        #[\SensitiveParameter] public ?array $proposal,
    ) {
    }
}
