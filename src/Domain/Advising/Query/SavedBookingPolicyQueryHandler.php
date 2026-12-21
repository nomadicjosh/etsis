<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\BookingPolicyService;

final readonly class SavedBookingPolicyQueryHandler implements QueryHandler
{
    public function __construct(private BookingPolicyService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SavedBookingPolicyQuery|Query $query): array
    {
        /** @var SavedBookingPolicyQuery $query */
        $q = $query;
        return $this->service->saved($q->id, $q->rules, $q->version, $q->reason, $q->token);
    }
}
