<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Tuition\Repository\RefundRepository;

/**
 * Tuition refund requests still awaiting the finance office's decision on the person's own bills, counted into one
 * information item. An approved refund is already a credit on the account balance and a declined one needs no
 * step, so neither is listed; amounts, lines and decisions stay on the Accounts page. The case rows are read
 * directly (at most 21), because the owner case list replays each bill. Reads only: nothing is recorded.
 */
final readonly class RefundNextSteps
{
    public function __construct(private RefundRepository $refunds)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $owned = array_map(static fn($id): string => $id->value, $context->students);
        $count = 0;
        foreach ($this->refunds->pendingForStudents($context->students) as $case) {
            if (!in_array($case['student_id'], $owned, true) || $case['status'] !== 'pending') {
                throw new AccessDeniedException();
            }
            $count++;
        }
        if ($count === 0) {
            return [];
        }
        return [NextSteps::item(
            'accounts',
            $count > 1 ? 'refund_pending_many' : 'refund_pending',
            NextSteps::INFO,
            ['count' => $count],
        )];
    }
}
