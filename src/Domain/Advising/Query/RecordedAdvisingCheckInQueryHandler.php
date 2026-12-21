<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class RecordedAdvisingCheckInQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedAdvisingCheckInQuery|Query $query): array
    {
        /** @var RecordedAdvisingCheckInQuery $query */
        $q = $query;
        return $this->service->recorded(
            $q->student,
            $q->pursuit,
            $q->channel,
            $q->id,
            $q->heldOn,
            $q->dueOn,
            $q->nextStep,
            $q->privateNote,
        );
    }
}
