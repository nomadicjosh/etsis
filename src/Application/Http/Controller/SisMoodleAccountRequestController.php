<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\RecoverMoodleAccountLinkCommand;
use Domain\Lms\Command\RequestMoodleAccountCommand;
use Domain\Lms\Command\ResolveMoodleAccountAccessCommand;
use Domain\Lms\Exception\MoodleConnectionUnavailableException;
use Domain\Lms\Query\MoodleAccountReceiptQuery;
use Domain\Lms\Query\MoodleAccountRecoveryQuery;
use Domain\Lms\Query\MoodleAccountRecoveryReviewQuery;
use Domain\Lms\Query\MoodleAccountRequestApprovalQuery;
use Domain\Lms\Query\MoodleAccountRequestQuery;
use Domain\Lms\Query\MoodleAccountRequestReviewQuery;
use Domain\Lms\Query\MoodleAccountResolutionReviewQuery;
use Domain\Lms\ValueObject\MoodleAccountDraft;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodleAccountRequestController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function status(string $person): ResponseInterface
    {
        return $this->respond(fn() => $this->queries->execute(new MoodleAccountRequestQuery(new EntityId($person))));
    }

    public function review(ServerRequest $request, string $person): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->respond(
            fn() => $this->queries->execute(
                new MoodleAccountRequestReviewQuery(
                    new EntityId($person),
                    new MoodleAccountDraft(
                        $input->text("username", 100),
                        $input->text("email", 100),
                        $input->text("sign_in", 20),
                    ),
                    $input->text("reason", 500),
                ),
            ),
        );
    }

    public function confirm(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->respond(function () use ($request, $person): array {
            $id = new EntityId($person);
            $token = FormInput::from($request)->text("review_token", 16384);
            $this->commands->execute(new RequestMoodleAccountCommand($id, $token));
            return $this->queries->execute(new MoodleAccountRequestApprovalQuery($id, $token));
        });
    }

    public function reviewResolution(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->respond(
            fn() => $this->queries->execute(
                new MoodleAccountResolutionReviewQuery(
                    new EntityId($person),
                    FormInput::from($request)->text("reason", 500),
                ),
            ),
        );
    }

    public function confirmResolution(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->respond(function () use ($request, $person): array {
            // A resolution either completes or throws; its result never varies.
            $this->commands->execute(
                new ResolveMoodleAccountAccessCommand(
                    new EntityId($person),
                    FormInput::from($request)->text("review_token", 16384),
                ),
            );
            return ["state" => "completed"];
        });
    }

    public function inspectReceipt(string $person): ResponseInterface
    {
        return $this->respond(fn() => $this->queries->execute(new MoodleAccountReceiptQuery(new EntityId($person))));
    }

    public function reviewRecovery(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->respond(
            fn() => $this->queries->execute(
                new MoodleAccountRecoveryReviewQuery(
                    new EntityId($person),
                    FormInput::from($request)->text("reason", 500),
                ),
            ),
        );
    }

    public function confirmRecovery(ServerRequest $request, string $person): ResponseInterface
    {
        return $this->respond(function () use ($request, $person): array {
            $id = new EntityId($person);
            $token = FormInput::from($request)->text("review_token", 16384);
            $this->commands->execute(new RecoverMoodleAccountLinkCommand($id, $token));
            return $this->queries->execute(new MoodleAccountRecoveryQuery($id, $token));
        });
    }

    /** @param \Closure():array<string,mixed> $operation */
    private function respond(\Closure $operation): ResponseInterface
    {
        try {
            return new JsonResponse($operation());
        } catch (MoodleConnectionUnavailableException $error) {
            return new JsonResponse(["error" => $error->getMessage()], 503);
        }
    }
}
