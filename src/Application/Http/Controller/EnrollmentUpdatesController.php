<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\DeleteEnrollmentUpdateCommand;
use Domain\Registration\Command\MarkEnrollmentUpdateReadCommand;
use Domain\Registration\Query\EnrollmentOutcomeQuery;
use Domain\Registration\Query\EnrollmentUpdateQuery;
use Domain\Registration\Query\EnrollmentUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class EnrollmentUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function ownerOutcome(string $student, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new EnrollmentOutcomeQuery(
            student: new EntityId($student),
            enrollment: new EntityId($enrollment),
        )));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search("include_read", 1);
        if (!in_array($include, ["", "0", "1"], true)) {
            throw new InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html(
                    'Choose whether to include read course-registration notifications.',
                ),
            );
        }
        return new JsonResponse($this->queries->execute(new EnrollmentUpdatesQuery(
            unreadOnly: $include !== "1",
            afterAt: $f->optionalText("after_at", 27),
            after: $f->optionalId("after"),
        )));
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(new DeleteEnrollmentUpdateCommand(
            notice: new EntityId($id),
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse(['deleted' => true]);
    }

    /** The enrollment outcome opens from the read notice, so the reply is the notice as it now stands. */
    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $notice = new EntityId($id);
        $this->commands->execute(new MarkEnrollmentUpdateReadCommand(
            notice: $notice,
            revision: FormInput::from($request)->integer("revision", 0, 2147483647),
        ));
        return new JsonResponse($this->queries->execute(new EnrollmentUpdateQuery($notice)));
    }
}
