<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class LoadDeterminationsQueryHandler implements QueryHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    /** @return array<string, mixed> */
    public function handle(LoadDeterminationsQuery|Query $query): array
    {
        /** @var LoadDeterminationsQuery $query */
        $m = $query;
        return $this->determinations->listing($m->student, $m->pursuit, $m->term, $m->channel, $m->after);
    }
}
