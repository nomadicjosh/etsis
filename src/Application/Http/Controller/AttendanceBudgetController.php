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
