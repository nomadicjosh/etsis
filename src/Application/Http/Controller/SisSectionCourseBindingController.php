<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\BindSectionCourseCommand;
use Domain\Registration\Query\SectionCourseBindingQuery;
use Domain\Registration\Query\SectionCourseBindingReceiptQuery;
use Domain\Registration\Query\SectionCourseBindingReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionCourseBindingController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new SectionCourseBindingQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText("cursor", 16384),
                ),
            ),
        );
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new SectionCourseBindingReviewQuery(new EntityId($id), $f->id("version_id"), $f->bodyText("reason")),
            ),
        );
    }

    public function commit(ServerRequest $request, string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $token = FormInput::from($request)->text("review_token", 65536);
        $this->commands->execute(new BindSectionCourseCommand($section, $token));
        return new JsonResponse($this->queries->execute(new SectionCourseBindingReceiptQuery($section, $token)));
    }
}
