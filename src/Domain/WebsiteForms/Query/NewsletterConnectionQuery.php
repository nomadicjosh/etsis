<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One newsletter connection, without credentials. */
final readonly class NewsletterConnectionQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
