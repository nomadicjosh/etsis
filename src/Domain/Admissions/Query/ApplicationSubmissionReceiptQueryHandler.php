<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationSubmissionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationSubmissionReceiptQuery|Query $query): array
    {
        /** @var ApplicationSubmissionReceiptQuery $query */
        return $this->forms->receipt($query->submission, $query->person, $query->expected);
    }
}
