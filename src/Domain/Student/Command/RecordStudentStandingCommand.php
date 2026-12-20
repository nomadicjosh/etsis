<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/**
 * Confirm a reviewed standing decision or historical correction.
 *
 * @param list<mixed> $rows
 * @param array<string,mixed>|null $proposal
 */
final readonly class RecordStudentStandingCommand implements Command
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
