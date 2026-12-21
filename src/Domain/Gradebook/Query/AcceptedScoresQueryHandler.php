<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class AcceptedScoresQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcceptedScoresQuery|Query $query): array
    {
        /** @var AcceptedScoresQuery $query */
        $q = $query;
        return $this->gradebook->acceptedScores(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->credit,
            $q->decision,
            $q->page,
            $q->assignment,
        );
    }
}
