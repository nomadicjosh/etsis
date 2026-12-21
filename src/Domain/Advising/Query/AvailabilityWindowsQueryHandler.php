<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilityWindowsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AvailabilityWindowsQuery|Query $query): array
    {
        /** @var AvailabilityWindowsQuery $query */
        $q = $query;
        return $this->service->listing($q->host, $q->channel, $q->finished, $q->after);
    }
}
