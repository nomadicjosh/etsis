<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class ScoreRosterQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ScoreRosterQuery|Query $query): array
    {
        /** @var ScoreRosterQuery $query */
        $q = $query;
        return $this->gradebook->scoreRoster($q->assignment, $q->search, $q->state, $q->after);
    }
}
