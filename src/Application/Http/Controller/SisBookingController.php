<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\ApproveBookingCommand;
use Domain\Scheduling\Command\CancelBookingCommand;
use Domain\Scheduling\Command\CancelBookingOccurrenceCommand;
use Domain\Scheduling\Command\CategorizeBookingCommand;
use Domain\Scheduling\Command\ReplaceBookingOccurrenceCommand;
use Domain\Scheduling\Command\RequestBookingCommand;
use Domain\Scheduling\Command\RequestBookingSeriesCommand;
use Domain\Scheduling\Query\BookingPlanningQuery;
use Domain\Scheduling\Query\BookingQuery;
use Domain\Scheduling\Query\BookingReplacementReviewQuery;
use Domain\Scheduling\Query\BookingSectionContextQuery;
use Domain\Scheduling\Query\BookingSeriesReviewQuery;
use Domain\Scheduling\Query\BookingStateQuery;
use InvalidArgumentException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisBookingController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function planning(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingPlanningQuery()));
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new BookingSeriesReviewQuery(
            $f->requiredNullableId('room_id'),
            $f->text('title'),
            $this->pattern($request),
            $f->optionalId('category_id'),
            $f->optionalId('section_id')
        )));
    }
    public function requestSeries(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = $f->id('id');
        $this->commands->execute(new RequestBookingSeriesCommand(
            $id,
            $f->requiredNullableId('room_id'),
            $f->text('title'),
            $this->pattern($request),
            $f->text('revision', 64),
            $f->optionalId('category_id'),
            $f->optionalId('section_id')
        ));
        $booking = $this->state($id);
        return new JsonResponse(['id' => $booking['id'], 'status' => $booking['status']], 201);
    }

    /** The pattern's fields in the order a booking pattern takes them. */
    private function pattern(ServerRequest $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !is_array($body['pattern'] ?? null)) {
            throw new InvalidArgumentException('A booking pattern is required.');
        }
        $p = new FormInput($body['pattern']);
        return [
            $p->text('from', 10),
            $p->text('through', 10),
            $p->text('start_time', 5),
            $p->text('end_time', 5),
            $p->values('weekdays', 7),
            $p->integer('interval_weeks', 1, 12),
            $p->values('excluded_dates', 100),
            $p->requiredBoolean('overnight'),
            $p->text('timezone', 80),
        ];
    }

    public function request(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $slots = array_map(
            static fn (FormInput $s): array => [
                'starts_at' => $s->instant('starts_at'),
                'ends_at' => $s->instant('ends_at'),
            ],
            $f->items('slots', 366)
        );
        $id = EntityId::generate();
        $this->commands->execute(new RequestBookingCommand(
            $id,
            $f->requiredNullableId('room_id'),
            $f->text('title'),
            $slots,
            $f->optionalId('category_id'),
            $f->optionalId('section_id')
        ));
        $booking = $this->state($id);

        return new JsonResponse(['id' => $booking['id'], 'status' => $booking['status']], 201);
    }

    public function sectionContext(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingSectionContextQuery(new EntityId($id))));
    }

    public function categorize(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(
            new CategorizeBookingCommand(new EntityId($id), $f->optionalId('category_id'), $f->integer('version')),
        );
        return new JsonResponse(['id' => $id, 'version' => $this->state(new EntityId($id))['version']]);
    }

    public function approve(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new ApproveBookingCommand(new EntityId($id), FormInput::from($request)->integer('version')),
        );
        $booking = $this->state(new EntityId($id));

        return new JsonResponse(['id' => $booking['id'], 'status' => $booking['status']]);
    }

    public function cancel(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new CancelBookingCommand(new EntityId($id), FormInput::from($request)->integer('version')),
        );

        return new JsonResponse(['status' => 'cancelled']);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingQuery(new EntityId($id))));
    }

    public function cancelOccurrence(ServerRequest $request, string $id, string $occurrence): ResponseInterface
    {
        $this->commands->execute(new CancelBookingOccurrenceCommand(
            new EntityId($id),
            new EntityId($occurrence),
            FormInput::from($request)->integer('version')
        ));
        $booking = $this->state(new EntityId($id));
        return new JsonResponse(['id' => $id, 'status' => $booking['status'], 'version' => $booking['version']]);
    }

    public function reviewReplacement(ServerRequest $request, string $id, string $occurrence): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new BookingReplacementReviewQuery(
            new EntityId($id),
            new EntityId($occurrence),
            $f->requiredNullableId('room_id'),
            $f->instant('starts_at'),
            $f->instant('ends_at'),
            $f->integer('version')
        )));
    }

    public function replaceOccurrence(ServerRequest $request, string $id, string $occurrence): ResponseInterface
    {
        $f = FormInput::from($request);
        $replacement = $f->id('id');
        $this->commands->execute(new ReplaceBookingOccurrenceCommand(
            new EntityId($id),
            new EntityId($occurrence),
            $replacement,
            $f->requiredNullableId('room_id'),
            $f->instant('starts_at'),
            $f->instant('ends_at'),
            $f->integer('version'),
            $f->text('revision', 64)
        ));
        return new JsonResponse($this->state($replacement), 201);
    }

    /** @return array{id: string, status: string, version: int} */
    private function state(EntityId $id): array
    {
        return $this->queries->execute(new BookingStateQuery($id));
    }
}
