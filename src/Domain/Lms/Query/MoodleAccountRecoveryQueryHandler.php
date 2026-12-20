<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountReconciliationService;

final readonly class MoodleAccountRecoveryQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountReconciliationService $reconciliation,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountRecoveryQuery|Query $query): array
    {
        /** @var MoodleAccountRecoveryQuery $query */
        return $this->reconciliation->recovered($query->person, $query->token);
    }
}
