<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapOutcomeService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordedSapOutcomeQueryHandler implements QueryHandler
{
    public function __construct(private SapOutcomeService $outcomes)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedSapOutcomeQuery|Query $query): array
    {
        /** @var RecordedSapOutcomeQuery $query */
        return $this->outcomes->confirmed(
            $query->id,
            $query->version,
            $query->student,
            $query->input,
            $query->reason,
            $query->operation,
            $query->token,
            $query->mode,
        );
    }
}
