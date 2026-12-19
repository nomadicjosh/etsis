<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class LoadDeterminationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    /** @return array<string, mixed> */
    public function handle(LoadDeterminationReceiptQuery|Query $query): array
    {
        /** @var LoadDeterminationReceiptQuery $query */
        $m = $query;
        return $this->determinations->receipt($m->student, $m->pursuit, $m->term, $m->operation);
    }
}
