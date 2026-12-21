<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuDecisionQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuDecisionQuery|Query $query): array
    {
        /** @var EarnedCeuDecisionQuery $query */
        $m = $query;
        return $this->service->confirmed($m->student, $m->section, $m->enrollment, $m->decision, $m->token);
    }
}
