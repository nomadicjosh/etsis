<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\ApproveMoodlePersonLinkCommand;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodlePersonLinkApprovalQuery;
use Domain\Lms\Query\MoodlePersonLinkQuery;
use Domain\Lms\Query\MoodlePersonLinkReviewQuery;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodlePersonLinkController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function status(string $person): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MoodlePersonLinkQuery(new EntityId($person))));
    }

    public function review(ServerRequest $request, string $person): ResponseInterface
    {
        $input = FormInput::from($request);
        try {
            return new JsonResponse(
                $this->queries->execute(
                    new MoodlePersonLinkReviewQuery(
                        new EntityId($person),
                        new MoodleExternalId($input->text("moodle_user_id", 19)),
                        $input->text("reason", 500),
                    ),
                ),
            );
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }

    public function confirm(ServerRequest $request, string $person): ResponseInterface
    {
        $id = new EntityId($person);
        $token = FormInput::from($request)->text("review_token", 16384);
        try {
            $this->commands->execute(new ApproveMoodlePersonLinkCommand($id, $token));
            return new JsonResponse($this->queries->execute(new MoodlePersonLinkApprovalQuery($id, $token)));
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }
}
