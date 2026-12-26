<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Account payments the person started and that have not finished: a checkout they can return to, or a payment
 * the processor is still completing. Only accounts with an unfinished owner payment row (a plain row check) use
 * the owner's payment status read, which loads that account, and at most MAXIMUM_ACCOUNTS of them. The step shows
 * the amount the Accounts page shows, never payment references, processor details or card and bank details.
 * Asking to check a payment again never charges again. Reads only: nothing is recorded.
 */
final readonly class PaymentNextSteps
{
    public const int MAXIMUM_ACCOUNTS = 3;

    public function __construct(
        private CampusRepository $repository,
        private PaymentRepository $payments,
        private PortalPaymentService $status,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $overview = $this->repository->accountOverview($context->actor);
        $owned = array_map(static fn($id): string => $id->value, $context->students);
        if ($overview['person_id'] !== $context->person->value) {
            throw new AccessDeniedException();
        }
        $accounts = $overview['accounts'];
        usort($accounts, static fn(array $a, array $b): int => strcmp($b['id'], $a['id']));
        $items = [];
        $read = 0;
        foreach ($accounts as $account) {
            if (!in_array($account['student_id'], $owned, true)) {
                throw new AccessDeniedException();
            }
            $id = new EntityId($account['id']);
            // Any unfinished payment row the owner started, expired or not; a bank payment stays unfinished until
            // the processor confirms it.
            if ($read >= self::MAXIMUM_ACCOUNTS || $this->payments->active($id, 0) === null) {
                continue;
            }
            $read++;
            $pending = $this->status->pending($id);
            if ($pending === null) {
                continue;
            }
            $processing = ($pending['can_resume'] ?? true) === false;
            $items[] = NextSteps::item(
                'accounts',
                $processing ? 'payment_processing' : 'payment_resume',
                $processing ? NextSteps::INFO : NextSteps::ACTION,
                [
                    'amount_minor' => (int) $pending['amount_minor'],
                    'currency' => (string) $account['currency'],
                ],
            );
        }
        return $items;
    }
}
