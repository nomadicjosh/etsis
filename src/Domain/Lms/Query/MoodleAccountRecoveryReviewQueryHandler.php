<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountReconciliationService;

final readonly class MoodleAccountRecoveryReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountReconciliationService $reconciliation,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountRecoveryReviewQuery|Query $query): array
    {
        /** @var MoodleAccountRecoveryReviewQuery $query */
        return $this->reconciliation->reviewRecovery($query->person, $query->reason);
    }
}
