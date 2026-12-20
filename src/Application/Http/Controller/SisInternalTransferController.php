<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Command\ConfirmInternalTransferCommand;
use Domain\Transfer\Query\InternalTransferAwardQuery;
use Domain\Transfer\Query\InternalTransferCandidatesQuery;
use Domain\Transfer\Query\InternalTransferConfirmationQuery;
use Domain\Transfer\Query\InternalTransferDecisionQuery;
use Domain\Transfer\Query\InternalTransferPageQuery;
use Domain\Transfer\Query\InternalTransferPublicationsQuery;
use Domain\Transfer\Query\InternalTransferReviewQuery;
use Domain\Transfer\Query\InternalTransferSearchQuery;
use Domain\Transfer\Query\InternalTransferTimelineQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisInternalTransferController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferPageQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }

    public function candidates(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferCandidatesQuery(
                new EntityId($student),
                new EntityId($assignment),
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }

    public function show(
        string $student,
        string $assignment,
        string $award,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferAwardQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($award),
            )),
        );
    }

    public function decision(string $student, string $assignment, string $award, string $operation): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferDecisionQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($award),
                new EntityId($operation),
            )),
        );
    }

    public function history(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $award,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferTimelineQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($award),
                FormInput::from($request)->optionalText("cursor", 4096),
            )),
        );
    }

    public function search(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $i = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new InternalTransferSearchQuery(
                new EntityId($student),
                new EntityId($assignment),
                $i->search(),
                $i->optionalId("after"),
            )),
        );
    }

    public function publications(
        ServerRequest $request,
        string $student,
        string $assignment,
        string $course,
    ): ResponseInterface {
        return new JsonResponse(
            $this->queries->execute(new InternalTransferPublicationsQuery(
                new EntityId($student),
                new EntityId($assignment),
                new EntityId($course),
                FormInput::from($request)->optionalText("cursor", 4096),
            )),
        );
    }

    public function review(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $i = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new InternalTransferReviewQuery(
                new EntityId($student),
                new EntityId($assignment),
                $i->text("action", 12),
                $this->details($request),
                $i->bodyText("reason"),
            )),
        );
    }

    public function confirm(
        ServerRequest $request,
        string $student,
        string $assignment,
    ): ResponseInterface {
        $i = FormInput::from($request);
        $arguments = [
            new EntityId($student),
            new EntityId($assignment),
            $i->id("operation_id"),
            $i->text("action", 12),
            $this->details($request),
            $i->bodyText("reason"),
            $i->text("revision", 64),
            $i->bodyText("review_token"),
        ];
        $this->commands->execute(new ConfirmInternalTransferCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new InternalTransferConfirmationQuery(...$arguments)));
    }

    /** @return array<string,mixed> */
    private function details(ServerRequest $request): array
    {
        $r = $request->getParsedBody()["request"] ?? null;
        if (!is_array($r)) {
            throw new \InvalidArgumentException(
                trans("Explicit receiving request required."),
            );
        }
        return $r;
    }
}
