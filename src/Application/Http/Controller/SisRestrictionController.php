<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Command\AddRestrictionNoteCommand;
use Domain\Student\Command\AssignRestrictionOfficeCommand;
use Domain\Student\Command\ConfirmRestrictionHandoffCommand;
use Domain\Student\Command\EndRestrictionCommand;
use Domain\Student\Command\PlaceRestrictionCommand;
use Domain\Student\Command\SaveRestrictionFollowUpCommand;
use Domain\Student\Query\ConfirmedRestrictionHandoffQuery;
use Domain\Student\Query\PersonRestrictionsQuery;
use Domain\Student\Query\RestrictionEndReceiptQuery;
use Domain\Student\Query\RestrictionFollowUpPeopleQuery;
use Domain\Student\Query\RestrictionFollowUpQuery;
use Domain\Student\Query\RestrictionHandoffQuery;
use Domain\Student\Query\RestrictionHandoffReceiptQuery;
use Domain\Student\Query\RestrictionHistoryQuery;
use Domain\Student\Query\RestrictionNoteReceiptQuery;
use Domain\Student\Query\RestrictionNotesQuery;
use Domain\Student\Query\RestrictionPlacementReceiptQuery;
use Domain\Student\Query\RestrictionQuery;
use Domain\Student\Query\RestrictionQueueQuery;
use Domain\Student\Query\RestrictionRoutingReceiptQuery;
use Domain\Student\Query\ReviewRestrictionHandoffQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisRestrictionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function create(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $placement = $this->placement($f);
        $this->commands->execute(new PlaceRestrictionCommand(
            ...$placement,
            note: $f->bodyText('note'),
            office: $f->optionalId('office_id'),
        ));

        return new JsonResponse(['id' => $placement['id']->value], 201);
    }

    public function placementReceipt(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $placement = $this->placement($f);
        $this->queries->execute(new RestrictionPlacementReceiptQuery(
            ...$placement,
            note: $f->bodyText('note'),
            office: $f->id('office_id'),
        ));

        return new JsonResponse(['id' => $placement['id']->value]);
    }

    /** @return array{id: EntityId, person: EntityId, code: string, severity: int, dates: DateRange, blocksStaff: bool} */
    private function placement(FormInput $f): array
    {
        return [
            'id' => $f->id('operation_id'),
            'person' => $f->id('person_id'),
            'code' => $f->text('code', 22),
            'severity' => $f->integer('severity', 0, 1000),
            'dates' => new DateRange($f->date('starts_on'), $f->optionalDate('ends_on')),
            'blocksStaff' => $f->requiredBoolean('blocks_staff'),
        ];
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RestrictionQuery(new EntityId($id))));
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PersonRestrictionsQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        )));
    }

    public function end(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->commands->execute(new EndRestrictionCommand(
            new EntityId($id),
            $f->date('ends_on'),
            $f->text('revision', 64),
            $operation,
            $f->bodyText('reason')
        ));

        return $this->saved($id, $operation, 'end');
    }

    public function notes(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RestrictionNotesQuery(
            new EntityId($id),
            FormInput::from($request)->optionalId('after')
        )));
    }

    public function appendNote(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->commands->execute(new AddRestrictionNoteCommand(new EntityId($id), $operation, $f->bodyText('note')));

        return $this->saved($id, $operation, 'note');
    }

    public function noteReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->queries->execute(new RestrictionNoteReceiptQuery(new EntityId($id), $operation, $f->bodyText('note')));

        return $this->saved($id, $operation, 'note');
    }

    public function endReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id('operation_id');
        $this->queries->execute(new RestrictionEndReceiptQuery(
            new EntityId($id),
            $f->date('ends_on'),
            $f->text('revision', 64),
            $operation,
            $f->bodyText('reason'),
        ));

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
        return new JsonResponse($this->queries->execute(new RestrictionHistoryQuery(
            new EntityId($id),
            $cursor === '' ? null : $cursor
        )));
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RestrictionQueueQuery(
            $f->search(),
            $f->optionalId('after'),
            $f->search('assignment', 16) ?: 'all',
            $f->boolean('due')
        )));
    }

    public function followUp(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RestrictionFollowUpQuery(new EntityId($id))));
    }

    public function followUpPeople(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RestrictionFollowUpPeopleQuery(
            new EntityId($id),
            $f->search(),
            $f->optionalId('after')
        )));
    }

    public function saveFollowUp(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new SaveRestrictionFollowUpCommand(
            new EntityId($id),
            $f->id('office_id'),
            $f->integer('work_revision'),
            $f->requiredNullableId('assigned_user_id'),
            $f->requiredNullableDate('follow_up_on')
        ));
        return new JsonResponse(['status' => 'saved']);
    }

    public function bind(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $office = $f->id('office_id');
        $operation = $f->id('operation_id');
        $this->commands->execute(new AssignRestrictionOfficeCommand(
            new EntityId($id),
            $office,
            $operation,
            $f->text('revision', 64),
            $f->bodyText('reason'),
        ));
        return $this->routingResult($id, $office, $operation);
    }

    public function routingReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $office = $f->id('office_id');
        $operation = $f->id('operation_id');
        $this->queries->execute(new RestrictionRoutingReceiptQuery(
            new EntityId($id),
            $office,
            $operation,
            $f->text('revision', 64),
            $f->bodyText('reason'),
        ));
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
        return new JsonResponse($this->queries->execute(new ReviewRestrictionHandoffQuery(
            new EntityId($id),
            $f->id('to_office_id'),
            $f->bodyText('reason')
        )));
    }

    public function findHandoff(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new RestrictionHandoffQuery(
            new EntityId($id),
            $input->id('operation_id'),
            $input->optionalBoolean('compare') ?? false,
        )));
    }

    public function handoffReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new RestrictionHandoffReceiptQuery(
            new EntityId($id),
            FormInput::from($request)->bodyText('review_token'),
        )));
    }

    public function confirmHandoff(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $token = $f->bodyText('review_token');
        $this->commands->execute(new ConfirmRestrictionHandoffCommand(
            new EntityId($id),
            $token,
            $f->requiredBoolean('acknowledge_access')
        ));
        return new JsonResponse(
            $this->queries->execute(new ConfirmedRestrictionHandoffQuery(new EntityId($id), $token)),
        );
    }
}
