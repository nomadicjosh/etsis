<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ProfileUpdateRequestsQueryHandler implements QueryHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ProfileUpdateRequestsQuery|Query $query): array
    {
        /** @var ProfileUpdateRequestsQuery $query */
        return $this->requests->listing($query->person, $query->staff, $query->finished, $query->after, $query->area);
    }
}
