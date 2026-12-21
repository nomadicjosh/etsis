<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CreatedAvailabilityQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CreatedAvailabilityQuery|Query $query): array
    {
        /** @var CreatedAvailabilityQuery $query */
        $q = $query;
        return $this->service->created(
            $q->host,
            $q->channel,
            $q->id,
            $q->start,
            $q->end,
            $q->timezone,
            $q->minutes,
            $q->message,
        );
    }
}
