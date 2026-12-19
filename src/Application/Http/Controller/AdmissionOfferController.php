<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ConfirmAdmissionOfferCommand;
use Domain\Admissions\Query\AdmissionOfferConfirmationQuery;
use Domain\Admissions\Query\AdmissionOfferQuery;
use Domain\Admissions\Query\AdmissionOfferReceiptQuery;
use Domain\Admissions\Query\AdmissionOfferReviewQuery;
use Domain\Admissions\ValueObject\AdmissionReviewTokenLimits;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionOfferController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function receipt(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        return $this->readReceipt($request, $id, $operation, false);
    }

    public function myReceipt(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        return $this->readReceipt($request, $id, $operation, true);
    }

    public function current(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionOfferQuery(new EntityId($id), false)));
    }

    public function mine(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionOfferQuery(new EntityId($id), true)));
    }

    public function review(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->preview($request, $id, false);
    }

    public function reviewMine(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->preview($request, $id, true);
    }

    public function commit(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->confirm($request, $id, false);
    }

    public function commitMine(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->confirm($request, $id, true);
    }

    private function readReceipt(ServerRequest $request, string $id, string $operation, bool $mine): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionOfferReceiptQuery(
            new EntityId($id),
            new EntityId($operation),
            $mine,
            ($request->getQueryParams()['compare'] ?? null) === '1',
        )));
    }

    private function preview(#[\SensitiveParameter] ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $input = $request->getParsedBody();
        if (!is_array($input)) {
            throw new \InvalidArgumentException('A parsed offer form is required.');
        }
        return new JsonResponse(
            $this->queries->execute(new AdmissionOfferReviewQuery(new EntityId($id), $input, $mine)),
        );
    }

    /** Records the reviewed action, then reads back the confirmation that the same review token names. */
    private function confirm(#[\SensitiveParameter] ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', AdmissionReviewTokenLimits::OFFER);
        $this->commands->execute(new ConfirmAdmissionOfferCommand($application, $token, $mine));
        return new JsonResponse(
            $this->queries->execute(new AdmissionOfferConfirmationQuery($application, $token, $mine)),
        );
    }
}
