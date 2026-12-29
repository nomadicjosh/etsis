<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationAnswerCorrectionService;

final readonly class ApplicationAnswerCorrectionOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationAnswerCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ApplicationAnswerCorrectionOutcomeQuery|Query $query): array
    {
        /** @var ApplicationAnswerCorrectionOutcomeQuery $query */
        $q = $query;
        return $this->service->outcome(
            $q->application,
            $q->request,
            $q->action,
            $q->version,
            $q->revision,
            $q->reason,
            $q->value,
        );
    }
}
