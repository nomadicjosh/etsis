<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Reporting bounded context: binds the ports declared under Domain\Reporting. */
final class ReportingServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Reporting\Repository\ReportRequestRepository::class =>
                \Infrastructure\Persistence\Repository\SqlReportRequestRepository::class,
            \Domain\Reporting\Repository\RelationalReportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlRelationalReportRepository::class,
            \Domain\Reporting\Repository\ReportExportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlReportExportRepository::class,
            \Domain\Reporting\Repository\ReportExportCapture::class =>
                \Infrastructure\Reporting\SqlReportExportCapture::class,
            \Domain\Reporting\Repository\RelationalReportSource::class =>
                \Infrastructure\Reporting\SqlRelationalReportSource::class,
            \Domain\Reporting\Repository\ReportLifecycleRepository::class =>
                \Infrastructure\Persistence\Repository\SqlReportLifecycleRepository::class,
            \Domain\Reporting\Repository\ReportCaptureSource::class =>
                \Infrastructure\Reporting\SqlReportCaptureSource::class,
            \Domain\Reporting\Repository\ReportRepository::class =>
                \Infrastructure\Persistence\Repository\SqlReportRepository::class,
        ];
    }
}
