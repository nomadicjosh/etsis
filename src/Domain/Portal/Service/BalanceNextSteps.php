<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;

/** Amounts owed on the person's own verified student accounts, one item per currency; credits are not debts. */
final readonly class BalanceNextSteps
{
    public function __construct(private CampusService $campus)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $overview = $this->campus->accountOverview();
        $owned = array_map(static fn($id): string => $id->value, $context->students);
        $due = [];
        foreach ($overview['accounts'] as $account) {
            if (!in_array($account['student_id'], $owned, true)) {
                throw new AccessDeniedException();
            }
            if ($account['balance_minor'] > 0) {
                $due[$account['currency']] = ($due[$account['currency']] ?? 0) + $account['balance_minor'];
            }
        }
        ksort($due);
        $items = [];
        foreach ($due as $currency => $minor) {
            $items[] = NextSteps::item('accounts', 'balance_due', NextSteps::ACTION, [
                'amount_minor' => $minor,
                'currency' => $currency,
            ]);
        }
        return $items;
    }
}
