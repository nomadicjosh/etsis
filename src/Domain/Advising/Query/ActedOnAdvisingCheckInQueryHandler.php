<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class ActedOnAdvisingCheckInQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ActedOnAdvisingCheckInQuery|Query $query): array
    {
        /** @var ActedOnAdvisingCheckInQuery $query */
        $q = $query;
        return $this->service->acted(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->id,
            $q->action,
            $q->version,
            $q->message,
        );
    }
}
