<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\RecordPrerequisitePermissionCommand;
use Domain\Registration\Query\PrerequisitePermissionConfirmationQuery;
use Domain\Registration\Query\PrerequisitePermissionHistoryQuery;
use Domain\Registration\Query\PrerequisitePermissionQuery;
use Domain\Registration\Query\PrerequisitePermissionReviewQuery;
use Domain\Registration\Query\PrerequisitePermissionSectionsQuery;
use Domain\Registration\Query\SavedPrerequisitePermissionQuery;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisPrerequisitePermissionController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function sections(ServerRequest $request, string $student, string $pursuit): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new PrerequisitePermissionSectionsQuery(
            new EntityId($student),
            new EntityId($pursuit),
            $f->search("search", 80),
            $f->optionalId("after"),
        )));
    }

    public function view(
        ServerRequest $request,
        string $student,
        string $pursuit,
        string $section,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(
            new PrerequisitePermissionQuery(new EntityId($student), new EntityId($pursuit), new EntityId($section)),
        ));
    }

    public function review(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $section,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new PrerequisitePermissionReviewQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($section),
            $this->explicit($request, "expires_at", "string"),
            $f->text("revision", 64),
            $f->bodyText("reason"),
        )));
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
        string $pursuit,
        string $section,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($section),
            $f->id("stream_id"),
            $f->id("operation_id"),
            $this->explicit($request, "approval", "array"),
            $f->text("revision", 64),
            $f->bodyText("reason"),
            $f->bodyText("review_token"),
        ];
        $this->commands->execute(new RecordPrerequisitePermissionCommand(...$arguments));
        return new JsonResponse(
            $this->queries->execute(new PrerequisitePermissionConfirmationQuery(...$arguments)),
        );
    }

    public function savedDecision(
        string $student,
        string $pursuit,
        string $section,
        string $operation,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new SavedPrerequisitePermissionQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($section),
            new EntityId($operation),
        )));
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $pursuit,
        string $section,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new PrerequisitePermissionHistoryQuery(
            new EntityId($student),
            new EntityId($pursuit),
            new EntityId($section),
            FormInput::from($request)->optionalText("cursor", 8192),
        )));
    }

    private function explicit(#[\SensitiveParameter] ServerRequest $request, string $key, string $type): mixed
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists($key, $body) ||
            ($body[$key] !== null && get_debug_type($body[$key]) !== $type)
        ) {
            throw new ValidationException([
                [
                    "field" => $key,
                    "message" => trans("Provide the reviewed choice explicitly; use null only to revoke."),
                ],
            ]);
        }
        return $body[$key];
    }
}
