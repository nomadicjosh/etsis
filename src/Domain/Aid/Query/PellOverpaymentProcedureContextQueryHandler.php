<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class PellOverpaymentProcedureContextQueryHandler implements QueryHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(PellOverpaymentProcedureContextQuery|Query $query): array
    {
        /** @var PellOverpaymentProcedureContextQuery $q */
        $q = $query;
        return $this->service->procedureContext($q->student, $q->year);
    }
}
