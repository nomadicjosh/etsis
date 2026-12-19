<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\PublishCourseDefinitionCommand;
use Domain\Catalog\Query\CoursePublicationReviewQuery;
use Domain\Catalog\Query\CoursePublicationVersionsQuery;
use Domain\Catalog\Query\PublishedCourseDefinitionQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisCoursePublicationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new CoursePublicationReviewQuery(new EntityId($id), $f->bodyText("reason"))),
        );
    }

    public function publish(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $course = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 524288);
        $this->commands->execute(new PublishCourseDefinitionCommand($course, $token));
        return new JsonResponse($this->queries->execute(new PublishedCourseDefinitionQuery($course, $token)));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new CoursePublicationVersionsQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText("cursor", 16384),
                ),
            ),
        );
    }
}
