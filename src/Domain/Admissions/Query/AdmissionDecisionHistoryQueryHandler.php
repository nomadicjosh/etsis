<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDecisionService;

final readonly class AdmissionDecisionHistoryQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDecisionService $decisions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionDecisionHistoryQuery|Query $query): array
    {
        /** @var AdmissionDecisionHistoryQuery $query */
        return $this->decisions->history($query->application, $query->cursor);
    }
}
