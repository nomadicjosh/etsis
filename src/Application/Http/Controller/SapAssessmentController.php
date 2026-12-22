<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\RecordSapAssessmentCommand;
use Domain\Aid\Query\RecordedSapAssessmentQuery;
use Domain\Aid\Query\ReviewSapAssessmentQuery;
use Domain\Aid\Query\SapAssessmentChoicesQuery;
use Domain\Aid\Query\SapAssessmentQuery;
use Domain\Aid\Query\SapAssessmentsQuery;
use Domain\Aid\Query\SapCourseworkPreviewQuery;
use Domain\Aid\Query\SapLoadChoicesQuery;
use Domain\Aid\Query\SapPolicyMatchQuery;
use Domain\Aid\Query\SapPublicationReceiptQuery;
use Domain\Aid\Query\SapScheduleQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SapAssessmentController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function index(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new SapAssessmentsQuery($f->optionalId('student_id'), $f->optionalId('after')),
        ));
    }

    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new SapAssessmentsQuery($f->id('student_id'), $f->optionalId('after'), 'owner'),
        ));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new SapAssessmentQuery(new EntityId($id))));
    }

    public function ownerShow(string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new SapAssessmentQuery(new EntityId($id), 'owner')));
    }

    public function choices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new SapAssessmentChoicesQuery($f->text(
            'kind',
            12
        ), $f->optionalId('student_id'), $f->optionalId('after'))));
    }

    private function assessmentScope(FormInput $input): array
    {
        return [
            'student_id' => $input->id('student_id')->value,
            'pursuit_id' => $input->id('pursuit_id')->value,
            'term_id' => $input->id('term_id')->value,
        ];
    }

    public function coursework(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $result = $this->queries->execute(new SapCourseworkPreviewQuery($f->id('student_id'), [
            ...$this->selection($f), ...$this->academicYearReview($f),
            'pursuit_id' => $f->id('pursuit_id')->value,
            'term_id' => $f->id('term_id')->value,
            'policy_id' => $f->id('policy_id')->value,
            'policy_version' => $f->integer('policy_version'),
        ]));
        return $this->json(['scope' => $this->assessmentScope($f) + [
            'policy_id' => $f->id('policy_id')->value,
            'policy_version' => $f->integer('policy_version'),
        ]] + $result);
    }

    public function schedule(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new SapScheduleQuery($f->id('program_id'))));
    }

    public function publicationReceipt(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(
            new SapPublicationReceiptQuery(new EntityId($id), FormInput::from($request)->id('operation_id')),
        ));
    }

    public function policyMatch(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $result = $this->queries->execute(new SapPolicyMatchQuery(
            $f->id('student_id'),
            $f->id('pursuit_id'),
            $f->id('term_id'),
            $f->optionalId('load_id')
        ));
        $scope = $this->assessmentScope($f) + ['load_id' => $f->optionalId('load_id')?->value];
        return $this->json(['scope' => $scope] + $result);
    }

    public function loadChoices(ServerRequest $request): ResponseInterface
    {
        $f = new FormInput($request->getQueryParams());
        $result = $this->queries->execute(new SapLoadChoicesQuery(
            $f->id('student_id'),
            $f->id('pursuit_id'),
            $f->id('term_id'),
            $f->optionalId('after')
        ));
        $scope = $this->assessmentScope($f);
        return $this->json(['scope' => $scope] + $result);
    }

    private function values(FormInput $f): array
    {
        if ($f->optionalId('student_id') !== null) {
            return [...($f->optionalText('coursework_hash', 64) === null ? [] : [
                'coursework_hash' => $f->text('coursework_hash', 64),
                'source_qualified' => $f->requiredBoolean('source_qualified'),
            ]), ...$this->selection($f), ...$this->academicYearReview($f),
                'pursuit_id' => $f->id('pursuit_id')->value, 'term_id' => $f->id('term_id')->value,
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
        if ($f->optionalText('record_kind', 12) === 'schedule') {
            return ['record_kind' => 'schedule', 'program_id' => $f->id('program_id')->value,
                'name' => $f->text('name', 120), 'active' => $f->requiredBoolean('active'),
                'entries' => array_map(static fn(FormInput $e): array => [
                    ...($e->boolean('categories_enabled') ? ['categories' => [
                        'cohort_year_id' => $e->optionalId('cohort_year_id')?->value,
                        'load_code' => $e->optionalText('load_code', 32),
                    ]] : []),
                    'from' => $e->date('from')->format('Y-m-d'),
                    'through' => $e->requiredNullableDate('through')?->format('Y-m-d'),
                    'policy_id' => $e->id('policy_id')->value, 'policy_version' => $e->integer('policy_version', 1, 64),
                ], $f->items('entries', 20))];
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
        if ($f->boolean('progression_enabled')) {
            $outcomes['progression'] = ['basis' => $f->text('progression_basis', 20),
                'bands' => array_map(static fn(FormInput $b): array => [
                    'from_milli' => $b->integer('from_milli', 1, 10000000),
                    'minimum_gpa_milli' => $b->integer('minimum_gpa_milli', 0, 10000),
                    'pace_numerator' => $b->integer('pace_numerator', 1, 1000),
                    'pace_denominator' => $b->integer('pace_denominator', 1, 1000),
                ], $f->items('progression_bands', 20))];
        }
        if ($f->boolean('academic_years_enabled')) {
            $length = $f->text('program_years', 24);
            $outcomes['academic_years'] = ['program_length' => $length,
                'second_year' => $length === 'over_two' ? [
                    'basis' => $f->text('second_year_basis', 24),
                    'minimum_gpa_milli' => $f->integer('second_year_gpa_milli', 1, 10000),
                ] : null];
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

    private function selection(FormInput $f): array
    {
        return $f->optionalText('selection_mode', 12) === null ? [] : [
            'selection_mode' => $f->text('selection_mode', 12),
            'selection_hash' => $f->optionalText('selection_hash', 64),
            ...($f->text('selection_mode', 12) === 'automatic' && $f->optionalId('load_id') !== null ?
                ['load_id' => $f->id('load_id')->value] : []),
        ];
    }

    private function academicYearReview(FormInput $f): array
    {
        return !$f->boolean('academic_year_review_enabled') ? [] : ['academic_year_review' => [
            'stage' => $f->text('academic_year_stage', 32),
            'reference' => $f->text('academic_year_reference', 100),
            'calendar_reviewed' => $f->requiredBoolean('academic_year_confirmed'),
        ]];
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewSapAssessmentQuery(
            $f->optionalId('id'),
            $f->integer('version'),
            $f->optionalId('student_id'),
            $this->values($f),
            $f->bodyText('reason')
        )));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $values = [
            $f->id('id'),
            $f->integer('version'),
            $f->optionalId('student_id'),
            $this->values($f),
            $f->bodyText('reason'),
            $f->id('operation_id'),
            $f->text('review_token', 8192),
        ];
        $this->commands->execute(new RecordSapAssessmentCommand(...$values));
        return $this->json($this->queries->execute(new RecordedSapAssessmentQuery(...$values)));
    }
}
