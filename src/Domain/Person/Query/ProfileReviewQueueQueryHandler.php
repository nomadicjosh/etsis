<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ProfileReviewQueueQueryHandler implements QueryHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ProfileReviewQueueQuery|Query $query): array
    {
        /** @var ProfileReviewQueueQuery $query */
        return $this->requests->reviewQueue($query->before);
    }
}
