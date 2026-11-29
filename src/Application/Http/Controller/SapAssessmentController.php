<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Domain\Aid\Service\SapAssessmentService;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SapAssessmentController
{
    public function __construct(private SapAssessmentService $service)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function index(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->index($f->optionalId('student_id'), $f->optionalId('after')));
    }

    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->index($f->id('student_id'), $f->optionalId('after'), 'owner'));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id)));
    }

    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->service->show(new EntityId($id), 'owner'));
    }

    public function choices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->service->choices($f->text(
            'kind',
            12
        ), $f->optionalId('student_id'), $f->optionalId('after')));
    }

    public function coursework(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->courseworkPreview($f->id('student_id'), [
            'pursuit_id' => $f->id('pursuit_id')->value,
            'term_id' => $f->id('term_id')->value,
            'policy_id' => $f->id('policy_id')->value,
            'policy_version' => $f->integer('policy_version'),
        ]));
    }

    private function values(FormInput $f): array
    {
        if ($f->optionalId('student_id') !== null) {
            return [...($f->optionalText('coursework_hash', 64) === null ? [] : [
                'coursework_hash' => $f->text('coursework_hash', 64),
                'source_qualified' => $f->requiredBoolean('source_qualified'),
            ]), 'pursuit_id' => $f->id('pursuit_id')->value, 'term_id' => $f->id('term_id')->value,
                'voided' => $f->requiredBoolean('voided'),
                'policy_id' => $f->id('policy_id')->value, 'policy_version' => $f->integer('policy_version'),
                'attempted_milli' => $f->integer('attempted_milli'),
                     'completed_milli' => $f->integer('completed_milli'),

                'remaining_milli' => $f->integer('remaining_milli'),
                'gpa_milli' => $f->optionalInteger('gpa_milli'),
                     'evidence_reference' => $f->text(
                         'evidence_reference',
                         100
                     ),
                'complete_review' => $f->requiredBoolean('complete_review'),
                     'evaluated_on' => $f->text(
                         'evaluated_on',
                         10
                     )];
        }
        $outcomes = $f->boolean('outcomes_enabled') ? ['outcomes' => [
            'warnings_allowed' => $f->requiredBoolean('warnings_allowed'),
            'student_instructions' => $f->bodyText('student_instructions')]] : [];
        if ($outcomes !== [] && $f->boolean('appeals_configured')) {
            $outcomes['outcomes']['appeals'] = [
                'enabled' => $f->requiredBoolean('appeals_enabled'),
                'allow_plans' => $f->requiredBoolean('allow_plans'),
                'deadline_days' => $f->optionalInteger('appeal_days'),
            ];
        }
        if ($f->boolean('coursework_enabled')) {
            $outcomes['coursework'] = [
                'repeat_completed' => $f->text('repeat_completed', 20),
                'repeat_gpa' => $f->text('repeat_gpa', 20),
                'withdrawal_gpa' => $f->text('withdrawal_gpa', 20),
            ];
        }
        return $outcomes + ['name' => $f->text('name', 120), 'program_id' => $f->id('program_id')->value,
            'level' => $f->text('level', 16), 'unit' => $f->text('unit', 8),
            'program_length_milli' => $f->integer('program_length_milli'),
                 'minimum_gpa_milli' => $f->integer('minimum_gpa_milli'),

            'pace_numerator' => $f->integer('pace_numerator'), 'pace_denominator' => $f->integer('pace_denominator'),
            'maximum_numerator' => $f->integer('maximum_numerator'),
                 'maximum_denominator' => $f->integer('maximum_denominator'),

            'frequency' => $f->text('frequency', 16), 'policy_reference' => $f->text('policy_reference', 100),
            'active' => $f->requiredBoolean('active')];
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->service->review(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->optionalId('student_id'),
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
            $f->optionalId('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192)
        ));
    }
}
