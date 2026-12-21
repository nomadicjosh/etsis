<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\ClosedAttemptMarks;

final readonly class ArchivedMarkAttributionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private ClosedAttemptMarks $marks)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ArchivedMarkAttributionReceiptQuery|Query $query): array
    {
        /** @var ArchivedMarkAttributionReceiptQuery $query */
        $q = $query;
        return $this->marks->attributionReceipt(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->kind,
            $q->mark,
            $q->operation,
        );
    }
}
