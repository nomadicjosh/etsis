<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\AvailabilityPattern;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CreatedAvailabilitySeriesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CreatedAvailabilitySeriesQuery|Query $query): array
    {
        /** @var CreatedAvailabilitySeriesQuery $query */
        $q = $query;
        return $this->service->seriesCreated(
            $q->host,
            $q->channel,
            $q->id,
            new AvailabilityPattern($q->pattern),
            $q->minutes,
            $q->message,
            $q->windows,
            $q->revision,
            $q->token,
        );
    }
}
