<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\ActorNames;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ChangePellParticipationCommand;
use Domain\Aid\Query\PellParticipationQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellParticipationController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private ActorNames $names,
    ) {
    }

    public function view(): ResponseInterface
    {
        return $this->json();
    }

    public function change(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new ChangePellParticipationCommand(
            version: $f->integer('version', 0, 1_000_000),
            enabled: $f->requiredBoolean('enabled'),
            reason: $f->text('reason', 500),
        ));
        return $this->json();
    }

    /** Screens show who changed Pell as a name; the account reference stays on the server. */
    private function json(): ResponseInterface
    {
        $data = $this->queries->execute(new PellParticipationQuery());
        $data['changes'] = array_map(static function (array $change): array {
            unset($change['actor_id']);
            return $change;
        }, $this->names->attach($data['changes']));
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
