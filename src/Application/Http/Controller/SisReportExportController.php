<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Reporting\Command\CancelReportExportCommand;
use Domain\Reporting\Command\RequestReportExportCommand;
use Domain\Reporting\Query\CancelledReportExportQuery;
use Domain\Reporting\Query\LatestReportExportQuery;
use Domain\Reporting\Query\ReportExportDownloadQuery;
use Domain\Reporting\Query\RequestedReportExportQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisReportExportController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function latest(string $id): ResponseInterface
    {
        return new JsonResponse(['export' => $this->queries->execute(new LatestReportExportQuery(new EntityId($id)))]);
    }

    public function request(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $report = new EntityId($id);
        $operation = $f->id('operation_id');
        $version = $f->integer('version');
        $this->commands->execute(new RequestReportExportCommand($report, $operation, $version));
        return new JsonResponse(['export' => $this->queries->execute(
            new RequestedReportExportQuery($report, $operation, $version)
        )], 202);
    }

    public function cancel(string $id, string $export): ResponseInterface
    {
        $report = new EntityId($id);
        $job = new EntityId($export);
        $this->commands->execute(new CancelReportExportCommand($report, $job));
        return new JsonResponse(['export' => $this->queries->execute(new CancelledReportExportQuery($report, $job))]);
    }

    public function download(string $id, string $export): ResponseInterface
    {
        $download = $this->queries->execute(new ReportExportDownloadQuery(new EntityId($id), new EntityId($export)));
        // This deliberately stays in bounded process memory, never an unencrypted temporary file.
        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Private download storage is unavailable.');
        }
        foreach ($download->chunks as $chunk) {
            if (fwrite($stream, $chunk) !== strlen($chunk)) {
                fclose($stream);
                throw new \RuntimeException('Private download could not be completed.');
            }
        }
        rewind($stream);
        return new Response($stream, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="report-results.csv"',
            'Content-Length' => (string) $download->bytes,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
