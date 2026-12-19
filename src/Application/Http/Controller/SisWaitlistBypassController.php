<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\View\ActorNames;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Registration\Command\BypassWaitlistCommand;
use Domain\Registration\Query\WaitlistBypassConfirmationQuery;
use Domain\Registration\Query\WaitlistBypassHistoryQuery;
use Domain\Registration\Query\WaitlistBypassReceiptQuery;
use Domain\Registration\Query\WaitlistBypassReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisWaitlistBypassController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private ActorNames $names,
    ) {
    }

    public function history(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $history = $this->queries->execute(new WaitlistBypassHistoryQuery(
            new EntityId($id),
            $f->optionalInteger('before'),
            $f->optionalInteger('through'),
        ));
        if (is_array($history['items'] ?? null)) {
            $history['items'] = $this->names->attach($history['items']);
        }
        return new JsonResponse($history);
    }

    public function receipt(string $section, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new WaitlistBypassReceiptQuery(new EntityId($section), new EntityId($operation)),
        ));
    }

    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new WaitlistBypassReviewQuery(
            $f->id('student_id'),
            new EntityId($id),
            $f->id('entry_id'),
            $f->bodyText('reason'),
        )));
    }

    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $arguments = [
            new EntityId($id),
            $f->id('student_id'),
            $f->id('person_id'),
            $f->id('entry_id'),
            $f->id('operation_id'),
            $f->integer('version'),
            $f->text('assessment_revision', 64),
            $f->bodyText('reason'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new BypassWaitlistCommand(...$arguments));
        return new JsonResponse($this->queries->execute(new WaitlistBypassConfirmationQuery(...$arguments)));
    }
}
