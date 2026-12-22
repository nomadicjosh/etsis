<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\EntityId;
use Domain\Support\Command\RunHistoryCheckCommand;
use Domain\Support\Enum\HistoryCheckSubject;
use Domain\Support\Query\HistoryCheckReceiptsQuery;
use Domain\Support\Query\RecordedHistoryCheckQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class HistoryCheckController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    public function run(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        $subject = $this->kind($kind);
        $record = new EntityId($id);
        $receipt = EntityId::generate();
        $this->commands->execute(new RunHistoryCheckCommand($subject, $record, $receipt));
        return new JsonResponse($this->queries->execute(new RecordedHistoryCheckQuery($subject, $record, $receipt)));
    }
    public function history(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new HistoryCheckReceiptsQuery(
                $this->kind($kind),
                new EntityId($id),
                FormInput::from($request)->optionalId("after"),
            )),
        );
    }
    private function kind(string $kind): HistoryCheckSubject
    {
        return HistoryCheckSubject::tryFrom($kind) ??
        throw new \InvalidArgumentException("Choose a supported selected-record history check.");
    }
}
