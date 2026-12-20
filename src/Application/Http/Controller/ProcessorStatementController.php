<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Payments\Command\RemoveProcessorStatementCommand;
use Domain\Payments\Command\StartProcessorStatementCommand;
use Domain\Payments\Query\ProcessorStatementQuery;
use Domain\Payments\Query\ProcessorStatementsQuery;
use Domain\Payments\Query\StartedProcessorStatementQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class ProcessorStatementController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, [
            "Cache-Control" => "private, no-store",
        ]);
    }

    public function directory(ServerRequest $request): ResponseInterface
    {
        return $this->json(
            $this->queries->execute(
                new ProcessorStatementsQuery(
                    new FormInput($request->getQueryParams())->optionalId("after"),
                ),
            ),
        );
    }

    public function start(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $connection = $f->id("connection_id");
        $payout = $f->text("reference", 191);
        $this->commands->execute(new StartProcessorStatementCommand($connection, $payout));
        return $this->json(
            $this->queries->execute(new StartedProcessorStatementQuery($connection, $payout)),
        );
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json(
            $this->queries->execute(
                new ProcessorStatementQuery(
                    new EntityId($id),
                    array_key_exists("offset", $request->getQueryParams())
                        ? $f->integer("offset")
                        : 0,
                ),
            ),
        );
    }

    public function remove(
        ServerRequest $request,
        string $id,
    ): ResponseInterface {
        $this->commands->execute(
            new RemoveProcessorStatementCommand(
                new EntityId($id),
                FormInput::from($request)->integer("version"),
            ),
        );
        return $this->json(["removed" => true]);
    }
}
