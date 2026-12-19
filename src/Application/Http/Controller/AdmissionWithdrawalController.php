<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Admissions\Command\ConfirmAdmissionWithdrawalCommand;
use Domain\Admissions\Query\AdmissionWithdrawalConfirmationQuery;
use Domain\Admissions\Query\AdmissionWithdrawalQueueQuery;
use Domain\Admissions\Query\AdmissionWithdrawalReceiptQuery;
use Domain\Admissions\Query\AdmissionWithdrawalReviewQuery;
use Domain\Admissions\Query\AdmissionWithdrawalsQuery;
use Domain\Admissions\ValueObject\AdmissionReviewTokenLimits;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AdmissionWithdrawalController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function receipt(ServerRequest $request, string $id, string $requestId, string $operation): ResponseInterface
    {
        return $this->readReceipt($request, $id, $requestId, $operation, false);
    }

    public function myReceipt(
        ServerRequest $request,
        string $id,
        string $requestId,
        string $operation,
    ): ResponseInterface {
        return $this->readReceipt($request, $id, $requestId, $operation, true);
    }

    public function current(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->requests($request, $id, false);
    }

    public function mine(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->requests($request, $id, true);
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new AdmissionWithdrawalQueueQuery(new FormInput($request->getQueryParams())->optionalId('after')),
        ));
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

    private function readReceipt(
        ServerRequest $request,
        string $id,
        string $requestId,
        string $operation,
        bool $mine,
    ): ResponseInterface {
        return new JsonResponse($this->queries->execute(new AdmissionWithdrawalReceiptQuery(
            new EntityId($id),
            new EntityId($requestId),
            new EntityId($operation),
            $mine,
            ($request->getQueryParams()['compare'] ?? null) === '1',
        )));
    }

    private function requests(ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new AdmissionWithdrawalsQuery(
            new EntityId($id),
            $mine,
            new FormInput($request->getQueryParams())->optionalId('after'),
        )));
    }

    private function preview(#[\SensitiveParameter] ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $f = FormInput::from($request);
        $reason = $request->getParsedBody()['reason'] ?? '';
        if (!is_string($reason)) {
            throw new \InvalidArgumentException('Enter a withdrawal reason or response.');
        }
        return new JsonResponse($this->queries->execute(new AdmissionWithdrawalReviewQuery(
            new EntityId($id),
            $f->text('action', 10),
            $f->optionalId('request_id'),
            $reason,
            $mine,
        )));
    }

    /** Records the reviewed action, then reads back the result that the same review token names. */
    private function confirm(#[\SensitiveParameter] ServerRequest $request, string $id, bool $mine): ResponseInterface
    {
        $application = new EntityId($id);
        $token = FormInput::from($request)->text('review_token', AdmissionReviewTokenLimits::WITHDRAWAL);
        $this->commands->execute(new ConfirmAdmissionWithdrawalCommand($application, $token, $mine));
        return new JsonResponse(
            $this->queries->execute(new AdmissionWithdrawalConfirmationQuery($application, $token, $mine)),
        );
    }
}
