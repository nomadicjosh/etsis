<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirCaseService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordedIsirCaseActionQueryHandler implements QueryHandler
{
    public function __construct(private IsirCaseService $cases)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedIsirCaseActionQuery|Query $query): array
    {
        /** @var RecordedIsirCaseActionQuery $query */
        return $this->cases->confirmed(
            $query->id,
            $query->version,
            $query->action,
            $query->input,
            $query->reason,
            $query->confirmed,
            $query->operation,
            $query->token,
        );
    }
}
