<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class GradebookSummaryQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradebookSummaryQuery|Query $query): array
    {
        /** @var GradebookSummaryQuery $query */
        $q = $query;
        return $this->gradebook->summary($q->student, $q->section, $q->enrollment);
    }
}
