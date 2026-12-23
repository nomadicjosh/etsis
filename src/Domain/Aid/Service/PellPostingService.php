<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Repository\PellPostingChoices;
use Domain\Aid\ValueObject\PellCashRules;
use Domain\Aid\ValueObject\PellFinancialActions;
use Domain\Aid\ValueObject\PellReceipt;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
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

/** Actual Pell account credits and balanced journals. No provider/bank call occurs in this transaction. */
final readonly class PellPostingService
{
    public function __construct(
        private PellAwardLedger $awards,
        private PellAwardService $authorizations,
        private PellInstitutionPolicy $institution,
        private EligibilityService $eligibility,
        private PellFederalFence $fence,
        private PellCashPaymentLedger $cashPayments,
        private PellPostingChoices $choices,
        private AccountRepository $accounts,
        private LedgerControl $control,
        private \Domain\Admissions\Repository\AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function authority(EntityId $student): array
    {
        $scope = $this->authorizations->exchangeAuthority($student);
        foreach (['sis:aid:disburse', 'sis:finance:post', 'sis:finance:ledger'] as $duty) {
            if (
                $this->access->requirePermission($duty)->value !== $scope['actor_id'] ||
                !$this->roles->allows($scope['actor_id'], $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        return $scope;
    }

    private function lock(EntityId $student): array
    {
        $this->roles->lock();
        $scope = $this->authority($student);
        $this->people->lockPerson(new EntityId($scope['person_id']));
        $this->students->lock($student);
        $this->control->records->lock();
        return $scope;
    }

    private function sources(EntityId $student, #[\SensitiveParameter] array $record): array
    {
        $d = $record['definition'];
        if ($d['paid_revision'] !== null) {
            throw new ConcurrentModificationException(
                trans('Resolve the recorded paid-award revision before additional Pell credits.')
            );
        }
        $cashRoots = $this->cashPayments->forAward($record);
        $hasCod = array_any($cashRoots, static fn(array $cash): bool => $cash['state']['cod_reconciliations'] !== []);
        $codPeers = $this->fence->inspect($record);
        $hasFederalQualifications = array_any($codPeers, static fn(array $p): bool =>
            $p['state']['web_responses'] !== [] || $p['state']['correction_reconciliations'] !== []);
        $codInventory = ($hasCod || $hasFederalQualifications)
        ? (new PellDisbursementSources(
            $this->accounts,
            $this->control,
            $this->cashPayments
        ))->capture($record)['items'] : [];
        if ($hasFederalQualifications && !PellFederalReportChain::financialCurrent($codPeers, $codInventory)) {
            throw new ConcurrentModificationException(
                trans('Reconcile current federal checkpoints and genuine net credits before disbursement.')
            );
        }
        foreach ($cashRoots as $cash) {
            (new PellCashAccounting($this->accounts, $this->control))->account($cash);
            if (
                $cash['state']['status'] === 'program_returned_cod_reconciled' &&
                !PellReturnCodSources::allCurrent($cash, $codPeers, $codInventory)
            ) {
                throw new ConcurrentModificationException(
                    trans('Reconcile the changed COD program-return records before disbursement.')
                );
            }
            if (
                in_array(
                    $cash['state']['status'],
                    ['reconciliation_required', 'restored_pending_resolution', 'unclaimed_pending_return',
                        'program_return_bank_reconciliation',
                        'program_returned_pending_cod'],
                    true
                )
            ) {
                throw new ConcurrentModificationException(trans('Reconcile the known failed recipient payment first.'));
            }
        }
        if (
            $d['cancelled'] ||
            LedgerSchema::hash($d['institution']) !== LedgerSchema::hash($this->institution->forYear($d['year'])) ||
            !$this->eligibility->awardSourcesCurrent($student, $d['year'], $d['periods'], sameDay: false)
        ) {
            throw new ConcurrentModificationException(trans(
                'Review the current approved Pell sources before disbursement.'
            ));
        }
        if ($this->fence->hasExceptions($record)) {
            throw new ConcurrentModificationException(trans('Reconcile the known federal exception before ' .
                'disbursement.'));
        }
        $book = $this->control->book('USD') ?? throw new \InvalidArgumentException(
            trans('Configure protected student accounting before a Pell account credit.')
        );
        $this->control->assertActive($book);
        $date = $this->clock->now()->setTimezone(new DateTimeZone($book['definition']['timezone']))->format('Y-m-d');
        $mapping = $this->control->accounting('USD', $date);
        $period = $this->control->period($mapping['period_id']);
        return ['book_id' => $book['id'], 'book_position' => $book['position'], 'book_event_id' => $book['event_id'],
            'period_id' => $period['id'], 'period_position' => $period['position'],
            'timezone' => $book['definition']['timezone'], 'date' => $date];
    }

    private function contextRecord(EntityId $student, int $year, #[\SensitiveParameter] array $scope): array
    {
        $r = $this->awards->load(PellAwardLedger::id($student, $year)) ?? throw new RecordNotFoundException();
        if ($r['definition']['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        if ($r['version'] >= 64) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException(
                trans('Resolve the bounded Pell history before another financial action.')
            );
        }
        return $r;
    }

    private function contextCurrent(
        EntityId $student,
        #[\SensitiveParameter] array $r,
        #[\SensitiveParameter] array $scope,
        array $accounting,
    ): void {
        $current = $this->awards->load(new EntityId($r['id']));
        if (
            $scope !== $this->authority($student) || $current === null ||
            $current['version'] !== $r['version'] ||
            LedgerSchema::hash($current['definition']) !== LedgerSchema::hash($r['definition']) ||
            LedgerSchema::hash($this->sources($student, $current)) !== LedgerSchema::hash($accounting)
        ) {
            throw new ConcurrentModificationException();
        }
    }

    private function counterpartPage(?EntityId $after = null): array
    {
        $rows = $this->choices->counterparts($after);
        $more = count($rows) > 20;
        $items = array_slice($rows, 0, 20);
        return ['items' => $items, 'next_after' => $more ? $items[19]['id'] : null];
    }

    private function accountRouting(
        EntityId $student,
        #[\SensitiveParameter] array $definition,
        #[\SensitiveParameter] array $period,
    ): ?array {
        $routing = $this->choices->account($student, new EntityId($period['source']['period_id']));
        foreach ($definition['financial_actions'] as $action) {
            if (
                $action['source_id'] === $period['source']['id'] &&
                ($routing === null || $routing['id'] !== $action['account_id'])
            ) {
                throw new CorruptHistoryException();
            }
        }
        return $routing;
    }

    public function counterparts(EntityId $student, ?EntityId $after = null): array
    {
        return $this->transactions->run(function () use ($student, $after): array {
            $scope = $this->lock($student);
            $result = $this->counterpartPage($after);
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_disbursement.choices_read', $student);
            if ($scope !== $this->authority($student)) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    public function context(EntityId $student, int $year): array
    {
        return $this->transactions->run(function () use ($student, $year): array {
            $scope = $this->lock($student);
            $r = $this->contextRecord($student, $year, $scope);
            $accounting = $this->sources($student, $r);
            $rules = PellCashRules::catalog($year);
            $periods = [];
            foreach ($r['definition']['periods'] as $period) {
                $source = $period['source'];
                $account = $this->accountRouting($student, $r['definition'], $period);
                $remaining = $period['amount_minor'] - PellFinancialActions::paid($r['definition'], $source['id']);
                $earliest = PellCashRules::earliestCreditTermDate($source['starts_on'], $rules);
                $issue = match (true) {
                    $remaining === 0 => 'fully_credited',
                    $accounting['date'] < $earliest || $accounting['date'] > $source['ends_on'] => 'outside_timing',
                    $account === null => 'missing_account',
                    $account['currency'] !== 'USD' => 'currency',
                    default => null,
                };
                $periods[] = ['source_id' => $source['id'], 'starts_on' => $source['starts_on'],
                    'ends_on' => $source['ends_on'], 'remaining_minor' => $remaining, 'issue' => $issue];
            }
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_disbursement.context_read',
                new EntityId($r['id'])
            );
            $this->contextCurrent($student, $r, $scope, $accounting);
            return ['version' => $r['version'], 'annual_minor' => $r['definition']['total_minor'],
                'posted_on' => $accounting['date'], 'timezone' => $accounting['timezone'], 'periods' => $periods,
                'counterparts' => $this->counterpartPage()];
        });
    }

    public function cashContext(EntityId $student, int $year, EntityId $sourceId): array
    {
        return $this->transactions->run(function () use ($student, $year, $sourceId): array {
            $scope = $this->lock($student);
            $r = $this->contextRecord($student, $year, $scope);
            $accounting = $this->sources($student, $r);
            $period = array_find($r['definition']['periods'], static fn(array $p): bool =>
                $p['source']['id'] === $sourceId->value) ?? throw new RecordNotFoundException();
            $routing = $this->accountRouting($student, $r['definition'], $period)
                ?? throw new RecordNotFoundException(trans(
                    'Open the actual student account for this payment period first.'
                ));
            $account = $this->accounts->get(new AccountId($routing['id']), new HistoryReadBudget());
            if (
                $account->studentId()->value !== $student->value ||
                $account->termId()->value !== $period['source']['period_id'] ||
                $account->balance()->currency !== 'USD' || $routing['currency'] !== 'USD'
            ) {
                throw new CorruptHistoryException();
            }
            $entries = [];
            foreach ($account->entries() as $entry) {
                if (
                    $entry['reversed'] || isset($entry['corrected_by_operation_id']) ||
                    $entry['type'] === 'charge_credit' || isset($entry['pell_cash_restoration_id']) ||
                    isset($entry['pell_cash_check_void_id']) ||
                    isset($entry['pell_program_return_id'])
                ) {
                    continue;
                }
                $known = isset($entry['pell_award_id']) ? true :
                    ((isset($entry['aid_package_id']) || isset($entry['payment_origin'])) ? false : null);
                $entries[] = ['id' => $entry['operation_id'], 'type' => $entry['type'], 'minor' => $entry['minor'],
                    'net_minor' => $entry['remaining_charge_minor'] ??
                        ($entry['minor'] - ($entry['pell_returned_minor'] ?? $entry['returned_minor'] ?? 0)),
                    'known_title_iv' => $entry['type'] === 'charge' ? null : $known];
            }
            $lots = [];
            $previous = $this->cashPayments->position($r, $routing['id']);
            if ($previous !== null) {
                    $lots = array_map(static fn(array $lot): array => array_intersect_key(
                        $lot,
                        array_flip(['id', 'created_on', 'outstanding_minor', 'due_on'])
                    ), $previous['cash_after']['lots']);
            }
            if ($account->playhead() >= 2000 || count($entries) + count($lots) + 1 > PellCashRules::MAX_ITEMS) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException(
                    trans('Resolve the bounded account and cash inventory before another Pell credit.')
                );
            }
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_disbursement.cash_read',
                new EntityId($r['id'])
            );
            $this->contextCurrent($student, $r, $scope, $accounting);
            $actual = $this->accounts->get(new AccountId($routing['id']), new HistoryReadBudget());
            if (
                $actual->playhead() !== $account->playhead() ||
                LedgerSchema::hash($actual->entries()) !== LedgerSchema::hash($account->entries())
            ) {
                throw new ConcurrentModificationException();
            }
            return ['version' => $r['version'], 'account_id' => $routing['id'],
                'account_version' => $account->playhead(), 'balance_minor' => $account->balance()->minor,
                'entries' => $entries, 'lots' => $lots];
        });
    }

    private static function inputHash(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
    ): string {
        return LedgerSchema::hash([$student->value, $year, $version, $accountVersion, $input]);
    }

    private function proposal(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
    ): array {
        $scope = $this->authority($student);
        SapRules::text($reason, 1000, multiline: true);
        LedgerSchema::keys($input, [
            'account_id', 'source_id', 'amount_minor', 'counterpart_id', 'notice', 'funding_reference',
            'requirements_reference', 'qualifications', 'cash',
        ]);
        if (!is_int($input['amount_minor']) || $input['amount_minor'] < 1 || $input['amount_minor'] > 99999999) {
            throw new \InvalidArgumentException(trans(
                'Use an exact positive approved Pell amount in USD minor units.'
            ));
        }
        $id = PellAwardLedger::id($student, $year);
        $r = $this->awards->load($id) ?? throw new RecordNotFoundException();
        if ($r['version'] !== $version || $version < 1 || $version >= 64 || $accountVersion < 1) {
            throw new ConcurrentModificationException();
        }
        if ($accountVersion >= 2000) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException(
                trans('Resolve the bounded student-account history before another Pell credit.')
            );
        }
        $d = $r['definition'];
        if ($d['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        $period = array_find($d['periods'], static fn(array $p): bool => $p['source']['id'] === $input['source_id'])
        ?? throw new \InvalidArgumentException();
        $routing = $this->accountRouting($student, $d, $period);
        if ($routing === null || $routing['id'] !== $input['account_id']) {
            throw new AccessDeniedException();
        }
        $account = $this->accounts->get(new AccountId($input['account_id']), new HistoryReadBudget());
        if (
            $account->studentId()->value !== $student->value ||
            $account->termId()->value !== $period['source']['period_id'] ||
            $account->balance()->currency !== 'USD' || $routing['currency'] !== 'USD'
        ) {
            throw new AccessDeniedException();
        }
        if ($account->playhead() !== $accountVersion) {
            throw new ConcurrentModificationException();
        }
        $accounting = $this->sources($student, $r);
        $date = $accounting['date'];
        unset($accounting['date']);
        $target = $this->control->records->account($input['counterpart_id']);
        if ($target === null || $target['kind'] !== 'liability' || $target['currency'] !== 'USD') {
            throw new \InvalidArgumentException(trans('Select the institution-approved Pell liability counterpart.'));
        }
        $cash = PellCashSources::input($account, $input['cash'], $period, $date);
        $rules = PellCashRules::catalog($year);
        $beforeCash = PellCashRules::position($cash, $rules);
        if ((string) $account->balance()->minor !== $beforeCash['account_balance_minor']) {
            throw new CorruptHistoryException();
        }
        $previous = $this->cashPayments->position($r, $input['account_id']);
        if ($previous !== null) {
            PellCashSources::retainLots($previous['cash_after'], $beforeCash);
        }
        $action = ['id' => $operation->value, 'source_id' => $input['source_id'], 'account_id' => $input['account_id'],
            'authorization' => \Domain\Aid\ValueObject\PellCreditAuthorization::capture($r, $input['source_id']),
            'account_position' => $accountVersion, 'amount_minor' => $input['amount_minor'],
            'counterpart' => array_intersect_key($target, array_flip(['id', 'code', 'title'])), 'posted_on' => $date,
            'cod_reporting_due_on' => PellCashRules::codReportingDueOn($date, $rules),
            'notice' => $input['notice'], 'funding_reference' => $input['funding_reference'],
            'requirements_reference' => $input['requirements_reference'], 'qualifications' => $input['qualifications'],
            'accounting' => $accounting, 'cash_input' => $cash, 'cash_before' => $beforeCash, 'cash_rules' => $rules];
        $action['cash_after'] = PellFinancialActions::afterCash($action);
        $after = $d;
        $after['financial_actions'][] = $action;
        \Domain\Aid\ValueObject\PellAwardRules::transition($d, $after, 'disburse');
        if (
            $action['notice']['sent_at'] !== null &&
            new \DateTimeImmutable($action['notice']['sent_at']) > $this->clock->now()
        ) {
            throw new \InvalidArgumentException(trans('Verify actual notice dispatch before the Pell disbursement.'));
        }
        // The same balance/capture constraints apply to the actual write and a proposed credit.
        $trial = clone $account;
        $trial->post(
            PellReceipt::forAction($operation),
            EntryType::Payment,
            new Money($input['amount_minor'], 'USD'),
            new EntityId($scope['actor_id']),
            source: new PellReceipt([
                'award_id' => $id->value, 'event_id' => $operation->value, 'action_id' => $operation->value,
                'source_id' => $input['source_id'], 'account_id' => $input['account_id'],
                'minor' => $input['amount_minor'],
                'currency' => 'USD', 'counterpart' => $action['counterpart'], 'posted_on' => $date,
            ])->accountSource()
        );
        $trial->assertCaptureBudget();
        $p = ['id' => $id->value, 'version' => $version, 'action' => $action, 'reason' => $reason,
            'basis_hash' => LedgerSchema::hash([$scope, $d, $account->entries(), $accounting]),
            'input_hash' => self::inputHash($student, $year, $version, $accountVersion, $input)];
        return ['proposal' => $p, 'definition' => $after, 'account' => $account, 'scope' => $scope,
            'entries_hash' => LedgerSchema::hash($account->entries()), 'balance_minor' => $account->balance()->minor];
    }

    public function review(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason
        ): array {
            $scope = $this->lock($student);
            $operation = EntityId::generate();
            $r = $this->proposal($student, $year, $version, $accountVersion, $input, $reason, $operation);
            $p = $r['proposal'];
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_disbursement.reviewed',
                new EntityId($p['id'])
            );
            $after = $this->proposal($student, $year, $version, $accountVersion, $input, $reason, $operation);
            if (
                $scope !== $this->authority($student) ||
                LedgerSchema::hash($p) !== LedgerSchema::hash($after['proposal'])
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => array_replace($p, ['action' => array_diff_key(
                $p['action'],
                ['cash_input' => true, 'authorization' => true]
            )]),
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_disbursement',
                    'disburse',
                    new EntityId($p['id']),
                    new EntityId($scope['actor_id']),
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirm(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming(
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token,
            false,
        );
    }

    /** Reads back a confirmed operation by its id; records no new fact and throws when none was recorded. */
    public function confirmed(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $year, $version, $accountVersion, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $scope = $this->lock($student);
            $id = PellAwardLedger::id($student, $year);
            $record = $this->awards->load($id) ?? throw new RecordNotFoundException();
            if ($record['definition']['person_id'] !== $scope['person_id']) {
                throw new AccessDeniedException();
            }
            $actor = new EntityId($scope['actor_id']);
            foreach ($record['history'] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $item['kind'] !== 'disburse' || $item['version'] !== $version + 1 ||
                    $item['actor_id'] !== $actor->value || $item['reason'] !== $reason ||
                    $item['input_hash'] !== self::inputHash($student, $year, $version, $accountVersion, $input)
                ) {
                    throw new AccessDeniedException();
                }
                $actions = $item['definition']['financial_actions'];
                $action = $actions[count($actions) - 1];
                $p = ['id' => $id->value, 'version' => $version, 'action' => $action, 'reason' => $reason,
                    'basis_hash' => $item['basis_hash'], 'input_hash' => $item['input_hash']];
                $this->proof->validate(
                    $token,
                    'pell_disbursement',
                    'disburse',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $account = $this->accounts->get(new AccountId($action['account_id']), new HistoryReadBudget());
                $entry = $account->entry(PellReceipt::forAction($operation));
                if (
                    $entry === null || ($entry['pell_award_id'] ?? null) !== $id->value ||
                    $entry['minor'] !== $action['amount_minor'] || $account->studentId()->value !== $student->value
                ) {
                    throw new CorruptHistoryException();
                }
                $this->control->sourceBasis($action['account_id'], PellReceipt::forAction($operation)->value, 'USD');
                $this->audit->record($actor, 'pell_disbursement.receipt_read', $id);
                if ($scope !== $this->authority($student)) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $id->value, 'version' => $item['version'], 'event_id' => $item['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->proposal($student, $year, $version, $accountVersion, $input, $reason, $operation);
            $p = $r['proposal'];
            $this->proof->validate(
                $token,
                'pell_disbursement',
                'disburse',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            $context = new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason);
            $saved = $this->awards->record(
                $id,
                $r['definition'],
                'disburse',
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                $context
            );
            $action = $p['action'];
            $receipt = new PellReceipt(['award_id' => $id->value, 'event_id' => $saved['event_id'],
                'action_id' => $operation->value, 'source_id' => $action['source_id'],
                'account_id' => $action['account_id'],
                'minor' => $action['amount_minor'], 'currency' => 'USD', 'counterpart' => $action['counterpart'],
                'posted_on' => $action['posted_on']]);
            $account = $r['account'];
            $account->post(
                $receipt->operation(),
                EntryType::Payment,
                new Money($action['amount_minor'], 'USD'),
                $actor,
                source: $receipt->accountSource()
            );
            $this->accounts->save($account, $context);
            $this->audit->record($actor, 'pell_disbursement.posted', $id);
            $after = $this->awards->load($id);
            $actual = $this->accounts->get(new AccountId($action['account_id']), new HistoryReadBudget());
            $entries = array_values(array_filter($actual->entries(), static fn(array $e): bool =>
                $e['operation_id'] !== $receipt->operation()->value));
            $expectedAccounting = $action['accounting'];
            $expectedAccounting['period_position']++;
            $expectedAccounting['date'] = $action['posted_on'];
            $target = $this->control->records->account($input['counterpart_id']);
            $period = array_find($after['definition']['periods'], static fn(array $p): bool =>
                $p['source']['id'] === $action['source_id']) ?? throw new CorruptHistoryException();
            $routing = $this->accountRouting($student, $after['definition'], $period);
            if (
                $scope !== $this->authority($student) || $after['version'] !== $version + 1 ||
                LedgerSchema::hash($after['definition']) !== LedgerSchema::hash($r['definition']) ||
                $actual->playhead() !== $accountVersion + 1 ||
                $actual->balance()->minor !== $r['balance_minor'] - $action['amount_minor'] ||
                LedgerSchema::hash($entries) !== $r['entries_hash'] ||
                LedgerSchema::hash($this->sources($student, $after)) !== LedgerSchema::hash($expectedAccounting) ||
                $target === null || $target['kind'] !== 'liability' || $routing['currency'] !== 'USD'
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $target['currency'] !== 'USD' ||
                LedgerSchema::hash(array_intersect_key($target, array_flip(['id', 'code', 'title']))) !==
                LedgerSchema::hash($action['counterpart'])
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_disbursement',
                'disburse',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
