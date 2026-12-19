<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\SaveSectionContactHoursCommand;
use Domain\Registration\Query\SectionContactHoursQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisSectionContactController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }
    public function view(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionContactHoursQuery(new EntityId($id))));
    }
    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new SaveSectionContactHoursCommand(
                new EntityId($id),
                $f->optionalInteger("weekly_minutes"),
                $f->integer("version"),
            ),
        );
        return new JsonResponse(["status" => "saved"]);
    }
}
