<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create or update a newsletter connection; a new one takes the caller's id. */
final readonly class SaveNewsletterConnectionCommand implements Command
{
    public function __construct(
        public ?EntityId $id,
        public string $name,
        public bool $enabled,
        #[\SensitiveParameter] public array $settings,
        public ?int $version,
        public ?EntityId $newId = null,
    ) {
    }
}
