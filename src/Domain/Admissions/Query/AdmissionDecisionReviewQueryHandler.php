<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDecisionService;

final readonly class AdmissionDecisionReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDecisionService $decisions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionDecisionReviewQuery|Query $query): array
    {
        /** @var AdmissionDecisionReviewQuery $query */
        return $this->decisions->review($query->application, $query->accept, $query->reason, $query->documents);
    }
}
