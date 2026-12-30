<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Finance bounded context: binds the ports declared under Domain\Finance. */
final class FinanceServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Finance\Repository\AccountProjectionRecovery::class =>
                \Infrastructure\Projection\SqlAccountProjectionRecovery::class,
            \Domain\Finance\Repository\AccountProjectionStageStorage::class =>
                \Infrastructure\Operations\LocalAccountProjectionStageStorage::class,
            \Domain\Finance\Repository\AccountProjectionVerifier::class =>
                \Infrastructure\Projection\SqlAccountProjectionVerifier::class,
            \Domain\Finance\Repository\TaxFormRequestRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTaxFormRequestRepository::class,
            \Domain\Finance\Repository\TaxFormFigureRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTaxFormFigureRepository::class,
            \Domain\Finance\Repository\FinancialReviewRepository::class =>
                \Infrastructure\Persistence\Repository\SqlFinancialReviewRepository::class,
            \Domain\Finance\Repository\BillingRuleRepository::class =>
                \Infrastructure\Persistence\Repository\EventSourcedBillingRuleRepository::class,
            \Domain\Finance\Service\TermFeeBilling::class =>
                \Infrastructure\Persistence\EventSourcedRegistrationBilling::class,
            \Domain\Finance\Repository\BillingBatchRepository::class =>
                \Infrastructure\Persistence\Repository\SqlBillingBatchRepository::class,
            \Domain\Finance\Repository\JournalRepository::class =>
                \Infrastructure\Persistence\Repository\EventSourcedJournalRepository::class,
            \Domain\Finance\Repository\GeneralLedgerSource::class =>
                \Infrastructure\Persistence\Repository\SqlGeneralLedgerSource::class,
            \Domain\Finance\Repository\LedgerControlRepository::class =>
                \Infrastructure\Persistence\Repository\SqlLedgerControlRepository::class,
            \Domain\Finance\Repository\AccountRepository::class =>
                \Infrastructure\Persistence\Repository\EventSourcedAccountRepository::class,
        ];
    }

    protected function wire(): void
    {
        // Finance owns balances brought forward from another system; the history import verifies them.
        \Domain\Finance\Service\AccountSourceKinds::register(new \Domain\Finance\Service\BalanceForwardSource());
        $this->codefy->delegate(\Infrastructure\Operations\LocalAccountProjectionStageStorage::class, function () {
            return new \Infrastructure\Operations\LocalAccountProjectionStageStorage(
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                \Codefy\Framework\Helpers\storage_path('app/projection-rebuilds'),
                $this->codefy->publicPath(),
            );
        });
    }
}
