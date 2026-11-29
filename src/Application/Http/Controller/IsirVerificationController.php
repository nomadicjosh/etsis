<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\IsirVerificationService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class IsirVerificationController
{
    public function __construct(private IsirVerificationService $service)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }
    private function values(FormInput $f, string $action): array
    {
        return match ($action) {
            'verification_request' => ['request_id' => $f->optionalId('request_id')?->value,
                'identity_requested' => $f->requiredBoolean('identity_requested'),
                'requested_on' => $f->date('requested_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100)],
            'verification_void' => ['request_id' => $f->id('request_id')->value,
                'voided_on' => $f->date('voided_on')->format('Y-m-d')],
            'verification_result' => ['reviewed_on' => $f->date('reviewed_on')->format('Y-m-d'),
                'reference' => $f->text('reference', 100),
                'financial_complete' => $f->requiredBoolean('financial_complete'),
                'existing_evidence' => $f->requiredBoolean('existing_evidence'),
                'identity_code' => $f->optionalInteger('identity_code'),
                'aware_on' => $f->optionalDate('aware_on')?->format('Y-m-d')],
            'verification_report' => ['result_id' => $f->id('result_id')->value,
                'reported_on' => $f->date('reported_on')->format('Y-m-d'), 'reference' => $f->text('reference', 100)],
            default => throw new \InvalidArgumentException(),
        };
    }
    public function review(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $action = $f->text('action', 32);
        return $this->json($this->service->review(
            new EntityId($id),
            $f->integer('version'),
            $action,
            $this->values($f, $action),
            $f->bodyText('reason'),
            $f->boolean('confirmed')
        ));
    }
    public function confirm(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $action = $f->text('action', 32);
        return $this->json($this->service->confirm(
            new EntityId($id),
            $f->integer('version'),
            $action,
            $this->values($f, $action),
            $f->bodyText('reason'),
            $f->boolean('confirmed'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
