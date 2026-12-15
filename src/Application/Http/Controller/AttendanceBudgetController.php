<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\AttendanceBudgetService;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class AttendanceBudgetController
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }
    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }
    public function index(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->index(
            $f->optionalId('account_id'),
            $f->optionalId('after'),
            choices: $f->boolean('choices')
        ));
    }
    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->index($f->id('account_id'), $f->optionalId('after'), 'owner'));
    }
    public function receipt(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return $this->json(['receipt' => $this->service->receipt(
            new EntityId($id),
            $input->optionalId('account_id'),
            $input->id('operation_id')
        )]);
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }
    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id), 'owner'));
    }
    public function terms(ServerRequest $request): ResponseInterface
    {
        return $this->json($this->service->terms(new FormInput($request->getQueryParams())->optionalId('after')));
    }
    public function needChoices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->needChoices(
            $f->id('account_id'),
            $f->text('kind', 12),
            $f->integer('year', 1900, 9998),
            $f->optionalId('after')
        ));
    }
    private function values(FormInput $f): array
    {
        $amounts = [];
        foreach ($f->items('costs', count(AttendanceCosts::COMPONENTS)) as $item) {
            $key = $item->text('component', 32);
            if (array_key_exists($key, $amounts)) {
                throw new \InvalidArgumentException();
            }
            $amounts[$key] = $item->integer('minor');
        }
        if ($f->optionalId('account_id') !== null) {
            return ['preset_id' => $f->id('preset_id')->value, 'costs' => $amounts,
                ...($f->boolean('need_removed') ? ['need_removed' => true] : []),
                ...($f->boolean('need_enabled') ? ['need_review' => [
                    'pursuit_id' => $f->id('pursuit_id')->value, 'source_id' => $f->id('source_id')->value,
                    'funding_program' => $f->text('funding_program', 24),
                    'assistance' => array_map(static fn(FormInput $a): array => [
                        'label' => $a->text('label', 120), 'minor' => $a->integer('minor', 0, 99999999),
                    ], $f->items('assistance', 40)),
                    'coa_reference' => $f->text('coa_reference', 100),
                    'assistance_reference' => $f->text('assistance_reference', 100),
                    'qualified' => $f->requiredBoolean('need_qualified'),
                ]] : []),
                'active' => $f->requiredBoolean('active'),
                    'adjustment_reference' => $f->optionalText('adjustment_reference', 100)];
        }
        return ['name' => $f->text('name', 120), 'year' => $f->integer('year'), 'term_id' => $f->id('term_id')->value,
            'currency' => $f->text('currency', 3), 'costs' => $amounts, 'active' => $f->requiredBoolean('active')];
    }
    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->review(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->optionalId('account_id'),
            $this->values($f),
            $f->bodyText('reason')
        ));
    }
    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->confirm(
            $f->id('id'),
            $f->integer('version'),
            $f->optionalId('account_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
