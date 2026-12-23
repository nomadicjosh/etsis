<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellRecipientCashReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellRecipientCashReceiptQuery|Query $query): array
    {
        /** @var PellRecipientCashReceiptQuery $m */
        $m = $query;
        return $this->service->confirmed(
            $m->student,
            $m->year,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
