<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class RecordedLoadDeterminationQueryHandler implements QueryHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedLoadDeterminationQuery|Query $query): array
    {
        /** @var RecordedLoadDeterminationQuery $query */
        $m = $query;
        return $this->determinations->determination(
            $m->student,
            $m->pursuit,
            $m->term,
            $m->operation,
            $m->revision,
            $m->reason,
            $m->token,
            $m->selection,
        );
    }
}
