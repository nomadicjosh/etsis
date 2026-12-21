<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class BookedAdvisingAppointmentQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookedAdvisingAppointmentQuery|Query $query): array
    {
        /** @var BookedAdvisingAppointmentQuery $query */
        $q = $query;
        return $this->service->booked($q->student, $q->pursuit, $q->id, $q->window, $q->windowVersion, $q->start);
    }
}
