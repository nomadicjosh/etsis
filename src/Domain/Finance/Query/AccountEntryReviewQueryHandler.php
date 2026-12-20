<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\Service\AccountEntryReviewService;
use LogicException;

final readonly class AccountEntryReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountEntryReviewService $reviews,
    ) {
    }

    public function handle(AccountEntryReviewQuery|Query $query): array
    {
        /** @var AccountEntryReviewQuery $query */
        $q = $query;
        $source = static fn(): \Domain\Shared\ValueObject\EntityId => $q->source
            ?? throw new LogicException("This account review requires its source entry.");
        $amount = static fn(): \Domain\Finance\ValueObject\Money => $q->amount
            ?? throw new LogicException("This account review requires an amount.");
        return match ($q->action) {
            AccountEntryAction::Posting => $this->reviews->reviewPosting(
                $q->account,
                $q->type ?? throw new LogicException("A posting review requires its entry type."),
                $amount(),
                $q->position,
                $q->reason,
                $q->details,
                $q->allocation,
            ),
            AccountEntryAction::Correction => $this->reviews->reviewCorrection(
                $q->account,
                $source(),
                $amount(),
                $q->position,
                $q->reason,
                $q->allocation,
            ),
            AccountEntryAction::PaymentDetails => $this->reviews->reviewPaymentDetails(
                $q->account,
                $source(),
                $q->details ?? throw new LogicException("A receipt review requires payment details."),
                $q->position,
                $q->reason,
            ),
            AccountEntryAction::Reversal => $this->reviews->reviewReversal(
                $q->account,
                $source(),
                $q->position,
                $q->reason,
            ),
            AccountEntryAction::ChargeCredit => $this->reviews->reviewChargeCredit(
                $q->account,
                $source(),
                $amount(),
                $q->position,
                $q->reason,
            ),
            AccountEntryAction::Refund => $this->reviews->reviewRefund(
                $q->account,
                $source(),
                $amount(),
                $q->position,
                $q->reason,
                $q->details,
                $q->allocation,
            ),
        };
    }
}
