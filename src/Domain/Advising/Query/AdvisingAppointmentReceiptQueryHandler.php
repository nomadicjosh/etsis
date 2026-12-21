<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class AdvisingAppointmentReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingAppointmentReceiptQuery|Query $query): array
    {
        /** @var AdvisingAppointmentReceiptQuery $query */
        $q = $query;
        return $this->service->actionReceipt(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->appointment,
            $q->reference,
            $q->submission,
            compare: $q->compare,
        );
    }
}
