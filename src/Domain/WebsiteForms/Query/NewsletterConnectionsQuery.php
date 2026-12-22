<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Newsletter connections, without credentials. */
final readonly class NewsletterConnectionsQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
        public bool $choices = false,
    ) {
    }
}
