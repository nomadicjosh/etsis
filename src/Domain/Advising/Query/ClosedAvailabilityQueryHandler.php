<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class ClosedAvailabilityQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ClosedAvailabilityQuery|Query $query): array
    {
        /** @var ClosedAvailabilityQuery $query */
        $q = $query;
        return $this->service->closed($q->host, $q->channel, $q->id, $q->version, $q->reason);
    }
}
