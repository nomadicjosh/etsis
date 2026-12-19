<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ProfileUpdateRequestService;

final readonly class ProfileUpdateRequestReceiptsQueryHandler implements QueryHandler
{
    public function __construct(private ProfileUpdateRequestService $requests)
    {
    }

    public function handle(ProfileUpdateRequestReceiptsQuery|Query $query): array
    {
        /** @var ProfileUpdateRequestReceiptsQuery $query */
        return $this->requests->receipts(
            $query->person,
            $query->requestId,
            $query->staff,
            $query->area,
            $query->action,
            $query->version,
            $query->message,
        );
    }
}
