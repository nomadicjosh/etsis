<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellReturnBankService;

final readonly class PellReturnBankContextQueryHandler implements QueryHandler
{
    public function __construct(private PellReturnBankService $service)
    {
    }

    public function handle(PellReturnBankContextQuery|Query $query): array
    {
        /** @var PellReturnBankContextQuery $m */
        $m = $query;
        return $this->service->context(
            $m->student,
            $m->year,
            $m->payment,
            $m->return,
            $m->kind,
            $m->attempt
        );
    }
}
