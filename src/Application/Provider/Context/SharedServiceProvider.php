<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Shared bounded context: binds the ports declared under Domain\Shared. */
final class SharedServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Shared\EventSourcing\HistoricalIntegrityVerifier::class =>
                \Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier::class,
            \Domain\Shared\EventSourcing\HistoryInventory::class =>
                \Infrastructure\EventSourcing\SqlHistoryInventory::class,
            \Domain\Shared\EventSourcing\HistoryAnchorStorage::class =>
                \Infrastructure\Operations\LocalHistoryAnchorStorage::class,
            \Domain\Shared\EventSourcing\HistoricalEventStore::class =>
                \Infrastructure\EventSourcing\SqlHistoricalEventStore::class,
            \Domain\Shared\EventSourcing\HistoricalProjection::class =>
                \Infrastructure\Projection\SqlAcademicDateProjection::class,
            \Domain\Shared\EventSourcing\HistoricalEventEvidence::class =>
                \Infrastructure\EventSourcing\SqlHistoricalEventStore::class,
            \Domain\Shared\Persistence\UnitOfWork::class => \Infrastructure\Persistence\DatabaseUnitOfWork::class,
            \Domain\Shared\Service\Clock::class => \Infrastructure\SystemClock::class,
            \Domain\Shared\Service\InstitutionIdentity::class =>
                \Infrastructure\Persistence\Repository\SqlInstitutionIdentity::class,
            \Domain\Shared\Service\SecurityNoticeSettings::class =>
                \Infrastructure\Persistence\Repository\SqlSecurityNoticeSettings::class,
            \Domain\Shared\Service\DirectoryRestrictions::class =>
                \Domain\Student\Service\CurrentDirectoryRestrictions::class,
            \Codefy\Domain\EventSourcing\TransactionalEventStore::class =>
                \Infrastructure\Persistence\PdoTransactionalEventStore::class,
            \Domain\Shared\Security\StudentAccess::class => \Infrastructure\Security\GateStudentAccess::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Infrastructure\Persistence\Repository\SqlInstitutionIdentity::class, fn () =>
            new \Infrastructure\Persistence\Repository\SqlInstitutionIdentity(
                $this->codefy->make(\Infrastructure\Persistence\SqlRecords::class),
                $this->codefy->configContainer->getConfigKey('portal.name', ''),
            ));
        $this->codefy->delegate(\Infrastructure\EventSourcing\SqlHistoricalEventStore::class, fn () =>
            new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
                $this->codefy->make(\Infrastructure\Persistence\SqlRecords::class),
                $this->codefy->make(\Domain\Shared\Persistence\UnitOfWork::class),
                $this->codefy->make(\Domain\Shared\Service\Clock::class),
                $this->codefy->make(\Infrastructure\EventSourcing\ProtectedEventCodec::class),
                $this->codefy->make(\Infrastructure\EventSourcing\HistoricalSchemaRegistry::class),
                projection: $this->codefy->make(\Domain\Shared\EventSourcing\HistoricalProjection::class),
            ));
        $this->codefy->delegate(\Infrastructure\Operations\LocalHistoryAnchorStorage::class, function () {
            return new \Infrastructure\Operations\LocalHistoryAnchorStorage(
                $this->codefy->configContainer,
                $this->codefy->publicPath(),
            );
        });
        $this->codefy->delegate(\Infrastructure\Backup\BackupRuntime::class, function () {
            return new \Infrastructure\Backup\BackupRuntime(
                $this->codefy->configContainer,
                $this->codefy->make(\Domain\Shared\Operations\MaintenanceMode::class),
                new \Infrastructure\Backup\LazyBackupHistory(
                    fn() => $this->codefy->make(\Domain\Shared\EventSourcing\HistoryAnchorService::class),
                    $this->codefy->make(\Domain\Shared\EventSourcing\HistoryAnchorStorage::class),
                ),
                $this->codefy->publicPath(),
                $this->codefy->make(\Domain\Admissions\Service\AdmissionDocumentArchive::class),
            );
        });
        $this->codefy->delegate(\Domain\Shared\Operations\ConsolePolicy::class, function () {
            return new \Domain\Shared\Operations\ConsolePolicy(
                $this->codefy->configContainer->getConfigKey('operations_console.enabled', false) === true,
            );
        });
        $this->codefy->delegate(\Domain\Shared\Operations\ConsoleReceiptStorage::class, function () {
            return new \Infrastructure\Operations\PrivateConsoleReceipts(
                $this->codefy->make(\Domain\Communications\Service\MessageCipher::class),
                \Codefy\Framework\Helpers\storage_path('app/operations-console'),
            );
        });
        $this->codefy->delegate(\Domain\Shared\Operations\ConsoleLauncher::class, function () {
            return new \Infrastructure\Operations\PhpConsoleLauncher(
                $this->codefy->configContainer->string('operations_console.php_binary', ''),
                $this->codefy->basePath(),
                \Codefy\Framework\Helpers\storage_path('app/operations-console'),
            );
        });
        $this->codefy->define(\Infrastructure\SystemClock::class, [
            ":timezone" => $this->codefy->configContainer->getConfigKey("app.timezone", "UTC"),
        ]);
    }
}
