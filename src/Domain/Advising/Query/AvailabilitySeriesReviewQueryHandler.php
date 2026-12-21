<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\AvailabilityPattern;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class AvailabilitySeriesReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AvailabilitySeriesReviewQuery|Query $query): array
    {
        /** @var AvailabilitySeriesReviewQuery $query */
        $q = $query;
        return $this->service->reviewSeries(
            $q->host,
            $q->channel,
            new AvailabilityPattern($q->pattern),
            $q->minutes,
            $q->message,
        );
    }
}
