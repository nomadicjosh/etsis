<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\AppointmentTime;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class ActedOnAdvisingAppointmentQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ActedOnAdvisingAppointmentQuery|Query $query): array
    {
        /** @var ActedOnAdvisingAppointmentQuery $query */
        $q = $query;
        $t = $q->time;
        $time = $t === null ? null : new AppointmentTime($t['start'], $t['end'], $t['timezone']);
        return $this->service->acted(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->id,
            $q->operation,
            $q->action,
            $q->version,
            $time,
            $q->message,
        );
    }
}
