<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapOutcomeService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SapOutcomeReceiptQueryHandler implements QueryHandler
{
    public function __construct(private SapOutcomeService $outcomes)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SapOutcomeReceiptQuery|Query $query): array
    {
        /** @var SapOutcomeReceiptQuery $query */
        return $this->outcomes->confirm(
            $query->id,
            $query->version,
            $query->student,
            $query->input,
            $query->reason,
            $query->operation,
            $query->token,
            $query->mode,
            readOnly: true,
        );
    }
}
