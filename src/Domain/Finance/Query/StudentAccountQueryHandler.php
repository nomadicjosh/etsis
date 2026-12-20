<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentAccountService;
use Domain\Shared\ValueObject\EntityId;

final readonly class StudentAccountQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(StudentAccountQuery|Query $query): array
    {
        /** @var StudentAccountQuery $query */
        $profile = $this->accounts->accountProfile($query->account);
        $account = $profile->account;
        return [
            "id" => (string) $account->aggregateId(),
            "student_id" => $account->studentId()->value,
            "institutional_id" => $profile->person->institutionalId->value,
            "term_id" => $account->termId()->value,
            "balance_minor" => $account->balance()->minor,
            "entries" => array_map(
                static fn(array $entry): array => $entry + [
                    "can_refund_payment" => $account->canRefundPayment(new EntityId($entry["operation_id"])),
                    "can_credit_charge" => $account->canCreditCharge(new EntityId($entry["operation_id"])),
                    "can_correct_amount" => $account->canCorrectAmount(new EntityId($entry["operation_id"])),
                    "can_correct_payment_details" => $account->canCorrectPaymentDetails(
                        new EntityId($entry["operation_id"]),
                    ),
                ],
                $account->entries(),
            ),
            "position" => $account->playhead(),
            "currency" => $account->balance()->currency,
        ];
    }
}
