<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class AdvisingCheckInsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisingCheckInsQuery|Query $query): array
    {
        /** @var AdvisingCheckInsQuery $query */
        $q = $query;
        return $this->service->listing($q->student, $q->pursuit, $q->channel, $q->finished, $q->after, $q->checkIn);
    }
}
