<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\BookingOccurrence;
use Domain\Scheduling\Service\BookingService;

final readonly class BookingQueryHandler implements QueryHandler
{
    public function __construct(private BookingService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingQuery|Query $query): array
    {
        /** @var BookingQuery $query */
        $q = $query;
        $context = $this->service->view($q->id);
        $booking = $context['booking'];
        return ['id' => $booking->id->value, 'room_id' => $booking->roomId?->value,
            'title' => $booking->title, 'status' => $booking->status, 'version' => $booking->version,
            'category_id' => $booking->categoryId?->value, 'category' => $context['category'],
            'section' => $context['section'],
            'source_booking_id' => $context['source_booking_id'],
            'occurrences' => array_map(static fn (BookingOccurrence $s): array => [
                'id' => $s->id->value, 'starts_at' => $s->time->startsAt->format(DATE_ATOM),
                'ends_at' => $s->time->endsAt->format(DATE_ATOM),
                'status' => $booking->status === 'cancelled' || $s->cancelledAt !== null
                    ? 'cancelled' : $booking->status,
                'cancelled_at' => $s->cancelledAt?->format(DATE_ATOM),
                'replacement_booking_id' => $context['replacements'][$s->id->value] ?? null,
            ], $booking->occurrences)];
    }
}
