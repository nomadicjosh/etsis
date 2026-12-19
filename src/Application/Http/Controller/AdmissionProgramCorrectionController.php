<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\CorrectAdmissionProgramCommand;
use Domain\Admissions\Query\AdmissionProgramChoicesQuery;
use Domain\Admissions\Query\AdmissionProgramCorrectionReceiptQuery;
use Domain\Admissions\Query\AdmissionProgramCorrectionReviewQuery;
use Domain\Admissions\Query\AdmissionProgramQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionProgramCorrectionController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionProgramQuery(new EntityId($id))));
    }

    public function choices(ServerRequest $request, string $id): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new AdmissionProgramChoicesQuery(
            new EntityId($id),
            $f->search('search', 80),
            $f->optionalId('after'),
        )));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionProgramCorrectionReviewQuery(
            new EntityId($id),
            $f->id('target_program'),
            $f->bodyText('reason'),
        )));
    }

    public function commit(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', 100000);
        $this->commands->execute(new CorrectAdmissionProgramCommand($application, $token));
        return new JsonResponse(
            $this->queries->execute(new AdmissionProgramCorrectionReceiptQuery($application, $token)),
        );
    }
}
