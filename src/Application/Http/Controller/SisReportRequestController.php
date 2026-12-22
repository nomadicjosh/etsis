<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Reporting\Command\ChangeReportRequestCommand;
use Domain\Reporting\Command\CreateReportRequestCommand;
use Domain\Reporting\Query\ChangedReportRequestQuery;
use Domain\Reporting\Query\CreatedReportRequestQuery;
use Domain\Reporting\Query\ReportRequestHistoryQuery;
use Domain\Reporting\Query\ReportRequestQuery;
use Domain\Reporting\Query\ReportRequestReceiptQuery;
use Domain\Reporting\Query\ReportRequestsQuery;
use Domain\Reporting\Query\ReviewReportDeliveryQuery;
use Domain\Reporting\ValueObject\ReportRequestBrief;
use Domain\Reporting\ValueObject\ReportRequestChange;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisReportRequestController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = $f->id("operation_id");
        $brief = new ReportRequestBrief(
            $f->text("title", 120),
            $f->bodyText("question"),
            $f->bodyText("purpose"),
            $f->optionalText("due_on", 10),
        );
        $this->commands->execute(new CreateReportRequestCommand($id, $brief));
        return new JsonResponse($this->queries->execute(new CreatedReportRequestQuery($id, $brief)), 201);
    }
    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new ReportRequestsQuery($f->boolean("queue"), $f->optionalText("status", 24), $f->optionalId("after")),
        ));
    }
    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ReportRequestQuery(new EntityId($id))));
    }
    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new ReportRequestHistoryQuery(new EntityId($id), $f->optionalInteger("after_version") ?? -1),
        ));
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new ReviewReportDeliveryQuery(new EntityId($id), FormInput::from($request)->id("report_id")),
        ));
    }
    public function change(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $note = is_array($body) ? $body["note"] ?? "" : "";
        if (!is_string($note)) {
            throw new ValidationException([["field" => "note", "message" => "Enter a text message."]]);
        }
        $request = new EntityId($id);
        $operation = $f->id("operation_id");
        $version = $f->integer("version");
        $change = new ReportRequestChange(
            $f->text("action", 16),
            $note,
            $f->optionalId("report_id"),
            $f->optionalText("delivery_revision", 64),
        );
        $this->commands->execute(new ChangeReportRequestCommand($request, $operation, $version, $change));
        return new JsonResponse($this->queries->execute(
            new ChangedReportRequestQuery($request, $operation, $version, $change),
        ));
    }
    public function receipt(string $id, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new ReportRequestReceiptQuery(new EntityId($id), new EntityId($operation))),
        );
    }
}
