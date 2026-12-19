<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\PublishProgramCommand;
use Domain\Catalog\Command\SaveProgramDraftCommand;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Query\ProgramDraftQuery;
use Domain\Catalog\Query\ProgramPublicationQuery;
use Domain\Catalog\Query\ProgramPublicationReviewQuery;
use Domain\Catalog\Query\ProgramVersionsQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisProgramPublicationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function draft(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProgramDraftQuery(new EntityId($id))));
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists("description", $body) ||
            ($body["description"] !== null && !is_string($body["description"]))
        ) {
            throw new InvalidArgumentException(
                trans("Provide a plain-text program description or leave it blank."),
            );
        }
        foreach (ClassificationKind::programKinds() as $kind) {
            if (!array_key_exists($kind->value . "_id", $body)) {
                throw new InvalidArgumentException(trans("Provide all program classification choices."));
            }
        }
        if (
            !is_array($body["additional_campus_ids"] ?? null) ||
            !array_is_list($body["additional_campus_ids"]) ||
            count($body["additional_campus_ids"]) > 20 ||
            array_any($body["additional_campus_ids"], static fn(mixed $id): bool => !is_string($id))
        ) {
            throw new InvalidArgumentException(
                trans("Provide the additional campus choices, or an empty list."),
            );
        }
        $input = FormInput::from($request);
        if (
            !is_array($body['additional_department_ids'] ?? null)
            || !array_is_list($body['additional_department_ids'])
            || count($body['additional_department_ids']) > 5
            || array_any($body['additional_department_ids'], static fn (mixed $id): bool => !is_string($id))
        ) {
            throw new InvalidArgumentException(
                trans('Provide the additional department choices, or an empty list.'),
            );
        }
        $program = new EntityId($id);
        $this->commands->execute(
            new SaveProgramDraftCommand(
                $program,
                $input->text("code", 80),
                $input->text("title", 191),
                $body["description"],
                $input->optionalId("department_id"),
                $input->optionalId("academic_level_id"),
                $input->optionalId("award_id"),
                $input->text("revision", 64),
                school: $input->optionalId("school_id"),
                fieldOfStudy: $input->optionalId("field_of_study_id"),
                campus: $input->optionalId("campus_id"),
                additionalCampuses: array_map(
                    static fn(string $site): EntityId => new EntityId($site),
                    $body["additional_campus_ids"],
                ),
                additionalDepartments: array_map(
                    static fn (string $id): EntityId => new EntityId($id),
                    $body['additional_department_ids']
                ),
            ),
        );
        return new JsonResponse($this->queries->execute(new ProgramDraftQuery($program)));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ProgramPublicationReviewQuery(
                new EntityId($id),
                $input->id("academic_year_id"),
                $input->bodyText("reason"),
            )),
        );
    }

    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $program = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 131072);
        $this->commands->execute(new PublishProgramCommand($program, $token));
        return new JsonResponse($this->queries->execute(new ProgramPublicationQuery($program, $token)));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new ProgramVersionsQuery(
                new EntityId($id),
                FormInput::from($request)->optionalText("cursor", 16384),
            )),
        );
    }
}
