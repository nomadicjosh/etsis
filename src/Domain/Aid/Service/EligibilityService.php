<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Domain\Aid\ValueObject\PellCosts;
use Domain\Aid\ValueObject\PellLessThanHalfCosts;
use Domain\Aid\ValueObject\PellAnnualOutcome;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellPaymentLimits;
use Domain\Aid\ValueObject\PellPaymentReconciliation;
use Domain\Aid\ValueObject\PellInstitutionalCorrection;
use Domain\Aid\ValueObject\PellOverpaymentRules;
use Domain\Aid\ValueObject\PellPriorTerms;
use Domain\Aid\ValueObject\PellRecalculation;
use Domain\Aid\ValueObject\PellReview;
use Domain\Aid\ValueObject\PellScheduledAward;
use Domain\Aid\ValueObject\PellTermAward;
use Domain\Aid\ValueObject\PellYearReview;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

use function Codefy\Framework\Helpers\trans;

/** Reviewed eligibility and Pell calculations; no package authorization or money movement. */
final readonly class EligibilityService
{
    public const string READ = 'sis:aid:eligibility:read';
    public const string DECIDE = 'sis:aid:eligibility:decide';

    public function __construct(
        private EligibilityLedger $ledger,
        private EligibilitySources $sources,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function actor(string $mode = 'staff', bool $write = false, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        if ($mode === 'staff') {
            foreach (
                [self::READ, 'sis:student:read', IsirService::READ, SapAssessmentService::READ,
                ...($write ? [self::DECIDE] : [])] as $permission
            ) {
                if (
                    $this->access->requirePermission($permission)->value !== $actor->value ||
                    !$this->roles->allows($actor->value, $permission)
                ) {
                    throw new AccessDeniedException();
                }
            }
        } elseif ($mode !== 'owner' || $write) {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function scope(EntityId $student, string $mode, EntityId $actor): array
    {
        $s = $this->people->student($student);
        $person = $this->people->person($s->personId);
        if ($person->ownerUserId === null || ($mode === 'owner' && $person->ownerUserId->value !== $actor->value)) {
            throw new AccessDeniedException();
        }
        return ['student_id' => $student->value, 'person_id' => $person->id->value,
            'owner_id' => $person->ownerUserId->value,
            'identity' => [$person->identityVersion, $person->institutionalId->value,
                $person->givenName, $person->familyName]];
    }

    private function costAccess(EntityId $actor, bool $write = false): void
    {
        foreach (
            [AttendanceBudgetService::READ, 'sis:finance:read',
            ...($write ? [AttendanceBudgetService::ASSIGN] : [])] as $permission
        ) {
            if (
                $this->access->requirePermission($permission)->value !== $actor->value ||
                !$this->roles->allows($actor->value, $permission)
            ) {
                throw new AccessDeniedException();
            }
        }
    }

    private function costWrite(
        #[\SensitiveParameter] array $definition,
        #[\SensitiveParameter] array $input,
        EntityId $actor
    ): void {
        if (
            ($definition['pell_review']['institutional_correction'] ?? null) !== null ||
            in_array($input['kind'] ?? null, ['review_pell_error', 'withdraw_pell_error'], true)
        ) {
            $this->schoolAccess($actor);
        }
        if (($definition['pell_review']['cost_review'] ?? null) !== null || ($input['remove_pell_costs'] ?? false)) {
            $this->costAccess($actor, true);
        }
    }

    private function binding(#[\SensitiveParameter] array $definition, #[\SensitiveParameter] array $scope): void
    {
        if ($definition['student_id'] !== $scope['student_id'] || $definition['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
    }

    private function definition(#[\SensitiveParameter] array $input, #[\SensitiveParameter] array $scope): array
    {
        LedgerSchema::keys($input, [
            'kind', 'year', 'pursuit_id', 'period_id', 'source_id', 'findings', 'outcome', 'owner_message', 'qualified',
            'pell_review', 'remove_pell', 'remove_pell_costs', 'remove_scheduled', 'remove_term_calculation',
            'remove_payment_review', 'remove_payment_reconciliation',
        ]);
        if (!is_bool($input['remove_pell']) || ($input['remove_pell'] && $input['pell_review'] !== null)) {
            throw new \InvalidArgumentException();
        }
        $pell = $input['pell_review'];
        if (!is_bool($input['remove_payment_reconciliation'])) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_bool($input['remove_payment_review']) ||
            ($input['remove_payment_review'] && ($pell === null || ($pell['payment_review'] ?? null) !== null))
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_bool($input['remove_term_calculation']) ||
            ($input['remove_term_calculation'] && ($pell === null || ($pell['term_review'] ?? null) !== null))
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_bool($input['remove_scheduled']) ||
            ($input['remove_scheduled'] && ($pell === null || ($pell['scheduled_review'] ?? null) !== null))
        ) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_bool($input['remove_pell_costs']) ||
            ($input['remove_pell_costs'] && ($pell === null || ($pell['cost_review'] ?? null) !== null))
        ) {
            throw new \InvalidArgumentException();
        }
        if ($pell !== null) {
            LedgerSchema::keys($pell, ['findings', 'leu_milli', 'outcome', 'qualified',
                'cost_review', 'scheduled_review', 'term_review', 'payment_review']);
            if ($pell['cost_review'] !== null) {
                $this->costAccess($this->access->authenticatedUserId(), true);
                if (
                    ($pell['cost_review']['scope'] ?? null) === PellLessThanHalfCosts::SCOPE &&
                    ($pell['cost_review']['less_half']['include_living'] ?? null) === true
                ) {
                    $history = $pell['cost_review']['less_half']['history'];
                    LedgerSchema::keys($history, ['observed_on', 'prior_total_thirds', 'prior_consecutive_thirds',
                        'reference', 'qualified']);
                    $target = EligibilityLedger::id(
                        new EntityId($input['pursuit_id']),
                        $input['year'],
                        new EntityId($input['period_id'])
                    );
                    $history['institution'] = (new PellCostHistory($this->ledger))->capture($scope, $target);
                    $history['period'] = $this->ledger->records->term(new EntityId($input['period_id']));
                    $pell['cost_review']['less_half']['history'] = $history;
                }
                $pell['cost_review'] = PellCosts::create($pell['cost_review'], $input['year']);
            }
            $pell = ['rules' => PellReview::catalog($input['year']), ...$pell,
                'recalculation' => null, 'payment_reconciliation' => null, 'institutional_correction' => null];
        }
        $rules = EligibilityRules::catalog($input['year']);
        $sources = $this->sources->capture($input, $scope);
        $definition = [
            'student_id' => $scope['student_id'], 'person_id' => $scope['person_id'],
            'pursuit_id' => $input['pursuit_id'], 'year' => $input['year'],
            'program' => $this->students->program(new EntityId($sources['pursuit']['program_id'])),
            'period' => $this->ledger->records->term(new EntityId($input['period_id'])),
            'rules' => $rules, 'findings' => $input['findings'], 'sources' => $sources,
            'outcome' => $input['outcome'], 'reviewed_on' => $this->clock->now()->format('Y-m-d'),
            'owner_message' => $input['owner_message'], 'voided' => false,
            'action_on' => $this->clock->now()->format('Y-m-d'), 'qualified' => $input['qualified'],
            'pell_review' => $pell,
        ];
        if (($pell['scheduled_review'] ?? null) !== null) {
            $this->costAccess($this->access->authenticatedUserId(), true);
            $definition['pell_review']['scheduled_review'] = PellScheduledAward::create(
                $pell['scheduled_review'],
                $definition,
                $this->sources->scheduledSource($sources['isir'])
            );
        }
        if (($pell['term_review'] ?? null) !== null) {
            $this->costAccess($this->access->authenticatedUserId(), true);
            $definition['pell_review']['term_review'] = PellTermAward::create($pell['term_review'], $definition);
        }
        if (($pell['payment_review'] ?? null) !== null) {
            $this->costAccess($this->access->authenticatedUserId(), true);
            $payment = $pell['payment_review'];
            if ($payment['scope'] === PellPriorTerms::SCOPE && !is_array($payment['prior_reviews'] ?? null)) {
                throw new \InvalidArgumentException();
            }
            if (($payment['prior_reviews'] ?? null) !== null) {
                $payment['prior_reviews'] = $this->sources->priorTerms(
                    $payment['prior_reviews'],
                    $definition,
                    true
                );
            }
            $definition['pell_review']['payment_review'] = PellPaymentLimits::create(
                $payment,
                $definition
            );
        }
        EligibilityRules::validate($definition);
        return $definition;
    }

    private function recalculate(
        array $record,
        array $input,
        array $scope,
        EntityId $actor,
        ?array $yearReview = null,
        ?HistoryReadBudget $budget = null
    ): array {
        LedgerSchema::keys($input, ['kind', 'source_id', 'qualified']);
        if ($input['qualified'] !== true) {
            throw new \InvalidArgumentException();
        }
        $this->costAccess($actor, true);
        $before = $record['definition'];
        if (($before['pell_review']['institutional_correction'] ?? null) !== null) {
            $this->schoolAccess($actor);
        }
        $this->binding($before, $scope);
        $budget ??= EligibilitySources::budget();
        $this->verifySources($before, $budget);
        $source = $this->sources->capture([
            'pursuit_id' => $before['pursuit_id'], 'year' => $before['year'], 'source_id' => $input['source_id'],
        ], $scope, $budget)['isir'];
        $fact = ['reviewed_on' => $this->clock->now()->format('Y-m-d'),
            'basis' => ['version' => $record['version'],
                'event_id' => $record['history'][$record['version'] - 1]['event_id'],
                'source_hash' => LedgerSchema::hash($before)],
            'isir' => $source, 'calculation_source' => $this->sources->scheduledSource($source, $budget),
            'qualified' => true, 'year_review' => $yearReview];
        if ($fact['calculation_source'] === null) {
            throw new \InvalidArgumentException(trans('Choose a reviewed ISIR with actual Pell calculation inputs.'));
        }
        $scheduledRules = PellScheduledAward::catalog($before['year']);
        $fact['annual_outcome'] = PellAnnualOutcome::create(
            $before['year'],
            $scheduledRules,
            $fact['calculation_source']
        );
        $definition = PellRecalculation::apply(
            $before,
            $fact,
            $scheduledRules,
            PellTermAward::catalog($before['year'])
        );
        EligibilityRules::validate($definition);
        return $definition;
    }

    private function paymentSources(array $definition, array $scope, ?HistoryReadBudget $budget = null): void
    {
        $budget ??= EligibilitySources::budget();
        PellPaymentReconciliation::scope($definition);
        $this->verifySources($definition, $budget);
        $pell = $definition['pell_review'];
        $fact = $pell['recalculation'];
        $current = $this->sources->capture(['pursuit_id' => $definition['pursuit_id'], 'year' => $definition['year'],
            'source_id' => $fact['isir']['id']], $scope, $budget)['isir'];
        foreach (
            [
            [$current, $fact['isir']],
            [PellScheduledAward::catalog($definition['year']), $pell['scheduled_review']['rules']],
            [PellTermAward::catalog($definition['year']), $pell['term_review']['rules']],
            [PellAnnualOutcome::catalog($definition['year']), $fact['annual_outcome']['rules']],
            ] as [$actual, $retained]
        ) {
            if (LedgerSchema::hash($actual) !== LedgerSchema::hash($retained)) {
                throw new ConcurrentModificationException(trans(
                    'Recalculate against the current annual source first.'
                ));
            }
        }
    }

    private function reconcile(array $record, array $input, array $scope, EntityId $actor): array
    {
        LedgerSchema::keys($input, ['kind', ...PellPaymentReconciliation::INPUTS]);
        $this->costAccess($actor, true);
        $this->binding($record['definition'], $scope);
        $this->paymentSources($record['definition'], $scope);
        $fact = PellPaymentReconciliation::create(
            array_diff_key($input, ['kind' => true]),
            $record,
            $this->clock->now()->format('Y-m-d')
        );
        $definition = PellPaymentReconciliation::apply($record['definition'], $fact);
        EligibilityRules::validate($definition);
        PellPaymentReconciliation::transition(
            $record['definition'],
            $definition,
            $record['history'][$record['version'] - 1]
        );
        return $definition;
    }

    public function paymentContext(EntityId $id): array
    {
        $actor = $this->actor(write: true);
        $this->costAccess($actor, true);
        return $this->transactions->run(function () use ($id, $actor): array {
            $this->roles->lock();
            $view = $this->show($id);
            $scope = $this->scope(new EntityId($view['definition']['student_id']), 'staff', $actor);
            $this->paymentSources($view['definition'], $scope);
            $ids = [];
            for ($i = 0; $i < 20; $i++) {
                $ids[] = EntityId::generate()->value;
            }
            $this->actor(write: true, expected: $actor);
            $this->costAccess($actor, true);
            return $view + ['entry_ids' => $ids];
        });
    }

    private function schoolAccess(EntityId $actor): void
    {
        $this->costAccess($actor, true);
        if (
            $this->access->requirePermission('sis:finance:post')->value !== $actor->value ||
            !$this->roles->allows($actor->value, 'sis:finance:post')
        ) {
            throw new AccessDeniedException();
        }
    }

    private function schoolSources(array $definition, array $scope): void
    {
        $budget = EligibilitySources::budget();
        $this->paymentSources($definition, $scope, $budget);
        PellInstitutionalCorrection::scope($definition);
        if (
            $definition['pell_review']['payment_reconciliation']['reviewed_on'] !== $this->clock->now()->format('Y-m-d')
        ) {
            throw new \InvalidArgumentException(trans('Refresh the complete payment evidence review today.'));
        }
        $inventory = $this->yearInventory(
            new EntityId($definition['student_id']),
            $definition['year'],
            $scope,
            $budget
        );
        if (!$this->yearCurrent($inventory, $scope)) {
            throw new ConcurrentModificationException(trans('Coordinate all applicable annual calculations first.'));
        }
    }

    private function schoolCorrection(array $record, array $input, array $scope, EntityId $actor): array
    {
        $this->schoolAccess($actor);
        $this->binding($record['definition'], $scope);
        $fact = null;
        $today = $this->clock->now()->format('Y-m-d');
        if ($today < $record['definition']['action_on']) {
            throw new \InvalidArgumentException();
        }
        if ($input['kind'] === 'withdraw_pell_error') {
            LedgerSchema::keys($input, ['kind', 'qualified']);
            if (
                $input['qualified'] !== true || $record['definition']['voided'] ||
                ($record['definition']['pell_review']['institutional_correction'] ?? null) === null
            ) {
                throw new \InvalidArgumentException();
            }
            $this->verifySources($record['definition'], EligibilitySources::budget());
        } else {
            LedgerSchema::keys($input, ['kind', ...PellInstitutionalCorrection::INPUTS]);
            $this->schoolSources($record['definition'], $scope);
            $fact = PellInstitutionalCorrection::create(array_diff_key($input, ['kind' => true]), $record, $today);
        }
        $after = PellInstitutionalCorrection::apply($record['definition'], $fact, $today);
        EligibilityRules::validate($after);
        PellInstitutionalCorrection::transition(
            $record['definition'],
            $after,
            $record['history'][$record['version'] - 1]
        );
        return $after;
    }

    public function schoolContext(EntityId $id): array
    {
        $actor = $this->actor(write: true);
        $this->schoolAccess($actor);
        return $this->transactions->run(function () use ($id, $actor): array {
            $this->roles->lock();
            $view = $this->show($id);
            $scope = $this->scope(new EntityId($view['definition']['student_id']), 'staff', $actor);
            $this->schoolSources($view['definition'], $scope);
            $this->actor(write: true, expected: $actor);
            $this->schoolAccess($actor);
            return $view;
        });
    }

    private function proposal(
        ?EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $actor
    ): array {
        SapRules::text($reason, 1000, multiline: true);
        $scope = $this->scope($student, 'staff', $actor);
        if (($input['kind'] ?? null) === 'recalculate_pell') {
            if ($id === null) {
                throw new \InvalidArgumentException();
            }
            $old = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $definition = $this->recalculate($old, $input, $scope, $actor);
            $target = $id;
        } elseif (($input['kind'] ?? null) === 'reconcile_pell') {
            if ($id === null) {
                throw new \InvalidArgumentException();
            }
            $old = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $definition = $this->reconcile($old, $input, $scope, $actor);
            $target = $id;
        } elseif (in_array($input['kind'] ?? null, ['review_pell_error', 'withdraw_pell_error'], true)) {
            if ($id === null) {
                throw new \InvalidArgumentException();
            }
            $old = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $definition = $this->schoolCorrection($old, $input, $scope, $actor);
            $target = $id;
        } elseif (($input['kind'] ?? null) === 'void') {
            LedgerSchema::keys($input, ['kind', 'owner_message']);
            if ($id === null) {
                throw new \InvalidArgumentException();
            }
            $old = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $this->binding($old['definition'], $scope);
            $this->verifySources($old['definition'], EligibilitySources::budget());
            $definition = array_replace($old['definition'], [
                'voided' => true, 'action_on' => $this->clock->now()->format('Y-m-d'),
                'owner_message' => $input['owner_message'],
            ]);
            $target = $id;
        } elseif (($input['kind'] ?? null) === 'review') {
            $definition = $this->definition($input, $scope);
            $target = EligibilityLedger::id(
                new EntityId($definition['pursuit_id']),
                $definition['year'],
                new EntityId($definition['period']['id'])
            );
            if ($id !== null && $id->value !== $target->value) {
                throw new AccessDeniedException();
            }
            $old = $this->ledger->load($target);
            if ($old !== null) {
                $this->binding($old['definition'], $scope);
                if (
                    ($old['definition']['pell_review'] ?? null) !== null &&
                    $definition['pell_review'] === null && !$input['remove_pell']
                ) {
                    throw new \InvalidArgumentException(trans(
                        'Explicitly confirm removal of the current Pell review.'
                    ));
                }
            }
        } else {
            throw new \InvalidArgumentException();
        }
        if (
            $input['kind'] === 'review' &&
            ($old['definition']['pell_review']['payment_reconciliation'] ?? null) !== null &&
            !$input['remove_pell'] && !$input['remove_pell_costs'] && !$input['remove_scheduled'] &&
            !$input['remove_term_calculation'] && !$input['remove_payment_reconciliation']
        ) {
            throw new \InvalidArgumentException(trans('Explicitly remove the current Pell payment reconciliation.'));
        }
        if (
            $input['kind'] === 'review' && ($old['definition']['pell_review']['payment_review'] ?? null) !== null &&
            ($definition['pell_review']['payment_review'] ?? null) === null &&
            !$input['remove_pell'] && !$input['remove_pell_costs'] && !$input['remove_scheduled'] &&
            !$input['remove_term_calculation'] && !$input['remove_payment_review']
        ) {
            throw new \InvalidArgumentException(trans('Explicitly remove the current Pell payment-limit review.'));
        }
        if (
            $input['kind'] === 'review' && ($old['definition']['pell_review']['term_review'] ?? null) !== null &&
            ($definition['pell_review']['term_review'] ?? null) === null &&
            !$input['remove_pell'] && !$input['remove_pell_costs'] && !$input['remove_scheduled'] &&
            !$input['remove_term_calculation']
        ) {
            throw new \InvalidArgumentException(trans('Explicitly remove the current Pell term calculation.'));
        }
        if (
            $input['kind'] === 'review' && ($old['definition']['pell_review']['scheduled_review'] ?? null) !== null &&
            ($definition['pell_review']['scheduled_review'] ?? null) === null &&
            !$input['remove_pell'] && !$input['remove_pell_costs'] && !$input['remove_scheduled']
        ) {
            throw new \InvalidArgumentException(trans('Explicitly remove the current Scheduled Award calculation.'));
        }
        if (($old['definition']['pell_review']['cost_review'] ?? null) !== null) {
            $this->costAccess($actor, true);
            if (
                $input['kind'] === 'review' && ($definition['pell_review']['cost_review'] ?? null) === null &&
                !$input['remove_pell'] && !$input['remove_pell_costs']
            ) {
                throw new \InvalidArgumentException(trans(
                    'Explicitly confirm removal of the annual Pell cost review.'
                ));
            }
        }
        if (($old['definition']['pell_review']['institutional_correction'] ?? null) !== null) {
            $this->schoolAccess($actor);
        }
        $this->costWrite($definition, $input, $actor);
        if (($old['version'] ?? 0) !== $version || $version < 0 || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        EligibilityRules::transition($old['definition'] ?? null, $definition);
        return ['id' => $target->value, 'version' => $version, 'definition' => $definition, 'reason' => $reason,
            'basis_hash' => LedgerSchema::hash([$scope, $definition['sources'], $definition['program'],
                $definition['period'], $definition['rules']]), 'input_hash' => LedgerSchema::hash($input)];
    }

    public function review(
        ?EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        $actor = $this->actor(write: true);
        return $this->transactions->run(function () use ($id, $version, $student, $input, $reason, $actor): array {
            $proposal = $this->proposal($id, $version, $student, $input, $reason, $actor);
            $target = new EntityId($proposal['id']);
            $operation = EntityId::generate();
            $this->audit->record($actor, 'aid_eligibility.reviewed', $target);
            $this->actor(write: true, expected: $actor);
            if (
                LedgerSchema::hash($proposal) !== LedgerSchema::hash(
                    $this->proposal($id, $version, $student, $input, $reason, $actor)
                )
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $proposal, 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'aid_eligibility',
                    $input['kind'],
                    $target,
                    $actor,
                    $operation,
                    LedgerSchema::hash($proposal)
                )];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back a confirmed eligibility review under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the operation was never confirmed.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($id, $version, $student, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->actor(write: true);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $student,
            $input,
            $reason,
            $operation,
            $token,
            $actor,
            $replay
        ): array {
            $this->roles->lock();
            $scope = $this->scope($student, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $current = $this->ledger->load($id);
            if ($current !== null) {
                $this->binding($current['definition'], $scope);
            }
            foreach ($current['history'] ?? [] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $item['actor_id'] !== $actor->value || $item['version'] !== $version + 1 ||
                    $item['reason'] !== $reason || $item['input_hash'] !== LedgerSchema::hash($input)
                ) {
                    throw new AccessDeniedException();
                }
                $proposal = ['id' => $id->value, 'version' => $version, 'definition' => $item['definition'],
                    'reason' => $reason, 'basis_hash' => $item['basis_hash'], 'input_hash' => $item['input_hash']];
                $this->proof->validate(
                    $token,
                    'aid_eligibility',
                    $input['kind'],
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($proposal),
                    true
                );
                $this->actor(write: true, expected: $actor);
                $this->costWrite($item['definition'], $input, $actor);
                $previousPell = $current['history'][$version - 1]['definition']['pell_review'] ?? null;
                if (($previousPell['institutional_correction'] ?? null) !== null) {
                    $this->schoolAccess($actor);
                }
                if (($current['history'][$version - 1]['definition']['pell_review']['cost_review'] ?? null) !== null) {
                    $this->costAccess($actor, true);
                }
                return ['id' => $id->value, 'version' => $item['version'], 'event_id' => $item['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Eligibility confirmation not found.'));
            }
            $period = ($input['kind'] ?? null) === 'review' ? ($input['period_id'] ?? null)
                : ($current['definition']['period']['id'] ?? null);
            if (!is_string($period)) {
                throw new \InvalidArgumentException();
            }
            $this->ledger->records->lockTerm(new EntityId($period));
            $proposal = $this->proposal($id, $version, $student, $input, $reason, $actor);
            $this->proof->validate(
                $token,
                'aid_eligibility',
                $input['kind'],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($proposal)
            );
            $saved = $this->ledger->record(
                $id,
                $proposal['definition'],
                $version,
                $proposal['basis_hash'],
                $proposal['input_hash'],
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason)
            );
            $this->audit->record($actor, 'aid_eligibility.recorded', $id);
            $this->actor(write: true, expected: $actor);
            $this->proof->validate(
                $token,
                'aid_eligibility',
                $input['kind'],
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($proposal)
            );
            $after = $this->ledger->load($id);
            if (($after['version'] ?? null) !== $saved['version']) {
                throw new ConcurrentModificationException();
            }
            if ($this->scope($student, 'staff', $actor) !== $scope) {
                throw new ConcurrentModificationException();
            }
            if ($input['kind'] === 'recalculate_pell') {
                $fresh = $this->recalculate($current, $input, $this->scope($student, 'staff', $actor), $actor);
                if (LedgerSchema::hash($fresh) !== LedgerSchema::hash($proposal['definition'])) {
                    throw new ConcurrentModificationException();
                }
            } elseif ($input['kind'] === 'reconcile_pell') {
                $fresh = $this->reconcile($current, $input, $scope, $actor);
                if (LedgerSchema::hash($fresh) !== LedgerSchema::hash($proposal['definition'])) {
                    throw new ConcurrentModificationException();
                }
            } elseif (in_array($input['kind'], ['review_pell_error', 'withdraw_pell_error'], true)) {
                $fresh = $this->schoolCorrection($current, $input, $scope, $actor);
                if (LedgerSchema::hash($fresh) !== LedgerSchema::hash($proposal['definition'])) {
                    throw new ConcurrentModificationException();
                }
            } elseif ($input['kind'] === 'review') {
                $fresh = $this->definition($input, $this->scope($student, 'staff', $actor));
                if (LedgerSchema::hash($fresh) !== LedgerSchema::hash($proposal['definition'])) {
                    throw new ConcurrentModificationException();
                }
            } elseif ($this->scope($student, 'staff', $actor) !== $scope) {
                throw new ConcurrentModificationException();
            } else {
                $this->verifySources($after['definition'], EligibilitySources::budget());
            }
            $this->costWrite($proposal['definition'], $input, $actor);
            if (($current['definition']['pell_review']['institutional_correction'] ?? null) !== null) {
                $this->schoolAccess($actor);
            }
            if (($current['definition']['pell_review']['cost_review'] ?? null) !== null) {
                $this->costAccess($actor, true);
            }
            return $saved;
        });
    }

    private function yearInventory(EntityId $student, int $year, array $scope, HistoryReadBudget $budget): array
    {
        EligibilityRules::catalog($year);
        PellScheduledAward::catalog($year);
        $rows = $this->ledger->records->year($student, $year);
        if (count($rows) > 20) {
            throw new \InvalidArgumentException(trans('This award-year inventory exceeds the supported review limit.'));
        }
        $records = $positions = [];
        foreach ($rows as $row) {
            $record = $this->ledger->load(new EntityId($row['id']), $budget) ?? throw new CorruptHistoryException();
            $this->binding($record['definition'], $scope);
            if ($record['definition']['year'] !== $year) {
                throw new CorruptHistoryException();
            }
            $this->verifySources($record['definition'], $budget);
            $records[$record['id']] = $record;
            $positions[] = PellYearReview::position($record);
        }
        return ['records' => $records, 'inventory' => $positions];
    }

    public function yearWorklist(EntityId $student, int $year): array
    {
        $actor = $this->actor();
        $this->costAccess($actor);
        return $this->transactions->run(function () use ($student, $year, $actor): array {
            $this->roles->lock();
            $scope = $this->scope($student, 'staff', $actor);
            $inventory = $this->yearInventory($student, $year, $scope, EligibilitySources::budget());
            $issue = null;
            $cases = [];
            try {
                $cases = PellYearReview::targets($inventory['records']);
            } catch (\InvalidArgumentException $error) {
                $issue = $error->getMessage();
            }
            $current = $this->yearCurrent($inventory, $scope);
            $items = [];
            foreach ($inventory['records'] as $record) {
                $d = $record['definition'];
                $items[] = ['id' => $record['id'], 'version' => $record['version'], 'summary' => self::summary($d),
                    'status' => PellYearReview::status($record),
                    'scheduled_minor' => $d['pell_review']['scheduled_review']['result']
                        ['scheduled_display_minor'] ?? null,
                    'term_minor' => $d['pell_review']['term_review']['result']['term_display_minor'] ?? null];
            }
            $this->audit->record($actor, 'aid_eligibility.year_worklist_read', $student);
            $this->actor(expected: $actor);
            $this->costAccess($actor);
            if (
                $this->scope($student, 'staff', $actor) !== $scope ||
                LedgerSchema::hash($inventory['inventory']) !== LedgerSchema::hash(
                    $this->yearInventory($student, $year, $scope, EligibilitySources::budget())['inventory']
                ) || $current !== $this->yearCurrent($inventory, $scope)
            ) {
                throw new ConcurrentModificationException();
            }
            return ['year' => $year, 'items' => $items, 'issue' => $issue, 'anchor_id' => $cases[0] ?? null,
                'inventory_hash' => LedgerSchema::hash($inventory['inventory']), 'coordinated_current' => $current];
        });
    }

    private function yearCurrent(array $inventory, array $scope): bool
    {
        $cases = array_keys(array_filter($inventory['records'], static fn(array $record): bool =>
            !$record['definition']['voided'] && ($record['definition']['pell_review'] ?? null) !== null));
        sort($cases, SORT_STRING);
        if ($cases === []) {
            return false;
        }
        $first = $inventory['records'][$cases[0]]['definition'];
        $fact = $first['pell_review']['recalculation'] ?? null;
        $manifest = $fact['year_review'] ?? null;
        if ($manifest === null || $manifest['case_ids'] !== $cases) {
            return false;
        }
        $expected = array_column($manifest['inventory'], null, 'id');
        foreach ($cases as $id) {
            $record = $inventory['records'][$id];
            $d = $record['definition'];
            $c = $d['pell_review']['recalculation'] ?? null;
            $annual = $c['annual_outcome'] ?? null;
            if (
                !isset($record['history'][$expected[$id]['version']]) ||
                !PellPaymentReconciliation::sameCalculation(
                    $record['history'][$expected[$id]['version']]['definition'],
                    $d
                ) ||
                LedgerSchema::hash($c['year_review'] ?? null) !== LedgerSchema::hash($manifest) ||
                LedgerSchema::hash($c['isir'] ?? null) !== LedgerSchema::hash($fact['isir']) ||
                LedgerSchema::hash($d['pell_review']['scheduled_review']['rules']) !==
                    LedgerSchema::hash(PellScheduledAward::catalog($d['year'])) ||
                LedgerSchema::hash($d['pell_review']['term_review']['rules']) !==
                    LedgerSchema::hash(PellTermAward::catalog($d['year'])) ||
                ($annual !== null && LedgerSchema::hash($annual['rules']) !==
                    LedgerSchema::hash(PellAnnualOutcome::catalog($d['year'])))
            ) {
                return false;
            }
            $expected[$id] = PellYearReview::position($record);
        }
        if (LedgerSchema::hash(array_values($expected)) !== LedgerSchema::hash($inventory['inventory'])) {
            return false;
        }
        try {
            $current = $this->sources->capture(['pursuit_id' => $first['pursuit_id'], 'year' => $first['year'],
                'source_id' => $fact['isir']['id']], $scope)['isir'];
            return LedgerSchema::hash($current) === LedgerSchema::hash($fact['isir']);
        } catch (\InvalidArgumentException | AccessDeniedException | RecordNotFoundException) {
            return false;
        }
    }

    public function overpaymentAuthority(EntityId $student, string $mode = 'staff', bool $write = false): array
    {
        $actor = $this->actor($mode, $write);
        if ($mode === 'staff') {
            $this->costAccess($actor, $write);
        }
        if ($write) {
            $this->schoolAccess($actor);
        }
        return ['actor_id' => $actor->value] + $this->scope($student, $mode, $actor);
    }

    private function overpaymentSourceState(
        EntityId $student,
        int $year,
        string $mode,
        bool $write,
        array $scope
    ): array {
        $this->roles->lock();
        $budget = EligibilitySources::budget();
        $inventory = $this->yearInventory($student, $year, $scope, $budget);
        if (!$this->yearCurrent($inventory, $scope)) {
            throw new ConcurrentModificationException(trans('Coordinate all applicable annual calculations first.'));
        }
        $sources = PellOverpaymentRules::sources($inventory['records'], $this->clock->now()->format('Y-m-d'));
        PellOverpaymentRules::calculate($sources, PellOverpaymentRules::catalog($year));
        if ($mode === 'staff') {
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_overpayment.sources_read', $student);
        }
        if (
            $scope !== $this->overpaymentAuthority($student, $mode, $write) ||
            !$this->yearCurrent($inventory, $scope) ||
            LedgerSchema::hash($inventory['inventory']) !== LedgerSchema::hash(
                $this->yearInventory($student, $year, $scope, EligibilitySources::budget())['inventory']
            )
        ) {
            throw new ConcurrentModificationException();
        }
        return $sources;
    }

    public function overpaymentSources(EntityId $student, int $year, string $mode = 'staff', bool $write = false): array
    {
        $scope = $this->overpaymentAuthority($student, $mode, $write);
        return $this->transactions->run(fn(): array =>
            $this->overpaymentSourceState($student, $year, $mode, $write, $scope));
    }

    public function overpaymentSourcesCurrent(
        EntityId $student,
        int $year,
        array $sources,
        string $mode = 'staff'
    ): bool {
        $scope = $this->overpaymentAuthority($student, $mode);
        return $this->transactions->run(function () use ($student, $year, $sources, $mode, $scope): bool {
            try {
                return LedgerSchema::hash($sources) === LedgerSchema::hash(
                    $this->overpaymentSourceState($student, $year, $mode, false, $scope)
                );
            } catch (\InvalidArgumentException | ConcurrentModificationException) {
                return false;
            }
        });
    }

    public function verifyOverpaymentSources(EntityId $student, int $year, array $sources, string $mode = 'staff'): void
    {
        $scope = $this->overpaymentAuthority($student, $mode);
        PellOverpaymentRules::calculate($sources, PellOverpaymentRules::catalog($year));
        $budget = EligibilitySources::budget();
        $records = [];
        foreach ($sources['inventory'] as $position) {
            $record = $this->ledger->load(new EntityId($position['id']), $budget)
            ?? throw new CorruptHistoryException();
            $h = $record['history'][$position['version'] - 1] ?? throw new CorruptHistoryException();
            $d = $h['definition'];
            $this->binding($d, $scope);
            if (
                $d['year'] !== $year || $h['event_id'] !== $position['event_id'] ||
                LedgerSchema::hash($d) !== $position['source_hash']
            ) {
                throw new CorruptHistoryException();
            }
            $this->verifySources($d, $budget);
            $records[$record['id']] = ['id' => $record['id'], 'version' => $position['version'],
                'definition' => $d, 'history' => $record['history']];
        }
        if (
            LedgerSchema::hash($sources) !== LedgerSchema::hash(
                PellOverpaymentRules::sources($records, $sources['reviewed_on'])
            ) || $scope !== $this->overpaymentAuthority($student, $mode)
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function validateYearInput(array $input, string $reason): void
    {
        LedgerSchema::keys($input, ['year', 'source_id', 'anchor_id', 'inventory_hash',
            'reference', 'complete_qualified', 'qualified']);
        SapRules::text($reason, 1000, multiline: true);
        AttendanceCosts::text($input['reference'], 200);
        new EntityId($input['source_id']);
        new EntityId($input['anchor_id']);
        if (
            !is_int($input['year']) || $input['complete_qualified'] !== true || $input['qualified'] !== true ||
            !is_string($input['inventory_hash']) || preg_match('/^[a-f0-9]{64}$/D', $input['inventory_hash']) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }

    private function yearProposal(
        EntityId $student,
        array $input,
        string $reason,
        EntityId $actor,
        EntityId $operation
    ): array {
        $this->validateYearInput($input, $reason);
        $this->costAccess($actor, true);
        $scope = $this->scope($student, 'staff', $actor);
        $budget = EligibilitySources::budget();
        $inventory = $this->yearInventory($student, $input['year'], $scope, $budget);
        if (LedgerSchema::hash($inventory['inventory']) !== $input['inventory_hash']) {
            throw new ConcurrentModificationException();
        }
        $cases = PellYearReview::targets($inventory['records']);
        if ($input['anchor_id'] !== $cases[0]) {
            throw new ConcurrentModificationException();
        }
        $manifest = ['operation_id' => $operation->value, 'reference' => $input['reference'],
            'complete_qualified' => true, 'inventory' => $inventory['inventory'], 'case_ids' => $cases];
        $items = [];
        foreach ($cases as $id) {
            $record = $inventory['records'][$id];
            $definition = $this->recalculate($record, ['kind' => 'recalculate_pell',
                'source_id' => $input['source_id'], 'qualified' => true], $scope, $actor, $manifest, $budget);
            $items[] = ['id' => $id, 'version' => $record['version'], 'definition' => $definition,
                'basis_hash' => LedgerSchema::hash([$scope, $manifest]), 'input_hash' => LedgerSchema::hash($input)];
        }
        return ['student_id' => $student->value, 'input' => $input, 'reason' => $reason, 'items' => $items];
    }

    public function reviewYear(
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        $actor = $this->actor(write: true);
        return $this->transactions->run(function () use ($student, $input, $reason, $actor): array {
            $operation = EntityId::generate();
            $proposal = $this->yearProposal($student, $input, $reason, $actor, $operation);
            $this->audit->record($actor, 'aid_eligibility.year_reviewed', $student);
            $this->actor(write: true, expected: $actor);
            if (
                LedgerSchema::hash($proposal) !== LedgerSchema::hash(
                    $this->yearProposal($student, $input, $reason, $actor, $operation)
                )
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $proposal, 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'pell_year_recalculation',
                    'recalculate',
                    $student,
                    $actor,
                    $operation,
                    LedgerSchema::hash($proposal)
                )];
        });
    }

    private function acceptedYear(
        EntityId $student,
        array $input,
        string $reason,
        EntityId $actor,
        EntityId $operation,
        string $token,
        array $scope
    ): ?array {
        $anchor = new EntityId($input['anchor_id']);
        $record = $this->ledger->load($anchor) ?? throw new RecordNotFoundException();
        $this->binding($record['definition'], $scope);
        $child = PellYearReview::child($operation, $anchor);
        foreach ($record['history'] as $item) {
            if ($item['operation_id'] !== $child->value) {
                continue;
            }
            $manifest = $item['definition']['pell_review']['recalculation']['year_review'] ?? null;
            if ($manifest === null || $manifest['operation_id'] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $items = $saved = [];
            $budget = EligibilitySources::budget();
            foreach ($manifest['case_ids'] as $id) {
                $case = $this->ledger->load(new EntityId($id), $budget) ?? throw new CorruptHistoryException();
                $this->binding($case['definition'], $scope);
                $matching = array_values(array_filter($case['history'], static fn(array $h): bool =>
                    $h['operation_id'] === PellYearReview::child($operation, new EntityId($id))->value));
                $accepted = $matching[0] ?? throw new CorruptHistoryException();
                if (
                    count($matching) !== 1 || $accepted['actor_id'] !== $actor->value ||
                    $accepted['reason'] !== $reason || $accepted['input_hash'] !== LedgerSchema::hash($input)
                ) {
                    throw new AccessDeniedException();
                }
                $this->verifySources($accepted['definition'], $budget);
                $precedingPell = $case['history'][$accepted['version'] - 2]['definition']['pell_review'] ?? null;
                if (($precedingPell['institutional_correction'] ?? null) !== null) {
                    $this->schoolAccess($actor);
                }
                $items[] = ['id' => $id, 'version' => $accepted['version'] - 1,
                    'definition' => $accepted['definition'], 'basis_hash' => $accepted['basis_hash'],
                    'input_hash' => $accepted['input_hash']];
                $saved[] = ['id' => $id, 'version' => $accepted['version'], 'event_id' => $accepted['event_id']];
            }
            $proposal = ['student_id' => $student->value, 'input' => $input, 'reason' => $reason, 'items' => $items];
            $this->proof->validate(
                $token,
                'pell_year_recalculation',
                'recalculate',
                $student,
                $actor,
                $operation,
                LedgerSchema::hash($proposal),
                true
            );
            $this->actor(write: true, expected: $actor);
            $this->costAccess($actor, true);
            return ['items' => $saved];
        }
        return null;
    }

    public function confirmYear(
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmingYear($student, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back a confirmed year recalculation under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the operation was never confirmed.
     */
    public function confirmedYear(
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmingYear($student, $input, $reason, $operation, $token, true);
    }

    private function confirmingYear(
        EntityId $student,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->actor(write: true);
        $this->costAccess($actor, true);
        $this->validateYearInput($input, $reason);
        return $this->transactions->run(function () use (
            $student,
            $input,
            $reason,
            $operation,
            $token,
            $actor,
            $replay
        ): array {
            $this->roles->lock();
            $scope = $this->scope($student, 'staff', $actor);
            $this->people->lockPerson(new EntityId($scope['person_id']));
            $this->students->lock($student);
            $accepted = $this->acceptedYear($student, $input, $reason, $actor, $operation, $token, $scope);
            if ($accepted !== null) {
                return $accepted;
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Year recalculation not found.'));
            }
            $proposal = $this->yearProposal($student, $input, $reason, $actor, $operation);
            $this->proof->validate(
                $token,
                'pell_year_recalculation',
                'recalculate',
                $student,
                $actor,
                $operation,
                LedgerSchema::hash($proposal)
            );
            $periods = array_column(array_column($proposal['items'], 'definition'), 'period');
            $ids = array_values(array_unique(array_column($periods, 'id')));
            sort($ids, SORT_STRING);
            foreach ($ids as $id) {
                $this->ledger->records->lockTerm(new EntityId($id));
            }
            $saved = [];
            foreach ($proposal['items'] as $item) {
                $id = new EntityId($item['id']);
                $saved[] = $this->ledger->record(
                    $id,
                    $item['definition'],
                    $item['version'],
                    $item['basis_hash'],
                    $item['input_hash'],
                    new EventContext(
                        $actor,
                        $this->clock->now(),
                        PellYearReview::child($operation, $id),
                        reason: $reason
                    )
                );
                $this->audit->record($actor, 'aid_eligibility.recorded', $id);
            }
            $this->audit->record($actor, 'aid_eligibility.year_recalculated', $student);
            $this->actor(write: true, expected: $actor);
            $this->costAccess($actor, true);
            $this->proof->validate(
                $token,
                'pell_year_recalculation',
                'recalculate',
                $student,
                $actor,
                $operation,
                LedgerSchema::hash($proposal)
            );
            if ($this->scope($student, 'staff', $actor) !== $scope) {
                throw new ConcurrentModificationException();
            }
            $budget = EligibilitySources::budget();
            $after = $this->yearInventory($student, $input['year'], $scope, $budget);
            $manifest = $proposal['items'][0]['definition']['pell_review']['recalculation']['year_review'];
            $expected = array_column($manifest['inventory'], null, 'id');
            foreach ($proposal['items'] as $index => $item) {
                $id = $item['id'];
                $current = $after['records'][$id] ?? throw new CorruptHistoryException();
                $expected[$id] = ['id' => $id, 'version' => $saved[$index]['version'],
                    'event_id' => $saved[$index]['event_id'], 'source_hash' => LedgerSchema::hash($item['definition'])];
                $before = ['id' => $id, 'version' => $item['version'],
                    'definition' => $current['history'][$item['version'] - 1]['definition'],
                    'history' => $current['history']];
                $fresh = $this->recalculate($before, ['kind' => 'recalculate_pell',
                    'source_id' => $input['source_id'], 'qualified' => true], $scope, $actor, $manifest, $budget);
                if (LedgerSchema::hash($fresh) !== LedgerSchema::hash($item['definition'])) {
                    throw new ConcurrentModificationException();
                }
            }
            if (LedgerSchema::hash(array_values($expected)) !== LedgerSchema::hash($after['inventory'])) {
                throw new ConcurrentModificationException();
            }
            $this->actor(write: true, expected: $actor);
            $this->costAccess($actor, true);
            $this->proof->validate(
                $token,
                'pell_year_recalculation',
                'recalculate',
                $student,
                $actor,
                $operation,
                LedgerSchema::hash($proposal)
            );
            return ['items' => $saved];
        });
    }

    public function awardSourcesCurrent(
        EntityId $student,
        int $year,
        array $periods,
        string $mode = 'staff',
        bool $sameDay = true,
    ): bool {
        $scope = $this->overpaymentAuthority($student, $mode);
        return $this->transactions->run(function () use ($student, $year, $periods, $mode, $scope, $sameDay): bool {
            $budget = EligibilitySources::budget();
            foreach ($periods as $period) {
                $s = $period['source'];
                $record = $this->ledger->load(new EntityId($s['id']), $budget);
                if ($record === null || $record['version'] !== $s['version']) {
                    return false;
                }
                $d = $record['definition'];
                $this->binding($d, $scope);
                $this->verifySources($d, $budget);
                if (
                    $d['year'] !== $year || ($sameDay && $d['reviewed_on'] !== $this->clock->now()->format('Y-m-d')) ||
                    !$this->current($d, $scope, $sameDay)
                ) {
                    return false;
                }
                try {
                    $actual = \Domain\Aid\ValueObject\PellAwardRules::source($record);
                } catch (\InvalidArgumentException) {
                    return false;
                }
                if (LedgerSchema::hash($actual) !== LedgerSchema::hash($s)) {
                    return false;
                }
            }
            return $scope === $this->overpaymentAuthority($student, $mode);
        });
    }

    /** Restricted operational bridge from an actual coordinated calculation; grants no new payment authority. */
    public function paidRevisionSources(EntityId $student, int $year): array
    {
        $scope = $this->overpaymentAuthority($student);
        return $this->transactions->run(function () use ($student, $year, $scope): array {
            $this->roles->lock();
            $inventory = $this->yearInventory($student, $year, $scope, EligibilitySources::budget());
            if (!$this->yearCurrent($inventory, $scope)) {
                throw new ConcurrentModificationException(
                    trans('Coordinate the current complete annual recalculation first.')
                );
            }
            $sources = \Domain\Aid\ValueObject\PellPaidRevisionRules::calculations(
                $inventory['records'],
                $this->clock->now()->format('Y-m-d')
            );
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_paid_revision.calculations_read', $student);
            $after = $this->yearInventory($student, $year, $scope, EligibilitySources::budget());
            if (
                $scope !== $this->overpaymentAuthority($student) || !$this->yearCurrent($after, $scope) ||
                LedgerSchema::hash($sources) !== LedgerSchema::hash(
                    \Domain\Aid\ValueObject\PellPaidRevisionRules::calculations(
                        $after['records'],
                        $this->clock->now()->format('Y-m-d')
                    )
                )
            ) {
                throw new ConcurrentModificationException();
            }
            return $sources;
        });
    }

    public function verifyPaidRevisionSources(EntityId $student, int $year, #[\SensitiveParameter] array $sources): void
    {
        $scope = $this->overpaymentAuthority($student);
        \Domain\Aid\ValueObject\PellPaidRevisionRules::sources($sources);
        if ($sources['year'] !== $year) {
            throw new CorruptHistoryException();
        }
        $records = [];
        $budget = EligibilitySources::budget();
        foreach ($sources['inventory'] as $position) {
            $r = $this->ledger->load(new EntityId($position['id']), $budget) ?? throw new CorruptHistoryException();
            $h = $r['history'][$position['version'] - 1] ?? throw new CorruptHistoryException();
            $this->binding($h['definition'], $scope);
            $this->verifySources($h['definition'], $budget);
            if (
                $h['definition']['year'] !== $year || $h['event_id'] !== $position['event_id'] ||
                LedgerSchema::hash($h['definition']) !== $position['source_hash']
            ) {
                throw new CorruptHistoryException();
            }
            $records[$r['id']] = ['id' => $r['id'], 'version' => $position['version'],
                'definition' => $h['definition'], 'history' => array_slice($r['history'], 0, $position['version'])];
        }
        if (
            $scope !== $this->overpaymentAuthority($student) || LedgerSchema::hash($sources) !== LedgerSchema::hash(
                \Domain\Aid\ValueObject\PellPaidRevisionRules::calculations($records, $sources['reviewed_on'])
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function verifyUnpaidAward(EntityId $student, int $year, array $selections): array
    {
        \Domain\Aid\ValueObject\PellAwardRules::selections($selections);
        $scope = $this->overpaymentAuthority($student);
        $budget = EligibilitySources::budget();
        $positions = [];
        foreach ($selections as $selection) {
            $record = $this->ledger->load(new EntityId($selection['id']), $budget);
            if ($record === null) {
                throw new RecordNotFoundException();
            }
            $this->binding($record['definition'], $scope);
            if ($record['definition']['year'] !== $year) {
                throw new AccessDeniedException();
            }
            $last = $record['history'][count($record['history']) - 1];
            $positions[] = ['id' => $record['id'], 'version' => $record['version'],
                'event_id' => $last['event_id'], 'source_hash' => LedgerSchema::hash($record['definition'])];
            foreach (array_slice($record['history'], $selection['version'] - 1) as $item) {
                \Domain\Aid\ValueObject\PellAwardRules::unpaid($item['definition']);
            }
        }
        if ($scope !== $this->overpaymentAuthority($student)) {
            throw new ConcurrentModificationException();
        }
        return $positions;
    }

    public function awardChoices(EntityId $student, int $year): array
    {
        $scope = $this->overpaymentAuthority($student);
        return $this->transactions->run(function () use ($student, $year, $scope): array {
            $this->roles->lock();
            $inventory = $this->yearInventory($student, $year, $scope, EligibilitySources::budget());
            $items = [];
            foreach ($inventory['records'] as $record) {
                $d = $record['definition'];
                try {
                    $source = \Domain\Aid\ValueObject\PellAwardRules::source($record);
                    $sameDay = $d['reviewed_on'] === $this->clock->now()->format('Y-m-d');
                    $eligible = $sameDay && $this->current($d, $scope);
                } catch (\InvalidArgumentException) {
                    $source = null;
                    $eligible = false;
                }
                $items[] = ['id' => $record['id'], 'version' => $record['version'], 'summary' => self::summary($d),
                    'eligible' => $eligible && ($source['limit']['additional_minor'] ?? 0) > 0,
                    'additional_minor' => $source['limit']['additional_minor'] ?? null,
                    'quantum_minor' => $source['limit']['quantum_minor'] ?? null];
            }
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_award.choices_read', $student);
            $after = $this->yearInventory($student, $year, $scope, EligibilitySources::budget());
            if (
                $scope !== $this->overpaymentAuthority($student) || LedgerSchema::hash($inventory['inventory']) !==
                LedgerSchema::hash($after['inventory'])
            ) {
                throw new ConcurrentModificationException();
            }
            return $items;
        });
    }

    /** Internal award basis port. Owner callers may use it only for verification and curated summaries. */
    public function awardSources(
        EntityId $student,
        int $year,
        array $selections,
        bool $current = true,
        string $mode = 'staff',
    ): array {
        \Domain\Aid\ValueObject\PellAwardRules::selections($selections);
        $scope = $this->overpaymentAuthority($student, $mode);
        return $this->transactions->run(function () use ($student, $year, $selections, $current, $mode, $scope): array {
            $this->roles->lock();
            $budget = EligibilitySources::budget();
            $periods = [];
            foreach ($selections as $selection) {
                $record = $this->ledger->load(new EntityId($selection['id']), $budget)
                    ?? throw new RecordNotFoundException();
                $item = $record['history'][$selection['version'] - 1] ?? throw new RecordNotFoundException();
                $d = $item['definition'];
                $this->binding($d, $scope);
                if ($d['year'] !== $year) {
                    throw new AccessDeniedException();
                }
                $this->verifySources($d, $budget);
                if (
                    $current && ($record['version'] !== $selection['version'] ||
                    $d['reviewed_on'] !== $this->clock->now()->format('Y-m-d') || !$this->current($d, $scope))
                ) {
                    throw new ConcurrentModificationException(
                        trans('Refresh the actual Pell eligibility and payment-limit review first.')
                    );
                }
                $selected = array_replace($record, ['definition' => $d, 'version' => $selection['version']]);
                $periods[] = ['source' => \Domain\Aid\ValueObject\PellAwardRules::source($selected),
                    'amount_minor' => $selection['amount_minor']];
            }
            \Domain\Aid\ValueObject\PellAwardRules::total($periods);
            if ($mode === 'staff') {
                $this->audit->record(new EntityId($scope['actor_id']), 'pell_award.sources_read', $student);
            }
            if ($scope !== $this->overpaymentAuthority($student, $mode)) {
                throw new ConcurrentModificationException();
            }
            return $periods;
        });
    }

    private function verifySources(#[\SensitiveParameter] array $definition, ?HistoryReadBudget $budget = null): void
    {
        $budget ??= EligibilitySources::budget();
        $this->sources->verify($definition, $budget);
        (new PellCostHistory($this->ledger))->verify($definition, $budget);
    }

    private function current(
        #[\SensitiveParameter] array $definition,
        #[\SensitiveParameter] array $scope,
        bool $sameDay = true
    ): bool {
        $costHistory = $definition['pell_review']['cost_review']['less_half']['history']['institution'] ?? null;
        if ($costHistory !== null) {
            $target = EligibilityLedger::id(
                new EntityId($definition['pursuit_id']),
                $definition['year'],
                new EntityId($definition['period']['id'])
            );
            try {
                $actual = (new PellCostHistory($this->ledger))->capture($scope, $target);
            } catch (\InvalidArgumentException) {
                return false;
            }
            if (PellCostHistory::claimsHash($costHistory) !== PellCostHistory::claimsHash($actual)) {
                return false;
            }
        }
        if (
            $definition['rules']['edition'] !== EligibilityRules::catalog($definition['year'])['edition'] ||
            (($definition['pell_review'] ?? null) !== null &&
                $definition['pell_review']['rules']['edition'] !== PellReview::catalog($definition['year'])['edition'])
        ) {
            return false;
        }
        if (($definition['pell_review']['recalculation'] ?? null) !== null) {
            return false;
        }
        $payment = $definition['pell_review']['payment_review'] ?? null;
        if (
            $payment !== null && (($sameDay && $definition['reviewed_on'] !== $this->clock->now()->format('Y-m-d')) ||
                $payment['rules']['edition'] !== PellPaymentLimits::catalog(
                    $definition['year'],
                    $payment['scope']
                )['edition'])
        ) {
            return false;
        }
        $term = $definition['pell_review']['term_review'] ?? null;
        if ($term !== null && $term['rules']['edition'] !== PellTermAward::catalog($definition['year'])['edition']) {
            return false;
        }
        $scheduled = $definition['pell_review']['scheduled_review'] ?? null;
        $costs = $definition['pell_review']['cost_review'] ?? null;
        if ($costs !== null && $costs['edition'] !== PellCosts::catalog($definition['year'])['edition']) {
            return false;
        }
        if (
            $scheduled !== null && $scheduled['rules']['edition'] !==
                PellScheduledAward::catalog($definition['year'])['edition']
        ) {
            return false;
        }
        if (
            LedgerSchema::hash($definition['program']) !== LedgerSchema::hash(
                $this->students->program(new EntityId($definition['program']['id']))
            ) || LedgerSchema::hash($definition['period']) !== LedgerSchema::hash(
                $this->ledger->records->term(new EntityId($definition['period']['id']))
            )
        ) {
            return false;
        }
        return $this->sources->current($definition, $scope);
    }

    private static function summary(array $definition): array
    {
        $summary = array_intersect_key($definition, array_flip([
            'year', 'program', 'period', 'outcome', 'reviewed_on', 'owner_message', 'voided', 'action_on',
        ]));
        $summary['pell_outcome'] = $definition['pell_review']['outcome'] ?? null;
        $school = $definition['pell_review']['institutional_correction'] ?? null;
        if ($school !== null) {
            $summary['pell_school_status'] = $school['result']['status'];
            $summary['pell_school_reviewed_on'] = $school['reviewed_on'];
        }
        $payment = $definition['pell_review']['payment_reconciliation'] ?? null;
        if ($payment !== null) {
            $summary['pell_payment_status'] = $payment['result']['status'];
            $summary['pell_payment_reviewed_on'] = $payment['reviewed_on'];
        }
        if (($definition['pell_review']['recalculation'] ?? null) !== null) {
            $summary['pell_recalculated_on'] = $definition['pell_review']['recalculation']['reviewed_on'];
            $annual = $definition['pell_review']['recalculation']['annual_outcome'] ?? null;
            if ($annual !== null) {
                $summary['pell_calculation_outcome'] = $annual['result']['status'];
            }
        }
        return $summary;
    }

    public function show(EntityId $id, string $mode = 'staff', ?int $version = null, int $before = 65): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($id, $mode, $version, $before, $actor): array {
            $this->roles->lock();
            $record = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $scope = $this->scope(new EntityId($record['definition']['student_id']), $mode, $actor);
            $this->binding($record['definition'], $scope);
            $selected = $version ?? $record['version'];
            $item = $record['history'][$selected - 1] ?? throw new RecordNotFoundException();
            $definition = $item['definition'];
            $this->verifySources($definition, EligibilitySources::budget());
            $history = array_values(array_filter(
                array_reverse($record['history']),
                static fn(array $row): bool => $row['version'] < $before
            ));
            $more = count($history) > 10;
            $history = array_slice($history, 0, 10);
            $result = [
                'id' => $id->value, 'version' => $record['version'], 'selected_version' => $selected,
                'summary' => self::summary($definition),
                'sources_current' => $selected === $record['version'] && $this->current($definition, $scope),
                'history' => array_map(static fn(array $row): array => [
                    'version' => $row['version'], 'recorded_at' => $row['recorded_at'],
                    'summary' => self::summary($row['definition']),
                ], $history),
                'next_before' => $more ? $history[count($history) - 1]['version'] : null,
                'today' => $this->clock->now()->format('Y-m-d'),
            ];
            if ($mode === 'staff') {
                $result += ['definition' => $definition, 'actor_id' => $item['actor_id'],
                    'reason' => $item['reason'], 'blockers' => EligibilityRules::blockers($definition),
                    'pell_blockers' => ($definition['pell_review'] ?? null) === null ? []
                        : PellReview::blockers($definition['pell_review'])];
                $this->audit->record($actor, 'aid_eligibility.read', $id);
            }
            $costs = $definition['pell_review']['cost_review'] ?? null;
            if ($costs !== null) {
                if ($mode === 'owner') {
                    $result['pell_cost'] = PellCosts::visible($costs);
                } else {
                    try {
                        $this->costAccess($actor);
                    } catch (AccessDeniedException) {
                        unset(
                            $result['definition']['pell_review']['cost_review'],
                            $result['definition']['pell_review']['scheduled_review'],
                            $result['definition']['pell_review']['term_review'],
                            $result['definition']['pell_review']['payment_review'],
                            $result['definition']['pell_review']['recalculation'],
                            $result['definition']['pell_review']['payment_reconciliation'],
                            $result['definition']['pell_review']['institutional_correction']
                        );
                        $result['cost_restricted'] = true;
                    }
                }
            }
            if ($mode === 'owner' && ($definition['pell_review']['scheduled_review'] ?? null) !== null) {
                $result['pell_scheduled'] = PellScheduledAward::visible($definition['pell_review']['scheduled_review']);
            }
            if ($mode === 'owner' && ($definition['pell_review']['term_review'] ?? null) !== null) {
                $result['pell_term'] = PellTermAward::visible($definition['pell_review']['term_review']);
            }
            if ($mode === 'owner' && ($definition['pell_review']['payment_review'] ?? null) !== null) {
                $result['pell_payment'] = PellPaymentLimits::visible($definition['pell_review']['payment_review']);
            }
            $this->actor($mode, expected: $actor);
            $this->scope(new EntityId($record['definition']['student_id']), $mode, $actor);
            return $result;
        });
    }

    public function index(EntityId $student, ?EntityId $after = null, string $mode = 'staff'): array
    {
        $actor = $this->actor($mode);
        return $this->transactions->run(function () use ($student, $after, $mode, $actor): array {
            $this->roles->lock();
            $scope = $this->scope($student, $mode, $actor);
            $rows = $this->ledger->records->page($student, $after);
            $more = count($rows) > 20;
            $items = [];
            $budget = EligibilitySources::budget();
            foreach (array_slice($rows, 0, 20) as $row) {
                $record = $this->ledger->load(new EntityId($row['id']), $budget) ?? throw new CorruptHistoryException();
                $this->binding($record['definition'], $scope);
                $items[] = ['id' => $record['id'], 'version' => $record['version'],
                    'summary' => self::summary($record['definition'])];
            }
            $this->actor($mode, expected: $actor);
            $this->scope($student, $mode, $actor);
            return ['items' => $items, 'next_after' => $more ? $items[count($items) - 1]['id'] : null,
                'years' => $mode === 'staff' ? EligibilityRules::years() : [],
                'calculation_years' => array_values(array_filter(
                    PellAwardYearCatalog::years(),
                    static fn(int $year): bool => PellAwardYearCatalog::forYear($year)
                        ['calculations_available']
                ))];
        });
    }

    public function choices(EntityId $student, string $kind, int $year, ?EntityId $after = null): array
    {
        $actor = $this->actor();
        EligibilityRules::catalog($year);
        return $this->transactions->run(function () use ($student, $kind, $year, $after, $actor): array {
            $scope = $this->scope($student, 'staff', $actor);
            if ($kind === 'prior_terms') {
                $this->costAccess($actor);
                $rows = $this->ledger->records->page($student, $after);
                $more = count($rows) > 20;
                $items = [];
                $budget = EligibilitySources::budget();
                foreach (array_slice($rows, 0, 20) as $row) {
                    $record = $this->ledger->load(new EntityId($row['id']), $budget)
                        ?? throw new CorruptHistoryException();
                    $this->binding($record['definition'], $scope);
                    $d = $record['definition'];
                    if (
                        $d['year'] === $year && !$d['voided'] && $d['outcome'] === 'clear' &&
                        ($d['pell_review']['term_review'] ?? null) !== null
                    ) {
                        $items[] = ['id' => $record['id'], 'version' => $record['version'],
                            'pursuit_id' => $d['pursuit_id'], 'summary' => self::summary($d)];
                    }
                }
                $this->audit->record($actor, 'aid_eligibility.prior_choices_read', $student);
                $this->costAccess($actor);
                $this->actor(expected: $actor);
                $this->scope($student, 'staff', $actor);
                return ['items' => $items, 'next_after' => $more ? $rows[19]['id'] : null];
            }
            if ($kind === 'pursuits') {
                $rows = $this->students->assignments($student, $after, 21);
                $items = [];
                foreach ($rows as $row) {
                    $assignment = $this->students->assignment(new EntityId($row['id']));
                    $program = $this->students->program($assignment->programId);
                    $items[] = ['id' => $assignment->id->value, 'program' => $program, 'status' => $assignment->status];
                }
            } elseif ($kind === 'terms') {
                $items = $this->ledger->records->terms($year, $after);
            } elseif ($kind === 'isir') {
                $items = $this->sources->isirChoices($scope, $year, $after);
            } else {
                throw new \InvalidArgumentException();
            }
            $more = count($items) > 20;
            $items = array_slice($items, 0, 20);
            $this->actor(expected: $actor);
            $this->scope($student, 'staff', $actor);
            return ['items' => $items, 'next_after' => $more ? $items[count($items) - 1]['id'] : null];
        });
    }

    public function context(EntityId $student, int $year, EntityId $pursuit, EntityId $period, EntityId $source): array
    {
        $actor = $this->actor();
        return $this->transactions->run(function () use ($student, $year, $pursuit, $period, $source, $actor): array {
            $this->roles->lock();
            $this->actor(expected: $actor);
            $scope = $this->scope($student, 'staff', $actor);
            $sources = $this->sources->capture([
                'pursuit_id' => $pursuit->value, 'source_id' => $source->value, 'year' => $year,
            ], $scope);
            $id = EligibilityLedger::id($pursuit, $year, $period);
            $old = $this->ledger->load($id);
            if ($old !== null) {
                $this->binding($old['definition'], $scope);
            }
            $result = [
                'id' => $id->value, 'version' => $old['version'] ?? 0, 'rules' => EligibilityRules::catalog($year),
                'pell_rules' => PellReview::catalog($year),
                'cost_rules' => PellCosts::catalog($year),
                'capabilities' => PellAwardYearCatalog::forYear($year),
                'program' => $this->students->program(new EntityId($sources['pursuit']['program_id'])),
                'period' => $this->ledger->records->term($period),
                'sources' => $sources, 'today' => $this->clock->now()->format('Y-m-d'),
            ];
            if ($result['capabilities']['calculations_available']) {
                try {
                    $this->costAccess($actor);
                    $scheduledSource = $this->sources->scheduledSource($sources['isir']);
                    $this->audit->record($actor, 'aid_eligibility.calculation_source_read', $id);
                    $this->costAccess($actor);
                    $result['scheduled_source'] = $scheduledSource;
                } catch (AccessDeniedException) {
                    // General evidence readers do not receive additional calculation sources.
                }
            }
            $this->audit->record($actor, 'aid_eligibility.context_read', $id);
            $this->actor(expected: $actor);
            $afterScope = $this->scope($student, 'staff', $actor);
            $afterSources = $this->sources->capture([
                'pursuit_id' => $pursuit->value, 'source_id' => $source->value, 'year' => $year,
            ], $afterScope);
            $after = $this->ledger->load($id);
            if (
                $scope !== $afterScope || LedgerSchema::hash($sources) !== LedgerSchema::hash($afterSources) ||
                ($old['version'] ?? 0) !== ($after['version'] ?? 0) ||
                LedgerSchema::hash($result['program']) !== LedgerSchema::hash(
                    $this->students->program(new EntityId($afterSources['pursuit']['program_id']))
                ) || LedgerSchema::hash($result['period']) !== LedgerSchema::hash($this->ledger->records->term($period))
            ) {
                throw new ConcurrentModificationException();
            }
            if (array_key_exists('scheduled_source', $result)) {
                $this->costAccess($actor);
                if (
                    LedgerSchema::hash($result['scheduled_source']) !== LedgerSchema::hash(
                        $this->sources->scheduledSource($afterSources['isir'])
                    )
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            return $result;
        });
    }
}
