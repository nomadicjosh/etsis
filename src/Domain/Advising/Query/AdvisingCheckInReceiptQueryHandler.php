<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class AdvisingCheckInReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingCheckInReceiptQuery|Query $query): array
    {
        /** @var AdvisingCheckInReceiptQuery $query */
        $q = $query;
        return $this->service->receipt(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->checkIn,
            $q->action,
            $q->submission,
            compare: $q->compare,
        );
    }
}
