<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class AdvisingAppointmentCalendarQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingAppointmentCalendarQuery|Query $query): array
    {
        /** @var AdvisingAppointmentCalendarQuery $query */
        $q = $query;
        return $this->service->calendar($q->channel, $q->student, $q->pursuit, $q->date, $q->view, $q->cancelled);
    }
}
