<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\AcknowledgeBookingUpdateCommand;
use Domain\Scheduling\Query\BookingUpdateQuery;
use Domain\Scheduling\Query\BookingUpdatesQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PortalBookingUpdatesController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new BookingUpdatesQuery(
            unreadOnly: $f->boolean('unread_only', true),
            afterAt: $f->optionalText('after_at', 27),
            after: $f->optionalId('after_id'),
        )));
    }

    public function detail(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BookingUpdateQuery(new EntityId($id))));
    }

    public function read(ServerRequest $request, string $id): ResponseInterface
    {
        $booking = new EntityId($id);
        $version = FormInput::from($request)->integer('version');
        $this->commands->execute(new AcknowledgeBookingUpdateCommand(booking: $booking, noticeVersion: $version));
        return new JsonResponse(['status' => 'read', 'id' => $booking->value, 'version' => $version]);
    }
}
