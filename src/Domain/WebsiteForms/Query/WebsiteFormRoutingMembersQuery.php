<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Accounts granted one routing scope. */
final readonly class WebsiteFormRoutingMembersQuery implements Query
{
    public function __construct(
        public string $kind,
        public string $scope,
        public string $form,
        public ?EntityId $after = null,
    ) {
    }
}
