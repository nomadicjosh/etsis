<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationFormsQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationFormsQuery|Query $query): array
    {
        /** @var ApplicationFormsQuery $query */
        return $this->forms->listing($query->search, $query->state, $query->after);
    }
}
