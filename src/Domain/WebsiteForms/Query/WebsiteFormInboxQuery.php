<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of the website form inbox. */
final readonly class WebsiteFormInboxQuery implements Query
{
    public function __construct(
        public ?EntityId $after = null,
        public string $state = 'all',
        public string $scope = 'all',
    ) {
    }
}
