<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The saved newsletter connection's summary; records nothing. */
final readonly class SavedNewsletterConnectionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $name,
        public bool $enabled,
        public int $version,
    ) {
    }
}
