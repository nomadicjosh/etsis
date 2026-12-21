<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\CreateBookingCategoryCommand;
use Domain\Scheduling\Command\EditBookingCategoryCommand;
use Domain\Scheduling\Query\BookingCategoryQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisBookingCategoryController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingCategoryQuery(new EntityId($id))));
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(
            new CreateBookingCategoryCommand($id, $f->text('code', 80), $f->text('name'), $f->text('tone', 6)),
        );
        return new JsonResponse(['id' => $id->value], 201);
    }

    public function edit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditBookingCategoryCommand(
            new EntityId($id),
            $f->text('code', 80),
            $f->text('name'),
            $f->text('tone', 6),
            $f->requiredBoolean('active'),
            $f->integer('version')
        ));
        return new JsonResponse(['status' => 'saved']);
    }
}
