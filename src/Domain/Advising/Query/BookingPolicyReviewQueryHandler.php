<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\BookingPolicyService;

final readonly class BookingPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private BookingPolicyService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingPolicyReviewQuery|Query $query): array
    {
        /** @var BookingPolicyReviewQuery $query */
        $q = $query;
        return $this->service->review($q->rules, $q->version, $q->reason);
    }
}
