<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Assistance\Exception\AssistanceUnavailableException;
use Domain\Assistance\ValueObject\AuthoringTask;
use Domain\Catalog\Query\CourseAssistancePreviewQuery;
use Domain\Catalog\Query\CourseAssistanceSuggestionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCourseAssistanceController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function preview(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseAssistancePreviewQuery(new EntityId($id))));
    }

    /** Assistance returns advice only; the course is not changed, so this is a query. */
    public function suggest(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $task = AuthoringTask::tryFrom($f->text("task", 30));
        if ($task === null) {
            throw new \InvalidArgumentException(trans("Choose an authoring task."));
        }
        try {
            return new JsonResponse(
                $this->queries->execute(
                    new CourseAssistanceSuggestionQuery(
                        new EntityId($id),
                        $task,
                        $f->boolean("consent"),
                        $f->text("revision", 64),
                    ),
                ),
            );
        } catch (AssistanceUnavailableException $exception) {
            return new JsonResponse(["error" => $exception->getMessage()], 503);
        }
    }
}
