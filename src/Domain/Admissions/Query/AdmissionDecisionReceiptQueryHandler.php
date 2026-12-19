<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDecisionService;

final readonly class AdmissionDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDecisionService $decisions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionDecisionReceiptQuery|Query $query): array
    {
        /** @var AdmissionDecisionReceiptQuery $query */
        return $this->decisions->receipt($query->application, $query->reviewToken);
    }
}
