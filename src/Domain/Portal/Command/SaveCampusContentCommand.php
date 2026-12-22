<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Saves a campus content draft; a new draft takes the caller-supplied id. */
final readonly class SaveCampusContentCommand implements Command
{
    public function __construct(
        public ?EntityId $id,
        public EntityId $newId,
        public string $kind,
        public string $code,
        public string $title,
        #[\SensitiveParameter] public string $content,
        public string $audience,
        public ?int $version,
        public string $contentFormat,
        public array $audienceRoles,
        public array $audiencePrograms,
    ) {
    }
}
