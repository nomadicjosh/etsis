<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\ChangeTaxFormRequestCommand;
use Domain\Finance\Query\TaxFormRequestReceiptQuery;
use Domain\Finance\Query\TaxFormRequestReviewQuery;
use Domain\Finance\Query\TaxFormRequestsQuery;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TaxFormRequestController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function history(ServerRequest $request, string $student): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(
            new TaxFormRequestsQuery(new EntityId($student), $query->optionalId('after')),
        ));
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new TaxFormRequestsQuery(null, $query->optionalId('after'))));
    }

    public function review(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TaxFormRequestReviewQuery(new EntityId($id))));
    }

    public function ownerReceipt(ServerRequest $request, string $student): ResponseInterface
    {
        return $this->receipt($request, new EntityId($student));
    }

    public function officeReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->receipt($request, null);
    }

    private function receipt(ServerRequest $request, ?EntityId $student): ResponseInterface
    {
        $id = FormInput::from($request)->id('id');
        return new JsonResponse([
            'channel' => $student === null ? 'staff' : 'owner',
            'id' => $id->value,
            'receipt' => $this->queries->execute(new TaxFormRequestReceiptQuery($id, $student)),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function submit(ServerRequest $request, string $student): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->change($input, new EntityId($student), $input->id('id'), false);
    }

    public function resolve(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->change($input, $input->id('student_id'), new EntityId($id), true);
    }

    /** Record the change, then read it back: owners see their request, staff the outcome they recorded. */
    private function change(FormInput $input, EntityId $student, EntityId $id, bool $staff): ResponseInterface
    {
        $this->commands->execute(new ChangeTaxFormRequestCommand(
            $student,
            $id,
            $input->integer('year', 1000, 9999),
            $input->text('kind', 10),
            $input->text('action', 12),
            $staff,
        ));
        return new JsonResponse(
            $this->queries->execute(new TaxFormRequestReceiptQuery($id, $staff ? null : $student))
                ?? throw new RecordNotFoundException(),
        );
    }
}
