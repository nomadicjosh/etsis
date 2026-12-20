<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\ApproveMoodleInstallationCommand;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodleInstallationApprovalQuery;
use Domain\Lms\Query\MoodleInstallationQuery;
use Domain\Lms\Query\MoodleInstallationReviewQuery;
use Domain\Lms\Query\MoodleInstallationVerificationQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodleBindingController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function status(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new MoodleInstallationQuery()));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        try {
            return new JsonResponse(
                $this->queries->execute(
                    new MoodleInstallationReviewQuery(FormInput::from($request)->text("reason", 500)),
                ),
            );
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 16384);
        try {
            $this->commands->execute(new ApproveMoodleInstallationCommand($token));
            return new JsonResponse($this->queries->execute(new MoodleInstallationApprovalQuery($token)));
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }

    public function verify(): ResponseInterface
    {
        try {
            return new JsonResponse($this->queries->execute(new MoodleInstallationVerificationQuery()));
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }
}
