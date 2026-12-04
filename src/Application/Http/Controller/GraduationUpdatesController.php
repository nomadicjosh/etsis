<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Graduation\Service\GraduationUpdatesService;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class GraduationUpdatesController
{
    public function __construct(private GraduationUpdatesService $service)
    {
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->detail(new EntityId($id)));
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $include = $f->search("include_read", 1);
        if (!in_array($include, ["", "0", "1"], true)) {
            throw new InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html("Choose whether to include read graduation notifications."),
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
