<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordedIsirDecisionQueryHandler implements QueryHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RecordedIsirDecisionQuery|Query $query): array
    {
        /** @var RecordedIsirDecisionQuery $query */
        return $this->isir->confirmed(
            $query->id,
            $query->version,
            $query->action,
            $query->choice,
            $query->reason,
            $query->operation,
            $query->token,
            $query->verified,
        );
    }
}
