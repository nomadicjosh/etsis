<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class LoadDeterminationReviewQueryHandler implements QueryHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    /** @return array<string, mixed> */
    public function handle(LoadDeterminationReviewQuery|Query $query): array
    {
        /** @var LoadDeterminationReviewQuery $query */
        $m = $query;
        return $this->determinations->review($m->student, $m->pursuit, $m->term, $m->reason, $m->selection);
    }
}
