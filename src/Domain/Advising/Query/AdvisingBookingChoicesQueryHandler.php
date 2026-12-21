<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class AdvisingBookingChoicesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingBookingChoicesQuery|Query $query): array
    {
        /** @var AdvisingBookingChoicesQuery $query */
        $q = $query;
        return $this->service->bookingChoices($q->student, $q->pursuit, $q->host, $q->date, $q->window);
    }
}
