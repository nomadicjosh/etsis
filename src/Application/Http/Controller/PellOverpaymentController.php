<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\PellOverpaymentService;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellOverpaymentNotices;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class PellOverpaymentController
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function record(ServerRequest $request, string $mode): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->show(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $mode,
            $f->optionalInteger('version')
        ));
    }

    public function show(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, 'staff');
    }

    public function ownerShow(ServerRequest $request): ResponseInterface
    {
        return $this->record($request, 'owner');
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->context($f->id('student_id'), $f->integer('year', 2000, 2200)));
    }

    private function input(FormInput $f): array
    {
        $kind = $f->text('kind', 20);
        if (in_array($kind, PellOverpaymentNotices::KINDS, true)) {
            $input = [];
            foreach (PellOverpaymentNotices::fields($kind) as $key) {
                $input[$key] = match ($key) {
                    'qualified', 'content_qualified', 'information_qualified' => $f->requiredBoolean($key),
                    'id', 'notice_id', 'objection_id' => $f->id($key)->value,
                    default => $f->text($key, 200),
                };
            }
            return $input;
        }
        if ($kind === 'withdraw') {
            return ['kind' => $kind, 'qualified' => $f->requiredBoolean('qualified')];
        }
        $input = ['kind' => $kind, 'reference' => $f->text('reference', 200)];
        foreach (array_diff(PellOverpaymentRules::INPUTS, ['reference']) as $flag) {
            $input[$flag] = $f->requiredBoolean($flag);
        }
        return $input;
    }

    public function procedureContext(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->procedureContext($f->id('student_id'), $f->integer('year', 2000, 2200)));
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->review(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 0, 64),
            $this->input($f),
            $f->bodyText('reason')
        ));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->confirm(
            $f->id('student_id'),
            $f->integer('year', 2000, 2200),
            $f->integer('version', 0, 64),
            $this->input($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 50000)
        ));
    }
}
