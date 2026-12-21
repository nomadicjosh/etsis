<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class ScheduledAdvisingAppointmentQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ScheduledAdvisingAppointmentQuery|Query $query): array
    {
        /** @var ScheduledAdvisingAppointmentQuery $query */
        $q = $query;
        return $this->service->scheduled(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->id,
            $q->host,
            $q->start,
            $q->end,
            $q->timezone,
            $q->message,
        );
    }
}
