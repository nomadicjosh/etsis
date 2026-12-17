<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Finance\Service\TaxFormRequestService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class TaxFormRequestController
{
    public function __construct(private TaxFormRequestService $requests)
    {
    }

    public function history(ServerRequest $request, string $student): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->requests->page(new EntityId($student), $query->optionalId('after')));
    }

    public function queue(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->requests->page(null, $query->optionalId('after')));
    }

    public function review(string $id): ResponseInterface
    {
        return new JsonResponse($this->requests->review(new EntityId($id)));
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
            'receipt' => $this->requests->receipt($id, $student),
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

    private function change(FormInput $input, EntityId $student, EntityId $id, bool $staff): ResponseInterface
    {
        return new JsonResponse($this->requests->change(
            $student,
            $id,
            $input->integer('year', 1000, 9999),
            $input->text('kind', 10),
            $input->text('action', 12),
            $staff,
        ));
    }
}
