<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Assistance\Exception\AssistanceUnavailableException;
use Domain\DegreeAudit\Query\CourseGroupAssistancePreviewQuery;
use Domain\DegreeAudit\Query\CourseGroupAssistanceSuggestionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

/** Assistance only suggests changes: nothing is saved, so both actions are queries. */
final readonly class SisCourseGroupAssistanceController
{
    public function __construct(private QueryBus $queries)
    {
    }
    public function preview(string $id): ResponseInterface
    {
        try {
            return new JsonResponse(
                $this->queries->execute(new CourseGroupAssistancePreviewQuery(new EntityId($id))),
            );
        } catch (AssistanceUnavailableException $exception) {
            return new JsonResponse(["error" => $exception->getMessage()], 503);
        }
    }
    public function suggest(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        try {
            return new JsonResponse(
                $this->queries->execute(new CourseGroupAssistanceSuggestionQuery(
                    new EntityId($id),
                    $f->boolean("consent"),
                    $f->text("revision", 64),
                )),
            );
        } catch (AssistanceUnavailableException $exception) {
            return new JsonResponse(["error" => $exception->getMessage()], 503);
        }
    }
}
