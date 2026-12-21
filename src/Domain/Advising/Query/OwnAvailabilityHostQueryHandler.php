<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class OwnAvailabilityHostQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(OwnAvailabilityHostQuery|Query $query): EntityId
    {
        /** @var OwnAvailabilityHostQuery $query */
        $q = $query;
        return $this->service->mine();
    }
}
