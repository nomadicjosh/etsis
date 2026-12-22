<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Workspace\Command\ExecuteConsoleOperationCommand;
use Domain\Workspace\Query\ConsoleOperationQuery;
use Domain\Workspace\Query\ExecutedConsoleOperationQuery;
use Domain\Workspace\Query\OperationsConsoleAvailableQuery;
use Domain\Workspace\Query\OperationsConsoleListingQuery;
use Domain\Workspace\Query\ReviewConsoleOperationQuery;
use Infrastructure\Operations\PhpLogProbe;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class OperationsConsoleController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function listing(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OperationsConsoleListingQuery(
            new FormInput($request->getQueryParams())->optionalId('after'),
        )));
    }

    public function probeWebLog(): ResponseInterface
    {
        if (!$this->queries->execute(new OperationsConsoleAvailableQuery())) {
            throw new AccessDeniedException();
        }

        return new JsonResponse(PhpLogProbe::submit(web: true));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewConsoleOperationQuery(
            $f->text('action', 32),
            $f->text('reason', 500),
            $f->integer('retry_after', 30, 3600),
            $f->optionalId('previous'),
        )));
    }

    public function execute(ServerRequest $request): ResponseInterface
    {
        $previous = ignore_user_abort(true);
        try {
            $token = FormInput::from($request)->text('review_token', 8192);
            $this->commands->execute(new ExecuteConsoleOperationCommand($token));
            return new JsonResponse($this->queries->execute(new ExecutedConsoleOperationQuery($token)));
        } finally {
            ignore_user_abort((bool) $previous);
        }
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ConsoleOperationQuery(new EntityId($id))));
    }
}
