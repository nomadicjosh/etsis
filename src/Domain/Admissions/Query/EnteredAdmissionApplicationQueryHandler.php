<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationSubmissionService;

final readonly class EnteredAdmissionApplicationQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationSubmissionService $submissions)
    {
    }

    /** @return array{id: string, status: string} */
    public function handle(EnteredAdmissionApplicationQuery|Query $query): array
    {
        /** @var EnteredAdmissionApplicationQuery $query */
        $application = $this->submissions->directReceipt(
            $query->application,
            $query->person,
            $query->program,
            $query->entryTerm,
        );
        return ["id" => $application->id->value, "status" => $application->status->value];
    }
}
