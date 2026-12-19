<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationRevisionService;

final readonly class ApplicationAnswerReviewQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationRevisionService $revisions)
    {
    }

    public function handle(ApplicationAnswerReviewQuery|Query $query): array
    {
        /** @var ApplicationAnswerReviewQuery $query */
        return $this->revisions->review($query->application, $query->action, $query->input, $query->mine);
    }
}
