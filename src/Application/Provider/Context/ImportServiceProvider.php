<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Import bounded context: binds the ports declared under Domain\Import. */
final class ImportServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Import\Repository\ImportQueueRepository::class =>
                \Infrastructure\Persistence\Repository\SqlImportQueueRepository::class,
            \Domain\Import\Service\ImportBatchProcessor::class => \Infrastructure\Import\IsirImportProcessor::class,
            \Domain\Import\Repository\PersonImportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlPersonImportRepository::class,
            \Domain\Import\Service\PersonCsvMapper::class => \Infrastructure\Import\LeaguePersonCsvMapper::class,
            \Domain\Import\Service\CatalogCsvMapper::class => \Infrastructure\Import\LeagueCatalogCsvMapper::class,
            \Domain\Import\Service\StudentCsvMapper::class => \Infrastructure\Import\LeagueStudentCsvMapper::class,
            \Domain\Import\Service\CourseHistoryCsvMapper::class =>
                \Infrastructure\Import\LeagueCourseHistoryCsvMapper::class,
            \Domain\Import\Repository\CourseHistoryImportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCourseHistoryImportRepository::class,
            \Domain\Import\Repository\OpeningBalanceImportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlOpeningBalanceImportRepository::class,
            \Domain\Import\Repository\StudentImportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlStudentImportRepository::class,
            \Domain\Import\Service\PreparedImportBatchProcessor::class =>
                \Infrastructure\Import\ProcessorStatementImport::class,
            \Domain\Import\Repository\CatalogImportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlCatalogImportRepository::class,
        ];
    }
}
