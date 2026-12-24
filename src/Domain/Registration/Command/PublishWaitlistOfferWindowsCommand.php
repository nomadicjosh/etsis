<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish a term's reviewed waitlist seat offer windows. */
final readonly class PublishWaitlistOfferWindowsCommand implements Command
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
