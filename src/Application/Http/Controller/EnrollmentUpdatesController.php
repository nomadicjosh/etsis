<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Registration\Service\EnrollmentUpdatesService;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class EnrollmentUpdatesController
{
    public function __construct(private EnrollmentUpdatesService $service)
    {
    }

    public function ownerOutcome(string $student, string $enrollment): ResponseInterface
    {
        return new JsonResponse($this->service->ownerOutcome(new EntityId($student), new EntityId($enrollment)));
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
        return new JsonResponse(
            $this->service->page($include !== "1", $f->optionalText("after_at", 27), $f->optionalId("after")),
        );
    }

    public function delete(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->delete(
                new EntityId($id),
                FormInput::from($request)->integer("revision", 0, 2147483647),
            ),
        );
    }

    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->service->read(new EntityId($id), FormInput::from($request)->integer("revision", 0, 2147483647)),
        );
    }
}
