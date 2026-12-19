<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ConfirmAdmissionDocumentHoldCommand;
use Domain\Admissions\Query\AdmissionDocumentHoldConfirmationQuery;
use Domain\Admissions\Query\AdmissionDocumentHoldReceiptQuery;
use Domain\Admissions\Query\AdmissionDocumentHoldReviewQuery;
use Domain\Admissions\Query\AdmissionDocumentHoldsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionDocumentHoldController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function history(#[\SensitiveParameter] ServerRequest $request, string $application): ResponseInterface
    {
        $before = new FormInput($request->getQueryParams())->optionalId('before');
        return new JsonResponse($this->queries->execute(new AdmissionDocumentHoldsQuery(
            new EntityId($application),
            $before,
        )));
    }

    public function receipt(ServerRequest $request, string $application): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionDocumentHoldReceiptQuery(
            new EntityId($application),
            $input->id('operation_id'),
            $input->boolean('compare'),
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $application): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionDocumentHoldReviewQuery(
            new EntityId($application),
            $f->text('scope', 6),
            $f->text('action', 7),
            $f->text('revision', 64),
            $f->text('reason', 1000),
        )));
    }

    public function confirm(#[\SensitiveParameter] ServerRequest $request, string $application): ResponseInterface
    {
        $f = FormInput::from($request);
        $decision = [
            new EntityId($application),
            $f->id('operation_id'),
            $f->text('scope', 6),
            $f->text('action', 7),
            $f->text('revision', 64),
            $f->text('reason', 1000),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmAdmissionDocumentHoldCommand(...$decision));
        return new JsonResponse($this->queries->execute(new AdmissionDocumentHoldConfirmationQuery(...$decision)));
    }
}
