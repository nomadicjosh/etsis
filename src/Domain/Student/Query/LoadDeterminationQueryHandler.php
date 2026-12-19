<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class LoadDeterminationQueryHandler implements QueryHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    /** @return array<string, mixed> */
    public function handle(LoadDeterminationQuery|Query $query): array
    {
        /** @var LoadDeterminationQuery $query */
        $m = $query;
        return $this->determinations->viewRecorded($m->student, $m->pursuit, $m->term, $m->reference, $m->channel);
    }
}
