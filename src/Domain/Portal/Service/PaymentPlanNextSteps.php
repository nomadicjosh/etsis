<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Repository\PaymentPlanRepository;
use Domain\Tuition\Service\PaymentPlanService;

/**
 * Payment plan steps on the person's own student accounts: the next installment not yet covered (overdue or due
 * on its date), a plan request still under review, and a declined request while the account can still request a
 * plan. The account rows and plan records are plain rows; only accounts that have a plan or request use the
 * owner's plan view, which replays that bill and account, so at most MAXIMUM_PLANS accounts (the newest first)
 * are read. The office's decision note stays on the Accounts page. Reads only: nothing is recorded.
 */
final readonly class PaymentPlanNextSteps
{
    public const int MAXIMUM_PLANS = 3;

    public function __construct(
        private CampusRepository $repository,
        private PaymentPlanRepository $records,
        private PaymentPlanService $plans,
        private TermNames $names,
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
            $plan = $this->records->find('plans', $id);
            $request = $this->records->find('requests', $id);
            // Only an active plan or an undecided or declined request can need a step; cancelled plans and
            // accepted requests are skipped before the replaying read.
            $relevant = ($plan['status'] ?? null) === 'active'
            || in_array($request['status'] ?? null, ['pending', 'declined'], true);
            $bill = $plan['bill_id'] ?? $request['bill_id'] ?? null;
            if (!$relevant || $bill === null || $read >= self::MAXIMUM_PLANS) {
                continue;
            }
            $read++;
            $view = $this->plans->show(new EntityId($bill), 'owner');
            if ($view['bill_id'] !== $bill || $view['currency'] !== $account['currency']) {
                throw new CorruptHistoryException();
            }
            $term = $this->names->label($account['term_id'], (string) $view['term_label']);
            array_push($items, ...$this->steps($view, $term));
        }
        return $items;
    }

    /**
     * @param array<string, mixed> $view
     * @return list<array<string, mixed>>
     */
    private function steps(array $view, string $term): array
    {
        $items = [];
        $active = ($view['plan']['status'] ?? null) === 'active';
        if ($active) {
            foreach ($view['plan']['installments'] as $installment) {
                if ($installment['status'] === 'covered' || $installment['outstanding_minor'] < 1) {
                    continue;
                }
                $code = $installment['status'] === 'overdue' ? 'payment_plan_overdue' : 'payment_plan_installment';
                $items[] = NextSteps::item('accounts', $code, NextSteps::DEADLINE, [
                    'amount_minor' => (int) $installment['outstanding_minor'],
                    'currency' => (string) $view['currency'],
                    'term' => $term,
                ], ['on' => (string) $installment['due_on']]);
                break;
            }
        }
        $status = $view['request']['status'] ?? null;
        if ($status === 'pending') {
            $items[] = NextSteps::item('accounts', 'payment_plan_pending', NextSteps::INFO, ['term' => $term]);
        } elseif ($status === 'declined' && !$active && $view['can_request'] === true) {
            $items[] = NextSteps::item('accounts', 'payment_plan_declined', NextSteps::ACTION, ['term' => $term]);
        }
        return $items;
    }
}
