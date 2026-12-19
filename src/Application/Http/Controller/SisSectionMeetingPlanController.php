<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\PublishSectionMeetingPlanCommand;
use Domain\Registration\Query\SectionMeetingPlanReceiptQuery;
use Domain\Registration\Query\SectionMeetingPlanReviewQuery;
use Domain\Registration\Query\SectionMeetingPlanSetupQuery;
use Domain\Registration\Query\SectionMeetingPlanVersionsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionMeetingPlanController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function setup(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionMeetingPlanSetupQuery(new EntityId($id))));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new SectionMeetingPlanReviewQuery(new EntityId($id), FormInput::from($request)->bodyText('reason')),
            ),
        );
    }

    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $section = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', 1048576);
        $this->commands->execute(new PublishSectionMeetingPlanCommand($section, $token));
        return new JsonResponse($this->queries->execute(new SectionMeetingPlanReceiptQuery($section, $token)));
    }

    public function versions(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new SectionMeetingPlanVersionsQuery(
                    new EntityId($id),
                    FormInput::from($request)->optionalText('cursor', 16384),
                ),
            ),
        );
    }
}
