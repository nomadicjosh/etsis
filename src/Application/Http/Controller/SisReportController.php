<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Reporting\Command\CreateStudentReportCommand;
use Domain\Reporting\Command\ShareStudentReportCommand;
use Domain\Reporting\Command\UnshareStudentReportCommand;
use Domain\Reporting\Query\RunStudentReportQuery;
use Domain\Reporting\Query\StudentReportExportPageQuery;
use Domain\Reporting\Query\StudentReportQuery;
use Domain\Reporting\Query\StudentReportSharesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\TextResponse;
use League\Csv\Writer;
use League\Csv\EscapeFormula;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisReportController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new CreateStudentReportCommand(
            $id,
            $f->text('name'),
            $f->optionalId('program_id'),
            $f->optionalId('term_id'),
            $f->optionalBoolean('active')
        ));

        return new JsonResponse(['id' => $id->value], 201);
    }

    public function share(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new ShareStudentReportCommand(new EntityId($id), FormInput::from($request)->id('user_id'))
        );

        return new JsonResponse(['status' => 'shared']);
    }

    public function shares(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentReportSharesQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        )));
    }

    public function unshare(string $id, string $user): ResponseInterface
    {
        $this->commands->execute(new UnshareStudentReportCommand(new EntityId($id), new EntityId($user)));

        return new JsonResponse(['status' => 'revoked']);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentReportQuery(new EntityId($id))));
    }

    public function run(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new RunStudentReportQuery(new EntityId($id), FormInput::from($request)->optionalId('after'))
        ));
    }

    public function export(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $page = $this->queries->execute(new StudentReportExportPageQuery(
            new EntityId($id),
            $input->optionalText('export_revision', 64) ?? '',
            $input->optionalId('after'),
        ));
        $csv = Writer::fromString();
        $csv->setEscape('');
        $escape = new EscapeFormula("'", [' ', "\n"]);
        $csv->addFormatter($escape->escapeRecord(...));
        $csv->insertOne(['Institutional ID', 'Primary program', 'Entry term', 'Student activity']);
        foreach ($page['items'] as $row) {
            $csv->insertOne([$row['institutional_id'], $row['program_code'], $row['entry_term_code'],
                $row['active'] ? 'Active' : 'Inactive']);
        }

        return new TextResponse($csv->toString(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="student-report-page.csv"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
