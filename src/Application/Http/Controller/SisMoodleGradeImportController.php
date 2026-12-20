<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Lms\Command\CancelMoodleGradeIntakeCommand;
use Domain\Lms\Command\ClearMoodleGradeNoticeCommand;
use Domain\Lms\Command\DecideMoodleGradeCommand;
use Domain\Lms\Command\RequestMoodleGradeIntakeCommand;
use Domain\Lms\Query\MoodleGradeDecisionQuery;
use Domain\Lms\Query\MoodleGradeDecisionReceiptQuery;
use Domain\Lms\Query\MoodleGradeImportsQuery;
use Domain\Lms\Query\MoodleGradeIntakeQuery;
use Domain\Lms\Query\MoodleGradeNoticesQuery;
use Domain\Lms\Query\MoodleGradeReceiptQuery;
use Domain\Lms\Query\MoodleGradeResultQuery;
use Domain\Lms\Query\MoodleGradeReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisMoodleGradeImportController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(
        ServerRequest $request,
        string $section,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeImportsQuery(
                    new EntityId($section),
                    FormInput::from($request)->optionalId("after"),
                ),
            ),
        );
    }

    public function request(
        ServerRequest $request,
        string $section,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $id = new EntityId($section);
        $requestId = $f->id("request_id");
        $revision = $f->integer("revision", 0);
        $reason = $f->bodyText("reason");
        $this->commands->execute(new RequestMoodleGradeIntakeCommand($id, $requestId, $revision, $reason));
        return new JsonResponse($this->queries->execute(new MoodleGradeIntakeQuery($id, $requestId, $reason)));
    }

    public function cancel(
        ServerRequest $request,
        string $section,
    ): ResponseInterface {
        // A cancellation either succeeds or throws; its result never varies.
        $this->commands->execute(
            new CancelMoodleGradeIntakeCommand(
                new EntityId($section),
                FormInput::from($request)->integer("revision", 1),
            ),
        );
        return new JsonResponse(["state" => "cancelled"]);
    }

    public function show(
        ServerRequest $request,
        string $section,
        string $candidate,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeResultQuery(
                    new EntityId($section),
                    new EntityId($candidate),
                    new FormInput($request->getQueryParams())->optionalId("assignment_id"),
                ),
            ),
        );
    }

    public function review(
        ServerRequest $request,
        string $section,
        string $candidate,
    ): ResponseInterface {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeReviewQuery(
                    new EntityId($section),
                    new EntityId($candidate),
                    $f->integer("revision", 1),
                    $f->text("action", 12),
                    $f->optionalId("grade_id"),
                    $f->bodyText("reason"),
                    $f->optionalText("effective_on", 10),
                    $f->optionalId("assignment_id"),
                ),
            ),
        );
    }

    public function confirm(
        ServerRequest $request,
        string $section,
        string $candidate,
    ): ResponseInterface {
        $sectionId = new EntityId($section);
        $candidateId = new EntityId($candidate);
        $token = self::token($request);
        $this->commands->execute(new DecideMoodleGradeCommand($sectionId, $candidateId, $token));
        return new JsonResponse(
            $this->queries->execute(new MoodleGradeDecisionQuery($sectionId, $candidateId, $token)),
        );
    }

    public function receipt(ServerRequest $request, string $section, string $candidate): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeDecisionReceiptQuery(
                    new EntityId($section),
                    new EntityId($candidate),
                    self::token($request),
                ),
            ),
        );
    }

    public function findReceipt(ServerRequest $request, string $section, string $candidate): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeReceiptQuery(
                    new EntityId($section),
                    new EntityId($candidate),
                    FormInput::from($request)->id('operation_id'),
                ),
            ),
        );
    }

    public function notices(ServerRequest $request): ResponseInterface
    {
        $f =
        $request->getMethod() === "GET"
        ? new FormInput($request->getQueryParams())
        : FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(
                new MoodleGradeNoticesQuery(
                    !($f->optionalBoolean("include_read") ?? false),
                    $f->optionalId("after"),
                ),
            ),
        );
    }

    public function read(
        ServerRequest $request,
        string $notice,
    ): ResponseInterface {
        return $this->clear($request, $notice, false);
    }

    public function delete(
        ServerRequest $request,
        string $notice,
    ): ResponseInterface {
        return $this->clear($request, $notice, true);
    }

    private function clear(ServerRequest $request, string $notice, bool $delete): ResponseInterface
    {
        // Clearing either succeeds or throws; its result only names what was done.
        $this->commands->execute(
            new ClearMoodleGradeNoticeCommand(
                new EntityId($notice),
                FormInput::from($request)->integer("revision", 1),
                $delete,
            ),
        );
        return new JsonResponse(["state" => $delete ? "deleted" : "read"]);
    }

    private static function token(ServerRequest $request): string
    {
        return FormInput::from($request)->text("review_token", DecideMoodleGradeCommand::REVIEW_TOKEN_LIMIT);
    }
}
