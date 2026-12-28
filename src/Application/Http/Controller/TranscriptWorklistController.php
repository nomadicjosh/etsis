<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Transcript\Command\AssignTranscriptWorkCommand;
use Domain\Transcript\Query\TranscriptWorkAssigneesQuery;
use Domain\Transcript\Query\TranscriptWorkAssignmentQuery;
use Domain\Transcript\Query\TranscriptWorklistQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans_html;

final readonly class TranscriptWorklistController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }
    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $scope = $f->search("scope", 16);
        $status = $f->search("status", 16);
        $held = $f->search("held", 8);
        return new JsonResponse(
            $this->queries->execute(new TranscriptWorklistQuery(
                $scope === "" ? "all" : $scope,
                $status === "" ? "active" : $status,
                $f->search("search", 80),
                $f->optionalId("after"),
                $held === "" ? "all" : $held,
            )),
        );
    }
    public function assignees(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new TranscriptWorkAssigneesQuery($f->search("search", 80), $f->optionalId("after")),
        ));
    }
    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptWorkAssignmentQuery(new EntityId($id))));
    }
    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists("assignee_id", $body) ||
            !array_key_exists("assignee_person_id", $body)
        ) {
            throw new ValidationException([
                [
                    "field" => "assignee_id",
                    "message" => trans_html("Choose an eligible colleague or explicitly clear the assignment."),
                ],
            ]);
        }
        $f = FormInput::from($request);
        $this->commands->execute(new AssignTranscriptWorkCommand(
            new EntityId($id),
            $f->integer("version", 0, 2147483646),
            $f->integer("request_version", 0, 2147483647),
            $f->optionalId("assignee_id"),
            $f->optionalId("assignee_person_id"),
        ));
        return new JsonResponse($this->queries->execute(new TranscriptWorkAssignmentQuery(new EntityId($id))));
    }
}
