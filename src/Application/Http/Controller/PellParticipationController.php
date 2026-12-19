<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\PellParticipationService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellParticipationController
{
    public function __construct(
        private PellParticipationService $service,
        private \Application\View\ActorNames $names,
    ) {
    }

    public function view(): ResponseInterface
    {
        return $this->json($this->service->view());
    }

    public function change(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->change(
            $f->integer('version', 0, 1_000_000),
            $f->requiredBoolean('enabled'),
            $f->text('reason', 500),
        ));
    }

    /** Screens show who changed Pell as a name; the account reference stays on the server. */
    private function json(array $data): ResponseInterface
    {
        $data['changes'] = array_map(static function (array $change): array {
            unset($change['actor_id']);
            return $change;
        }, $this->names->attach($data['changes'] ?? []));
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
}
