<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellRecipientCashContextQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellRecipientCashContextQuery|Query $query): array
    {
        /** @var PellRecipientCashContextQuery $m */
        $m = $query;
        return $this->service->context(
            $m->student,
            $m->year,
            $m->source
        );
    }
}
