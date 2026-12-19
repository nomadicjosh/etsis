<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationSubmissionQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationSubmissionQuery|Query $query): array
    {
        /** @var ApplicationSubmissionQuery $query */
        $record = $this->forms->submission($query->submission);
        $record['form'] = ApplicationFormQueryHandler::view($record['form']);
        return $record;
    }
}
