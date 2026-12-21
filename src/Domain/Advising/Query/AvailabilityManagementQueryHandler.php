<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilityManagementQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(AvailabilityManagementQuery|Query $query): bool
    {
        /** @var AvailabilityManagementQuery $query */
        $q = $query;
        return $this->service->canManage();
    }
}
