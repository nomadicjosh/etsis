<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Graduation\Command\ConfirmGraduationDecisionCommand;
use Domain\Graduation\Command\ConfirmGraduationGroupCommand;
use Domain\Graduation\Query\ConfirmedGraduationDecisionQuery;
use Domain\Graduation\Query\ConfirmedGraduationGroupQuery;
use Domain\Graduation\Query\CredentialDecisionReceiptQuery;
use Domain\Graduation\Query\GraduationDecisionReviewQuery;
use Domain\Graduation\Query\GraduationEvaluationQuery;
use Domain\Graduation\Query\GraduationEvaluationReceiptQuery;
use Domain\Graduation\Query\GraduationGroupReceiptQuery;
use Domain\Graduation\Query\GraduationGroupReviewQuery;
use Domain\Graduation\Query\GraduationQuery;
use Domain\Graduation\Query\GraduationQueueQuery;
use Domain\Graduation\Query\GraduationTimelineQuery;
use Domain\Graduation\Query\VerifyGraduationEvaluationQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisGraduationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new GraduationQuery(
                new EntityId($student),
                new EntityId($assignment),
                "staff",
            )),
        );
    }

    public function owner(
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new GraduationQuery(
                new EntityId($student),
                new EntityId($assignment),
                "owner",
            )),
        );
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new GraduationTimelineQuery(
                new EntityId($student),
                new EntityId($assignment),
                "staff",
                FormInput::from($request)->optionalText("cursor", 4096),
            )),
        );
    }

    public function ownerHistory(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new GraduationTimelineQuery(
                new EntityId($student),
                new EntityId($assignment),
                "owner",
                FormInput::from($request)->optionalText("cursor", 4096),
            )),
        );
    }

    public function evaluation(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduationEvaluationQuery(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->integer('version', 1, 2000),
            'staff',
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function evaluationReceipt(string $student, string $assignment, string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduationEvaluationReceiptQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($reference),
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function verifyEvaluation(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new VerifyGraduationEvaluationQuery(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->integer('version', 1, 2000),
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function credentialDecisionReceipt(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $reference,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new CredentialDecisionReceiptQuery(
            new EntityId($student),
            new EntityId($assignment),
            new EntityId($reference),
            compare: ($request->getQueryParams()['compare'] ?? null) === '1',
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function ownerEvaluation(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduationEvaluationQuery(
            new EntityId($student),
            new EntityId($assignment),
            FormInput::from($request)->integer('version', 1, 2000),
            'owner',
        )), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new GraduationDecisionReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $input->text("action", 20),
                self::array($request, "request"),
                $input->bodyText("reason"),
            )),
        );
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $input = FormInput::from($request);
        $values = [
            new EntityId($student),
            new EntityId($assignment),
            $input->id("operation_id"),
            $input->text("action", 20),
            self::array($request, "request"),
            $input->text("revision", 64),
            $input->bodyText("reason"),
            $input->bodyText("review_token"),
        ];
        $this->commands->execute(new ConfirmGraduationDecisionCommand(...$values));
        return new JsonResponse($this->queries->execute(new ConfirmedGraduationDecisionQuery(...$values)));
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new GraduationQueueQuery(
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }

    public function groupReceipt(string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GraduationGroupReceiptQuery(new EntityId($reference))));
    }

    public function reviewGroup(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new GraduationGroupReviewQuery(
                self::array($request, "candidates"),
                FormInput::from($request)->bodyText("reason"),
            )),
        );
    }

    public function confirmGroup(ServerRequest $request): ResponseInterface
    {
        $reviews = self::array($request, "reviews");
        $this->commands->execute(new ConfirmGraduationGroupCommand($reviews));
        return new JsonResponse($this->queries->execute(new ConfirmedGraduationGroupQuery($reviews)));
    }

    private static function array(ServerRequest $request, string $key): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body[$key] ?? null)) {
            throw new \InvalidArgumentException(
                "Provide the selected graduation details.",
            );
        }
        return $body[$key];
    }
}
