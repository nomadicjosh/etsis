<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ApproveAdmissionEntryTermCommand;
use Domain\Admissions\Query\AdmissionEntryTermChoicesQuery;
use Domain\Admissions\Query\AdmissionEntryTermConfirmationQuery;
use Domain\Admissions\Query\AdmissionEntryTermQuery;
use Domain\Admissions\Query\AdmissionEntryTermReviewQuery;
use Domain\Admissions\ValueObject\AdmissionReviewTokenLimits;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionDeferralController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionEntryTermQuery(new EntityId($id))));
    }

    public function choices(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new AdmissionEntryTermChoicesQuery(
            new EntityId($id),
            $f->search('search', 80),
            $f->optionalId('after'),
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionEntryTermReviewQuery(
            new EntityId($id),
            $f->id('target_term'),
            $f->text('kind', 10),
            $f->bodyText('reason'),
        )));
    }

    /** Records the reviewed approval, then reads back the confirmation that the same review token names. */
    public function commit(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', AdmissionReviewTokenLimits::ENTRY_TERM);
        $this->commands->execute(new ApproveAdmissionEntryTermCommand($application, $token));
        return new JsonResponse($this->queries->execute(new AdmissionEntryTermConfirmationQuery($application, $token)));
    }
}
