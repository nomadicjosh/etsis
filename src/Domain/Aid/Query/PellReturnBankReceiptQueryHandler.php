<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnBankService;

final readonly class PellReturnBankReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnBankService $service)
    {
    }

    public function handle(PellReturnBankReceiptQuery|Query $query): array
    {
        /** @var PellReturnBankReceiptQuery $m */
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
