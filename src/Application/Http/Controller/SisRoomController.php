<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\CreateBuildingCommand;
use Domain\Scheduling\Command\CreateRoomCommand;
use Domain\Scheduling\Command\EditBuildingCommand;
use Domain\Scheduling\Command\EditRoomCommand;
use Domain\Scheduling\Query\BuildingQuery;
use Domain\Scheduling\Query\RoomAgendaQuery;
use Domain\Scheduling\Query\RoomAvailabilityQuery;
use Domain\Scheduling\Query\RoomQuery;
use Domain\Scheduling\Query\RoomTimetableQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRoomController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RoomQuery(new EntityId($id))));
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new CreateRoomCommand(
            $id,
            $f->text('code', 80),
            $f->text('name'),
            $f->id('building_id'),
            $f->integer('capacity', 1, 100000)
        ));
        return new JsonResponse(['id' => $id->value], 201);
    }

    public function building(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BuildingQuery(new EntityId($id))));
    }

    public function createBuilding(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new CreateBuildingCommand($id, $f->text('code', 80), $f->text('name')));
        return new JsonResponse(['id' => $id->value], 201);
    }

    public function editBuilding(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditBuildingCommand(
            new EntityId($id),
            $f->text('code', 80),
            $f->text('name'),
            $f->text('revision', 64)
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function edit(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new EditRoomCommand(
            new EntityId($id),
            $f->text('code', 80),
            $f->text('name'),
            $f->id('building_id'),
            $f->integer('capacity', 1, 100000),
            $f->text('revision', 64)
        ));

        return new JsonResponse(['status' => 'saved']);
    }

    public function availability(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RoomAvailabilityQuery(
            new EntityId($id),
            $f->instant('starts_at'),
            $f->instant('ends_at')
        )));
    }

    public function agenda(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RoomAgendaQuery(
            new EntityId($id),
            $f->instant('starts_at'),
            $f->instant('ends_at'),
            $f->optionalId('after')
        )));
    }

    public function timetable(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);

        return new JsonResponse($this->queries->execute(new RoomTimetableQuery(
            new EntityId($id),
            $f->optionalText('date', 10),
            $f->optionalText('view', 5) ?? 'week'
        )));
    }
}
