<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Domain\Student\Service\RestrictionService;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRestrictionController
{
    public function __construct(private RestrictionService $service)
    {
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $restriction = $this->placement($f);
        $this->service->create($restriction, $f->bodyText('note'), $f->optionalId('office_id'));

        return new JsonResponse(['id' => $restriction->id->value], 201);
    }

    public function placementReceipt(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $restriction = $this->placement($f);
        $this->service->placementReceipt($restriction, $f->bodyText('note'), $f->id('office_id'));

        return new JsonResponse(['id' => $restriction->id->value]);
    }

    private function placement(FormInput $f): Restriction
    {
        return new Restriction(
            $f->id('operation_id'),
            $f->id('person_id'),
            $f->text('code', 22),
            $f->integer('severity', 0, 1000),
            new DateRange($f->date('starts_on'), $f->optionalDate('ends_on')),
            $f->requiredBoolean('blocks_staff')
        );
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->view(new EntityId($id)));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->page(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        ));
    }

    public function end(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->service->end(
            new EntityId($id),
            $f->date('ends_on'),
            $f->text('revision', 64),
            $operation,
            $f->bodyText('reason')
        );

        return $this->saved($id, $operation, 'end');
    }

    public function notes(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->notes(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        ));
    }

    public function appendNote(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->service->appendNote(new EntityId($id), $operation, $f->bodyText('note'));

        return $this->saved($id, $operation, 'note');
    }

    public function noteReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->service->noteReceipt(new EntityId($id), $operation, $f->bodyText('note'));

        return $this->saved($id, $operation, 'note');
    }

    public function endReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->service->endReceipt(
            new EntityId($id),
            $f->date('ends_on'),
            $f->text('revision', 64),
            $operation,
            $f->bodyText('reason'),
        );

        return $this->saved($id, $operation, 'end');
    }

    private function saved(string $id, EntityId $operation, string $action): ResponseInterface
    {
        return new JsonResponse([
            'status' => 'saved',
            'id' => $id,
            'operation_id' => $operation->value,
            'action' => $action,
        ]);
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        $cursor = FormInput::from($request)->search('cursor', 2000);
        return new JsonResponse($this->service->history(
            new EntityId($id),
            $cursor === '' ? null : $cursor
        ));
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->queue(
            $f->search(),
            $f->optionalId('after'),
            $f->search('assignment', 16) ?: 'all',
            $f->boolean('due')
        ));
    }

    public function followUp(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->followUp(new EntityId($id)));
    }

    public function followUpPeople(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->followUpPeople(
            new EntityId($id),
            $f->search(),
            $f->optionalId('after')
        ));
    }

    public function saveFollowUp(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->service->saveFollowUp(
            new EntityId($id),
            $f->id('office_id'),
            $f->integer('work_revision'),
            $f->requiredNullableId('assigned_user_id'),
            $f->requiredNullableDate('follow_up_on')
        );
        return new JsonResponse(['status' => 'saved']);
    }

    public function bind(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $office = $f->id('office_id');
        $operation = $f->id('operation_id');
        $this->service->bind(
            new EntityId($id),
            $office,
            $operation,
            $f->text('revision', 64),
            $f->bodyText('reason'),
        );
        return $this->routingResult($id, $office, $operation);
    }

    public function routingReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $office = $f->id('office_id');
        $operation = $f->id('operation_id');
        $this->service->routingReceipt(
            new EntityId($id),
            $office,
            $operation,
            $f->text('revision', 64),
            $f->bodyText('reason'),
        );
        return $this->routingResult($id, $office, $operation);
    }

    private function routingResult(string $id, EntityId $office, EntityId $operation): ResponseInterface
    {
        return new JsonResponse([
            'status' => 'saved',
            'id' => $id,
            'office_id' => $office->value,
            'operation_id' => $operation->value,
        ]);
    }

    public function reviewHandoff(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->reviewHandoff(
            new EntityId($id),
            $f->id('to_office_id'),
            $f->bodyText('reason')
        ));
    }

    public function findHandoff(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->service->findHandoff(
            new EntityId($id),
            $input->id('operation_id'),
            $input->optionalBoolean('compare') ?? false,
        ));
    }

    public function handoffReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->handoffReceipt(
            new EntityId($id),
            FormInput::from($request)->bodyText('review_token'),
        ));
    }

    public function confirmHandoff(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->confirmHandoff(
            new EntityId($id),
            $f->bodyText('review_token'),
            $f->requiredBoolean('acknowledge_access')
        ));
    }
}
