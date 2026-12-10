<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\Operations\ConsoleOperationService;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\AccessDeniedException;
use Infrastructure\Operations\PhpLogProbe;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class OperationsConsoleController
{
    public function __construct(private ConsoleOperationService $service)
    {
    }

    public function listing(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->listing(
            new FormInput($request->getQueryParams())->optionalId('after'),
        ));
    }

    public function probeWebLog(): ResponseInterface
    {
        if (!$this->service->available()) {
            throw new AccessDeniedException();
        }

        return new JsonResponse(PhpLogProbe::submit(web: true));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->review(
            $f->text('action', 32),
            $f->text('reason', 500),
            $f->integer('retry_after', 30, 3600),
            $f->optionalId('previous'),
        ));
    }

    public function execute(ServerRequest $request): ResponseInterface
    {
        $previous = ignore_user_abort(true);
        try {
            return new JsonResponse($this->service->execute(FormInput::from($request)->text('review_token', 8192)));
        } finally {
            ignore_user_abort((bool) $previous);
        }
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->show(new EntityId($id)));
    }
}
