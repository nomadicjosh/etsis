<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Aid\Command\ConfirmEligibilityCommand;
use Domain\Aid\Command\ConfirmEligibilityYearCommand;
use Domain\Aid\Query\ConfirmedEligibilityQuery;
use Domain\Aid\Query\ConfirmedEligibilityYearQuery;
use Domain\Aid\Query\EligibilityChoicesQuery;
use Domain\Aid\Query\EligibilityContextQuery;
use Domain\Aid\Query\EligibilityPaymentContextQuery;
use Domain\Aid\Query\EligibilityReviewQuery;
use Domain\Aid\Query\EligibilityReviewsQuery;
use Domain\Aid\Query\EligibilitySchoolContextQuery;
use Domain\Aid\Query\EligibilityYearWorklistQuery;
use Domain\Aid\Query\ReviewEligibilityQuery;
use Domain\Aid\Query\ReviewEligibilityYearQuery;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellReview;
use Domain\Aid\ValueObject\PellPaymentLimits;
use Domain\Aid\ValueObject\PellPaymentReconciliation;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Aid\ValueObject\PellCosts;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class EligibilityController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    private function json(array $data): ResponseInterface
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function listing(ServerRequest $request, string $mode): ResponseInterface
    {
        $fields = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(
            new EligibilityReviewsQuery($fields->id('student_id'), $fields->optionalId('after'), $mode)
        ));
    }

    public function index(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'staff');
    }

    public function ownerIndex(ServerRequest $request): ResponseInterface
    {
        return $this->listing($request, 'owner');
    }

    private function record(ServerRequest $request, string $id, string $mode): ResponseInterface
    {
        $fields = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new EligibilityReviewQuery(
            new EntityId($id),
            $mode,
            $fields->optionalInteger('version'),
            $fields->has('before') ? $fields->integer('before', 1, 65) : 65
        )));
    }

    public function show(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->record($request, $id, 'staff');
    }

    public function ownerShow(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->record($request, $id, 'owner');
    }

    public function paymentContext(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new EligibilityPaymentContextQuery(new EntityId($id))));
    }

    public function schoolContext(ServerRequest $request, string $id): ResponseInterface
    {
        return $this->json($this->queries->execute(new EligibilitySchoolContextQuery(new EntityId($id))));
    }

    public function choices(ServerRequest $request): ResponseInterface
    {
        $fields = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new EligibilityChoicesQuery(
            $fields->id('student_id'),
            $fields->text('kind', 20),
            $fields->integer('year', 2000, 2200),
            $fields->optionalId('after')
        )));
    }

    public function context(ServerRequest $request): ResponseInterface
    {
        $fields = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new EligibilityContextQuery(
            $fields->id('student_id'),
            $fields->integer('year', 2000, 2200),
            $fields->id('pursuit_id'),
            $fields->id('period_id'),
            $fields->id('source_id')
        )));
    }

    private function paymentValues(FormInput $fields): ?array
    {
        if (!$fields->requiredBoolean('include_pell_payment')) {
            return null;
        }
        $scope = $fields->text('pell_payment_scope', 40);
        $linked = $scope === PellPriorTerms::SCOPE;
        $prior = null;
        if ($linked) {
            $prior = [];
            foreach ($fields->requiredValues('pell_payment_prior_reviews', 2) as $raw) {
                if (!is_array($raw)) {
                    throw new \InvalidArgumentException();
                }
                $row = new FormInput($raw);
                $prior[] = ['id' => $row->id('id')->value, 'version' => $row->integer('version', 1, 64),
                    'paid_minor' => $row->integer('paid_minor', 0, 99999999),
                    'reference' => $row->text('reference', 200)];
            }
        }
        return ['scope' => $scope,
            'annual_limit_percent' => $fields->integer('pell_payment_annual_limit', 100, 150),
            'annual_used_units' => PellPaymentLimits::percentage($fields->text('pell_payment_annual_used', 11)),
            'year_round_qualified' => $fields->requiredBoolean('pell_payment_year_round_qualified'),
            'rounding' => $fields->text('pell_payment_rounding', 20),
            'previous_periods' => $linked ? null : $fields->integer('pell_payment_previous_periods', 0, 2),
            'previous_paid_minor' => $linked ? null : $fields->integer('pell_payment_previous_paid', 0, 99999999),
            'current_paid_minor' => $fields->integer('pell_payment_current_paid', 0, 99999999),
            'reference' => $fields->text('pell_payment_reference', 200),
            'policy_reference' => $fields->text('pell_payment_policy_reference', 200),
            'qualified' => $fields->requiredBoolean('pell_payment_qualified'), 'prior_reviews' => $prior];
    }

    private function values(FormInput $fields): array
    {
        $kind = $fields->text('kind', 20);
        if ($kind === 'review_pell_error') {
            if (!$fields->has('completed_on') || !$fields->has('completion_reference')) {
                throw new \InvalidArgumentException();
            }
            return ['kind' => $kind, 'discovered_on' => $fields->text('discovered_on', 10),
                'reference' => $fields->text('reference', 200),
                'error_qualified' => $fields->requiredBoolean('error_qualified'),
                'qualified' => $fields->requiredBoolean('qualified'),
                'completed' => $fields->requiredBoolean('completed'),
                'completed_on' => $fields->optionalText('completed_on', 10),
                'completion_reference' => $fields->optionalText('completion_reference', 200),
                'completion_qualified' => $fields->requiredBoolean('completion_qualified')];
        }
        if ($kind === 'withdraw_pell_error') {
            return ['kind' => $kind, 'qualified' => $fields->requiredBoolean('qualified')];
        }
        if ($kind === 'reconcile_pell') {
            $entries = [];
            foreach ($fields->requiredValues('entries', 20) as $raw) {
                if (!is_array($raw)) {
                    throw new \InvalidArgumentException();
                }
                LedgerSchema::keys($raw, PellPaymentReconciliation::ENTRY);
                $row = new FormInput($raw);
                $entries[] = ['id' => $row->id('id')->value, 'kind' => $row->text('kind', 10),
                    'parent_id' => $row->requiredNullableId('parent_id')?->value,
                    'occurred_on' => $row->text('occurred_on', 10),
                    'amount_minor' => $row->integer('amount_minor', 1, 99999999),
                    'source_reference' => $row->text('source_reference', 200),
                    'evidence_reference' => $row->text('evidence_reference', 200),
                    'cod_reference' => $row->text('cod_reference', 200),
                    'voided' => $row->requiredBoolean('voided'),
                    'void_reason' => $row->optionalText('void_reason', 200),
                    'replaces_id' => $row->requiredNullableId('replaces_id')?->value];
            }
            if (!$fields->has('pending_reference')) {
                throw new \InvalidArgumentException();
            }
            return ['kind' => $kind, 'entries' => $entries,
                'pending' => $fields->requiredBoolean('pending'),
                'pending_reference' => $fields->optionalText('pending_reference', 200),
                'reference' => $fields->text('reference', 200), 'qualified' => $fields->requiredBoolean('qualified')];
        }
        if ($kind === 'recalculate_pell') {
            return ['kind' => $kind, 'source_id' => $fields->id('source_id')->value,
                'qualified' => $fields->requiredBoolean('qualified')];
        }
        if ($kind === 'void') {
            return ['kind' => $kind, 'owner_message' => $fields->bodyText('owner_message')];
        }
        $findings = [];
        foreach (EligibilityRules::CHECKS as $code) {
            $findings[$code] = [
                'status' => $fields->text($code . '_status', 30),
                'reviewed_on' => $fields->optionalText($code . '_date', 10),
                'reference' => $fields->optionalText($code . '_reference', 200),
            ];
        }
        $pell = null;
        if ($fields->requiredBoolean('include_pell')) {
            $pellFindings = [];
            foreach (PellReview::CHECKS as $code) {
                $pellFindings[$code] = [
                    'status' => $fields->text($code . '_status', 30),
                    'reviewed_on' => $fields->optionalText($code . '_date', 10),
                    'reference' => $fields->optionalText($code . '_reference', 200),
                ];
            }
            $percentage = $fields->optionalText('pell_leu', 8);
            $pell = ['findings' => $pellFindings,
                'leu_milli' => $percentage === null ? null : PellReview::percentage($percentage),
                'outcome' => $fields->text('pell_outcome', 20),
                'qualified' => $fields->requiredBoolean('pell_qualified'), 'cost_review' => null,
                'payment_review' => $this->paymentValues($fields),
                'term_review' => $fields->requiredBoolean('include_pell_term') ? [
                    'scope' => $fields->text('pell_term_scope', 40),
                    'term_role' => $fields->text('pell_term_role', 10),
                    'fall_spring_weeks' => $fields->integer('pell_term_fall_spring_weeks', 30, 42),
                    'full_time_credits_milli' => PellCosts::credits($fields->text('pell_term_full_time', 10)),
                    'enrolled_credits_milli' => PellCosts::credits($fields->text('pell_term_enrolled', 10)),
                    'evidence_on' => $fields->text('pell_term_evidence_on', 10),
                    'reference' => $fields->text('pell_term_reference', 200),
                    'qualified' => $fields->requiredBoolean('pell_term_qualified'),
                ] : null,
                'scheduled_review' => $fields->requiredBoolean('include_scheduled')
                    ? ['qualified' => $fields->requiredBoolean('scheduled_qualified')] : null];
            if ($fields->requiredBoolean('include_pell_costs')) {
                $costs = [];
                foreach (AttendanceCosts::COMPONENTS as $code) {
                    $costs[$code] = $fields->integer('pell_cost_' . $code, 0, 99999999);
                }
                $pell['cost_review'] = [
                    'calendar' => $fields->text('pell_cost_calendar', 20),
                    'year_hours_milli' => PellCosts::credits($fields->text('pell_cost_year_hours', 7)),
                    'period_hours_milli' => PellCosts::credits($fields->text('pell_cost_period_hours', 7)),
                    'year_weeks' => $fields->integer('pell_cost_year_weeks', 1, 104),
                    'period_weeks' => $fields->integer('pell_cost_period_weeks', 1, 104),
                    'costs' => $costs, 'reference' => $fields->text('pell_cost_reference', 200),
                    'qualified' => $fields->requiredBoolean('pell_cost_qualified'),
                    'scope' => $fields->text('pell_cost_scope', 40),
                    'method' => $fields->text('pell_cost_method', 40),
                ];
                if ($pell['cost_review']['method'] === \Domain\Aid\ValueObject\PellCostProration::SEPARATE) {
                    $pell['cost_review']['separate'] = [
                        'licensing_basis' => $costs['licensing'] > 0
                        ? $fields->text('pell_separate_licensing', 10) : null,
                        'qualified' => $fields->requiredBoolean('pell_separate_qualified'),
                    ];
                }
                if ($pell['cost_review']['scope'] === \Domain\Aid\ValueObject\PellLessThanHalfCosts::SCOPE) {
                    $living = $fields->requiredBoolean('pell_lth_include_living');
                    $pell['cost_review']['less_half'] = ['include_living' => $living, 'history' => $living ? [
                        'observed_on' => $fields->text('pell_lth_observed_on', 10),
                        'prior_total_thirds' => $fields->integer('pell_lth_prior_total', 0, 9),
                        'prior_consecutive_thirds' => $fields->integer('pell_lth_prior_consecutive', 0, 6),
                        'reference' => $fields->text('pell_lth_reference', 200),
                        'qualified' => $fields->requiredBoolean('pell_lth_qualified'),
                    ] : null];
                }
            }
        }
        return [
            'kind' => $kind, 'year' => $fields->integer('year', 2000, 2200),
            'pursuit_id' => $fields->id('pursuit_id')->value, 'period_id' => $fields->id('period_id')->value,
            'source_id' => $fields->id('source_id')->value, 'findings' => $findings,
            'outcome' => $fields->text('outcome', 20), 'owner_message' => $fields->bodyText('owner_message'),
            'qualified' => $fields->requiredBoolean('qualified'),
            'pell_review' => $pell, 'remove_pell' => $fields->requiredBoolean('remove_pell'),
            'remove_pell_costs' => $fields->requiredBoolean('remove_pell_costs'),
            'remove_scheduled' => $fields->requiredBoolean('remove_scheduled'),
            'remove_term_calculation' => $fields->requiredBoolean('remove_term_calculation'),
            'remove_payment_review' => $fields->requiredBoolean('remove_payment_review'),
            'remove_payment_reconciliation' => $fields->requiredBoolean('remove_payment_reconciliation'),
        ];
    }

    public function review(ServerRequest $request): ResponseInterface
    {
        $fields = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewEligibilityQuery(
            $fields->requiredNullableId('id'),
            $fields->integer('version', 0, 64),
            $fields->id('student_id'),
            $this->values($fields),
            $fields->bodyText('reason')
        )));
    }

    public function confirm(ServerRequest $request): ResponseInterface
    {
        $fields = FormInput::from($request);
        $args = [
            $fields->id('id'),
            $fields->integer('version', 0, 64),
            $fields->id('student_id'),
            $this->values($fields),
            $fields->bodyText('reason'),
            $fields->id('operation_id'),
            $fields->text('review_token', 50000),
        ];
        $this->commands->execute(new ConfirmEligibilityCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedEligibilityQuery(...$args)));
    }

    public function yearWorklist(ServerRequest $request): ResponseInterface
    {
        $fields = new FormInput($request->getQueryParams());
        return $this->json($this->queries->execute(new EligibilityYearWorklistQuery(
            $fields->id('student_id'),
            $fields->integer('year', 2000, 2200)
        )));
    }

    private function yearValues(FormInput $fields): array
    {
        return ['year' => $fields->integer('year', 2000, 2200), 'source_id' => $fields->id('source_id')->value,
            'anchor_id' => $fields->id('anchor_id')->value, 'inventory_hash' => $fields->text('inventory_hash', 64),
            'reference' => $fields->text('reference', 200),
            'complete_qualified' => $fields->requiredBoolean('complete_qualified'),
            'qualified' => $fields->requiredBoolean('qualified')];
    }

    public function reviewYear(ServerRequest $request): ResponseInterface
    {
        $fields = FormInput::from($request);
        return $this->json($this->queries->execute(new ReviewEligibilityYearQuery(
            $fields->id('student_id'),
            $this->yearValues($fields),
            $fields->bodyText('reason')
        )));
    }

    public function confirmYear(ServerRequest $request): ResponseInterface
    {
        $fields = FormInput::from($request);
        $args = [
            $fields->id('student_id'),
            $this->yearValues($fields),
            $fields->bodyText('reason'),
            $fields->id('operation_id'),
            $fields->text('review_token', 8192),
        ];
        $this->commands->execute(new ConfirmEligibilityYearCommand(...$args));
        return $this->json($this->queries->execute(new ConfirmedEligibilityYearQuery(...$args)));
    }
}
