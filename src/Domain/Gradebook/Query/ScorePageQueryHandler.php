<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class ScorePageQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ScorePageQuery|Query $query): array
    {
        /** @var ScorePageQuery $query */
        $q = $query;
        return $this->gradebook->scorePage($q->student, $q->section, $q->after, $q->enrollment);
    }
}
