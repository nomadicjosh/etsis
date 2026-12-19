<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationReviewQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationReviewQuery|Query $query): array
    {
        /** @var ApplicationReviewQuery $query */
        return $this->forms->reviewApplication($query->application);
    }
}
