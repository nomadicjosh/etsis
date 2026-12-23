<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellCashRestorationService;

final readonly class PellCashRecoveryReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellCashRestorationService $service)
    {
    }

    public function handle(PellCashRecoveryReceiptQuery|Query $query): array
    {
        /** @var PellCashRecoveryReceiptQuery $m */
        $m = $query;
        return $this->service->confirmed(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
            $m->kind
        );
    }
}
