<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\StartStudentHiatusCommand;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\Query\ReviewHiatusStartQuery;
use Domain\Student\Query\StartedStudentHiatusQuery;
use Domain\Student\ValueObject\HiatusImpact;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisHiatusWorkflowController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(
        ServerRequest $request,
        string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ReviewHiatusStartQuery(
                new EntityId($student),
                HiatusCode::parse($f->text("code", 8)),
                new DateRange(
                    $f->date("starts_on"),
                    $f->optionalDate("ends_on"),
                ),
            )),
        );
    }

    public function commit(
        #[\SensitiveParameter] ServerRequest $request,
        string $student,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $sections = is_array($body) ? $body["section_ids"] ?? null : null;
        if (
            !is_array($sections) ||
            !array_is_list($sections) ||
            count($sections) > 100
        ) {
            throw new ValidationException([
                [
                    "field" => "sections",
                    "message" => "Choose up to 100 course changes.",
                ],
            ]);
        }
        $ids = [];
        foreach ($sections as $id) {
            if (!is_string($id)) {
                throw new ValidationException([
                    [
                        "field" => "sections",
                        "message" => "Choose valid course sections.",
                    ],
                ]);
            }
            $ids[] = new EntityId($id);
        }
        $id = $f->id("operation_id");
        $studentId = new EntityId($student);
        $code = HiatusCode::parse($f->text("code", 8));
        $dates = new DateRange($f->date("starts_on"), $f->optionalDate("ends_on"));
        $note = $f->bodyText("note");
        $impact = new HiatusImpact(
            $f->requiredBoolean("deactivate"),
            $f->text("revision", 64),
            [],
            ...$ids,
        );
        $this->commands->execute(new StartStudentHiatusCommand(
            $id,
            $studentId,
            $code,
            $dates,
            $note,
            $impact,
            $f->text("review_token", 8192),
        ));
        return new JsonResponse(
            $this->queries->execute(new StartedStudentHiatusQuery($id, $studentId, $code, $dates, $note, $impact)),
            201,
        );
    }
}
