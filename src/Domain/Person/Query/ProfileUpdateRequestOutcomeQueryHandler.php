<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ProfileUpdateRequestOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ProfileUpdateRequestOutcomeQuery|Query $query): array
    {
        /** @var ProfileUpdateRequestOutcomeQuery $query */
        return $this->requests->outcome(
            $query->person,
            $query->requestId,
            $query->staff,
            $query->action,
            $query->version,
            $query->message,
        );
    }
}
