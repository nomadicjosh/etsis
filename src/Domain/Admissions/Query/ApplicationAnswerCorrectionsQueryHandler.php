<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationAnswerCorrectionService;

final readonly class ApplicationAnswerCorrectionsQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationAnswerCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ApplicationAnswerCorrectionsQuery|Query $query): array
    {
        /** @var ApplicationAnswerCorrectionsQuery $query */
        $q = $query;
        return $this->service->listing($q->application, $q->mine, $q->finished, $q->after);
    }
}
