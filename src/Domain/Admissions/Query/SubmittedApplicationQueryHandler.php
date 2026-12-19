<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;
use Domain\Shared\ValueObject\EntityId;

final readonly class SubmittedApplicationQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(SubmittedApplicationQuery|Query $query): EntityId
    {
        /** @var SubmittedApplicationQuery $query */
        return $this->forms->submittedApplication($query->submission, $query->person);
    }
}
