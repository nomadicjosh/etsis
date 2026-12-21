<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\BookingPolicyService;

final readonly class BookingPolicyHistoryQueryHandler implements QueryHandler
{
    public function __construct(private BookingPolicyService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingPolicyHistoryQuery|Query $query): array
    {
        /** @var BookingPolicyHistoryQuery $query */
        $q = $query;
        return $this->service->history($q->before);
    }
}
