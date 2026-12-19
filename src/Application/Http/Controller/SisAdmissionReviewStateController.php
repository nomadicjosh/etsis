<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ChangeAdmissionReviewStateCommand;
use Domain\Admissions\Query\AdmissionReviewStateReceiptQuery;
use Domain\Admissions\Query\AdmissionReviewStateReviewQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisAdmissionReviewStateController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $form = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AdmissionReviewStateReviewQuery(
            new EntityId($id),
            $form->requiredBoolean('withdraw'),
            $form->bodyText('reason'),
        )));
    }

    public function commit(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', 100000);
        $this->commands->execute(new ChangeAdmissionReviewStateCommand($application, $token));
        return new JsonResponse($this->queries->execute(new AdmissionReviewStateReceiptQuery($application, $token)));
    }
}
