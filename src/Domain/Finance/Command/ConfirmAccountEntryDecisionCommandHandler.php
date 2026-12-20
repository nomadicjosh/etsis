<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\Service\AccountEntryReviewService;
use LogicException;

final readonly class ConfirmAccountEntryDecisionCommandHandler implements CommandHandler
{
    public function __construct(
        private AccountEntryReviewService $reviews,
    ) {
    }

    public function handle(ConfirmAccountEntryDecisionCommand|Command $command): void
    {
        /** @var ConfirmAccountEntryDecisionCommand $command */
        $source = $command->source;
        $missing = static fn(): never => throw new LogicException("This account decision requires its source entry.");
        match ($command->action) {
            AccountEntryAction::Posting => $this->reviews->commitPosting($command->account, $command->token),
            AccountEntryAction::Correction => $this->reviews->commitCorrection(
                $command->account,
                $source ?? $missing(),
                $command->token,
            ),
            AccountEntryAction::PaymentDetails => $this->reviews->commitPaymentDetails(
                $command->account,
                $source ?? $missing(),
                $command->token,
            ),
            AccountEntryAction::Reversal => $this->reviews->commitReversal(
                $command->account,
                $source ?? $missing(),
                $command->token,
            ),
            AccountEntryAction::ChargeCredit => $this->reviews->commitChargeCredit(
                $command->account,
                $source ?? $missing(),
                $command->token,
            ),
            AccountEntryAction::Refund => $this->reviews->commitRefund(
                $command->account,
                $source ?? $missing(),
                $command->token,
            ),
        };
    }
}
