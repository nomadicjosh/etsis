<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Attribute (or void the attribution of) an archived mark from verified evidence. */
final readonly class AttributeArchivedMarkCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $kind,
        public EntityId $mark,
        public int $version,
        public EntityId $operation,
        public string $sourceHash,
        #[\SensitiveParameter] public string $evidence,
        #[\SensitiveParameter] public string $reason,
        public bool $verified,
        public int $attributionVersion,
        public ?EntityId $target,
    ) {
    }
}
