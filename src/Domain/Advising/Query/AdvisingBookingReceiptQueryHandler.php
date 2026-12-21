<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class AdvisingBookingReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingBookingReceiptQuery|Query $query): array
    {
        /** @var AdvisingBookingReceiptQuery $query */
        $q = $query;
        return $this->service->bookingReceipt($q->student, $q->pursuit, $q->reference);
    }
}
