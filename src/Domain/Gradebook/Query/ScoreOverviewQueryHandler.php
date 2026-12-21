<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class ScoreOverviewQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ScoreOverviewQuery|Query $query): array
    {
        /** @var ScoreOverviewQuery $query */
        $q = $query;
        return $this->gradebook->scoreOverview($q->student, $q->section, $q->enrollment);
    }
}
