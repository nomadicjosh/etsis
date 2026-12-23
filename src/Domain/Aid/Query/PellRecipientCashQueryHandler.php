<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellRecipientCashQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellRecipientCashQuery|Query $query): array
    {
        /** @var PellRecipientCashQuery $m */
        $m = $query;
        return $this->service->show(
            $m->student,
            $m->year,
            $m->mode
        );
    }
}
