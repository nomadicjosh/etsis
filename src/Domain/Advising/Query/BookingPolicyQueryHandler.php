<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\BookingPolicyService;

final readonly class BookingPolicyQueryHandler implements QueryHandler
{
    public function __construct(private BookingPolicyService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingPolicyQuery|Query $query): array
    {
        /** @var BookingPolicyQuery $query */
        $q = $query;
        return $this->service->view();
    }
}
