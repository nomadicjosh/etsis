<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Gradebook\Command\ChangeGradingScaleCommand;
use Domain\Gradebook\Query\GradingScaleConfirmationQuery;
use Domain\Gradebook\Query\GradingScaleQuery;
use Domain\Gradebook\Query\GradingScaleReceiptQuery;
use Domain\Gradebook\Query\GradingScaleReviewQuery;
use Domain\Gradebook\ValueObject\GradingScaleDefinition;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisGradingScaleController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function global(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradingScaleQuery()));
    }

    public function view(string $program): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradingScaleQuery(new EntityId($program))));
    }

    public function review(ServerRequest $request, ?string $program = null): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists("definition", $body) ||
            ($body["definition"] !== null && !is_array($body["definition"]))
        ) {
            throw new \InvalidArgumentException(
                trans("Supply a grading definition or null to inherit the global scale."),
            );
        }
        $reason = $body["reason"] ?? "";
        if (!is_string($reason)) {
            throw new ValidationException([
                [
                    "field" => "reason",
                    "message" => trans("Enter a reason for this grading policy change."),
                ],
            ]);
        }
        return new JsonResponse($this->queries->execute(new GradingScaleReviewQuery(
            $program === null ? null : new EntityId($program),
            $body["definition"] === null ? null : new GradingScaleDefinition($body["definition"]),
            $reason,
            FormInput::from($request)->text('revision', 64),
        )));
    }

    public function receipt(ServerRequest $request, ?string $program = null): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradingScaleReceiptQuery(
            $program === null ? null : new EntityId($program),
            FormInput::from($request)->id('operation_id'),
        )));
    }

    public function commit(ServerRequest $request, ?string $program = null): ResponseInterface
    {
        $scope = $program === null ? null : new EntityId($program);
        $token = FormInput::from($request)->text("review_token", 65536);
        $this->commands->execute(new ChangeGradingScaleCommand($scope, $token));
        return new JsonResponse($this->queries->execute(new GradingScaleConfirmationQuery($scope, $token)));
    }
}
