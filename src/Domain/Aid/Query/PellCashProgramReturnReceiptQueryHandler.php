<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashProgramReturnService;

final readonly class PellCashProgramReturnReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellCashProgramReturnService $service)
    {
    }

    public function handle(PellCashProgramReturnReceiptQuery|Query $query): array
    {
        /** @var PellCashProgramReturnReceiptQuery $m */
        $m = $query;
        return $this->service->confirmed(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->awardVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
