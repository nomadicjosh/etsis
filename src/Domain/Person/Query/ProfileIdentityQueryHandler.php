<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ProfileIdentityQueryHandler implements QueryHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ProfileIdentityQuery|Query $query): array
    {
        /** @var ProfileIdentityQuery $query */
        return $this->requests->identity($query->person, $query->staff);
    }
}
