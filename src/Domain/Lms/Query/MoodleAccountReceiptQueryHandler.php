<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountReconciliationService;

final readonly class MoodleAccountReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountReconciliationService $reconciliation,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountReceiptQuery|Query $query): array
    {
        /** @var MoodleAccountReceiptQuery $query */
        return $this->reconciliation->inspect($query->person);
    }
}
