<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\QueryBus\QueryBus;
use Domain\Scheduling\Query\StudentTimetableQuery;
use Domain\Scheduling\Query\TimetableCalendarQuery;
use Domain\Scheduling\Query\TimetableContextQuery;
use Domain\Scheduling\Query\TimetableTermsQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PortalTimetableController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function context(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TimetableContextQuery()));
    }

    public function terms(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(
            new TimetableTermsQuery($form->search('search'), $form->optionalId('after')),
        ));
    }

    public function view(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new StudentTimetableQuery(
            $form->id('term_id'),
            $form->optionalText('date', 10),
            $form->optionalText('view', 5) ?? 'week',
        )));
    }

    public function export(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $revision = $form->text('revision', 64);
        return new JsonResponse(['revision' => $revision, 'calendar' => $this->queries->execute(
            new TimetableCalendarQuery(
                $form->id('term_id'),
                $revision,
                $form->optionalText('date', 10),
                $form->optionalText('view', 5) ?? 'week',
            ),
        )]);
    }
}
