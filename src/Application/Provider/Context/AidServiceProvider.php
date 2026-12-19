<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Aid bounded context: binds the ports declared under Domain\Aid. */
final class AidServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Aid\Repository\PellPostingChoices::class =>
                \Infrastructure\Persistence\Repository\SqlPellPostingChoices::class,
            \Domain\Aid\Repository\FederalExchangeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlFederalExchangeRepository::class,
            \Domain\Aid\Service\PellFederalProtocol::class => \Infrastructure\Aid\Cod\PellCodProtocol::class,
            \Domain\Aid\Repository\PellAwardRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPellAwardRepository::class,
            \Domain\Aid\Service\FederalTransportCatalog::class => \Application\Aid\FederalTransports::class,
            \Domain\Aid\Service\PellInstitutionPolicy::class =>
                \Domain\Aid\Service\PellInstitutionSettingsLedger::class,
            \Domain\Aid\Service\FederalFileStorage::class => \Infrastructure\Aid\Federal\PrivateFederalFiles::class,
            \Domain\Aid\Service\FederalExchangeTransport::class =>
                \Infrastructure\Aid\Federal\InstitutionManagedSaig::class,
            \Domain\Aid\Repository\PellOverpaymentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPellOverpaymentRepository::class,
            \Domain\Aid\Repository\EligibilityRepository::class =>
                \Infrastructure\Persistence\Repository\SqlEligibilityRepository::class,
            \Domain\Aid\Repository\SapOutcomeRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSapOutcomeRepository::class,
            \Domain\Aid\Repository\SapAssessmentRepository::class =>
                \Infrastructure\Persistence\Repository\SqlSapAssessmentRepository::class,
            \Domain\Aid\Repository\AttendanceBudgetRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAttendanceBudgetRepository::class,
            \Domain\Aid\Repository\IsirRepository::class =>
                \Infrastructure\Persistence\Repository\SqlIsirRepository::class,
            \Domain\Aid\Service\IsirInbox::class => \Infrastructure\Aid\FixedWidthIsirInbox::class,
            \Domain\Aid\Repository\PellParticipationRepository::class =>
                \Infrastructure\Aid\SqlPellParticipationRepository::class,
            \Domain\Aid\Repository\AidRepository::class =>
                \Infrastructure\Persistence\Repository\SqlAidRepository::class,
        ];
    }

    protected function wire(): void
    {
        // Aid supplies the meaning and ledger verification of the externally funded postings Finance records.
        // Both stay installed when Pell is turned off, so recorded Pell history remains verifiable.
        \Domain\Aid\Finance\AidAccountSources::install();
        // Optional Pell is read from its recorded decision on each use, so a change applies to the next request.
        $this->codefy->define(\Infrastructure\Security\GateStudentAccess::class, [
            'duties' => \Application\Aid\PellFeature::class,
        ]);
        $this->codefy->alias(
            \Domain\Finance\Service\ExternalSourceLedger::class,
            \Domain\Aid\Finance\AidSourceLedger::class,
        );
    }
}
