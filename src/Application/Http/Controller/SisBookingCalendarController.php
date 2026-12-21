<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Query\BookingCalendarContextQuery;
use Domain\Scheduling\Query\BookingCalendarQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisBookingCalendarController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function context(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingCalendarContextQuery()));
    }

    public function timetable(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new BookingCalendarQuery(
            $f->optionalText('date', 10),
            $f->optionalId('building_id'),
            $f->search('search'),
            $f->optionalText('view', 5) ?? 'week',
            $f->optionalId('category_id'),
            $f->optionalText('location', 6) ?? 'all'
        )));
    }
}
