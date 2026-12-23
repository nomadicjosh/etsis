<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Service\PublicEventFeedSettings;
use Application\View\CampusRenderer;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Command\PublishPublicEventCommand;
use Domain\Scheduling\Command\WithdrawPublicEventCommand;
use Domain\Scheduling\Query\PublicEventAnnouncementQuery;
use Domain\Scheduling\Query\PublicEventCalendarQuery;
use Domain\Scheduling\Query\PublicEventContextQuery;
use Domain\Scheduling\Query\PublicEventSetupQuery;
use Domain\Scheduling\Query\PublishedPublicEventQuery;
use Domain\Scheduling\Query\ReviewPublicEventQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use Qubus\View\Native\NativeLoader;

final readonly class CampusEventController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CampusRenderer $renderer,
        private PublicEventFeedSettings $feed,
    ) {
    }

    public function page(ServerRequest $request): ResponseInterface
    {
        return $this->renderer->render('events', 'Find your place on campus', $this->calendarData($request));
    }

    public function calendar(ServerRequest $request): ResponseInterface
    {
        $loader = new NativeLoader(['framework' => dirname(__DIR__, 4) . '/resources/views']);
        return new JsonResponse(['html' => $loader->render(
            'framework::frontend/portal/components/event-calendar',
            $this->calendarData($request)
        )]);
    }

    /** @return array<string,mixed> */
    private function calendarData(ServerRequest $request): array
    {
        $f = new FormInput($request->getQueryParams());
        $search = $f->search('search', 80);
        return ['publicEventFeedUrl' => $this->feed->visibleUrl(), 'calendar' => $this->queries->execute(
            new PublicEventCalendarQuery(
                $f->optionalText('date', 10),
                $f->optionalText('view', 10) ?? 'month',
                $search
            )
        ), 'search' => $search,
            'calendarDate' => $f->optionalText('date', 10)
                ?? $this->queries->execute(new PublicEventContextQuery())['today'],
            'selectedDay' => $f->optionalText('day', 10),
            'dailyPage' => isset($request->getQueryParams()['page']) ? $f->integer('page', 0, 24) : 0];
    }

    public function setup(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PublicEventSetupQuery(new EntityId($id))));
    }

    public function announcement(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new PublicEventAnnouncementQuery(new EntityId($id))));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new ReviewPublicEventQuery(
            new EntityId($id),
            $f->text('title'),
            $f->bodyText('description')
        )));
    }

    public function publish(ServerRequest $request, string $id): ResponseInterface
    {
        $booking = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', 262144);
        $this->commands->execute(new PublishPublicEventCommand($booking, $token));
        return new JsonResponse($this->queries->execute(new PublishedPublicEventQuery($booking, $token)));
    }

    public function withdraw(ServerRequest $request, string $id): ResponseInterface
    {
        $this->commands->execute(
            new WithdrawPublicEventCommand(new EntityId($id), FormInput::from($request)->integer('version', 1))
        );
        return new JsonResponse(['status' => 'withdrawn']);
    }
}
