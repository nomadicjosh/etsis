<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnCodService;

final readonly class PellReturnCodReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnCodService $service)
    {
    }

    public function handle(PellReturnCodReceiptQuery|Query $query): array
    {
        /** @var PellReturnCodReceiptQuery $m */
        $m = $query;
        return $this->service->confirmed(
            $m->student,
            $m->year,
            $m->payment,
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
