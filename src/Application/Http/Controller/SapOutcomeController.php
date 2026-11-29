<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\SapOutcomeService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SapOutcomeController
{
    public function __construct(private SapOutcomeService $service)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    private function listing(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->index($f->id('student_id'), $f->optionalId('after'), $mode));
    }
    public function index(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'staff');
    }
    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'owner');
    }
    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }
    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id), 'owner'));
    }
    private function values(FormInput $f): array
    {
        $kind = $f->text('kind', 20);
        if ($kind === 'decision') {
            return [
                'kind' => $kind,
                'assessment_id' => $f->id('assessment_id')->value,
                'period_id' => $f->id('period_id')->value,
                'warning' => $f->requiredBoolean('warning'),
                'prior_status' => $f->optionalText('prior_status', 20),
                'prior_reference' => $f->optionalText('prior_reference', 100),
                'periods_reviewed' => $f->requiredBoolean('periods_reviewed'),
                'occurred_on' => $f->text('occurred_on', 10),
            ];
        }
        $input = ['kind' => $kind, 'notice_id' => $f->id('notice_id')->value];
        if ($kind !== 'acknowledgment') {
            $input['occurred_on'] = $f->text('occurred_on', 10);
        }
        if ($kind === 'delivery') {
            $input += [
                'channel' => $f->text('channel', 20),
                'reference' => $f->text('reference', 100),
                'matches_notice' => $f->requiredBoolean('matches_notice'),
            ];
        }
        if ($kind === 'delivery_voided') {
            $input['receipt_version'] = $f->integer('receipt_version', 1, 128);
        }
        return $input;
    }
    private function reviewed(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->review(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->id('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $mode
        ));
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        return $this->reviewed($request, 'staff');
    }
    public function ownerReview(ServerRequest $request): ResponseInterface
    {
        return $this->reviewed($request, 'owner');
    }
    private function confirmed(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->confirm(
            $f->id('id'),
            $f->integer('version'),
            $f->id('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
            $mode
        ));
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'staff');
    }
    public function ownerConfirm(ServerRequest $request): ResponseInterface
    {
        return $this->confirmed($request, 'owner');
    }
}
