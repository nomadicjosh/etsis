<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\Repository\PellPostingChoices;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellCashReissueRules;
use Domain\Aid\ValueObject\PellCashRules;
use Domain\Aid\ValueObject\PellFinancialActions;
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

/** Records actual institution-managed recipient payments; it never fabricates a bank instruction or receipt. */
final readonly class PellRecipientCashService
{
    public function __construct(
        private PellAwardLedger $awards,
        private PellAwardService $authorizations,
        private PellCashPaymentLedger $payments,
        private PellPostingChoices $choices,
        private AccountRepository $accounts,
        private LedgerControl $control,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private PellFederalFence $fence
    ) {
    }

    private function scope(EntityId $student, string $mode = 'staff'): array
    {
        $s = $this->authorizations->cashAuthority($student, $mode);
        if ($mode === 'staff') {
            foreach (['sis:aid:disburse', 'sis:finance:post', 'sis:finance:ledger'] as $duty) {
                if (
                    $this->access->requirePermission($duty)->value !== $s['actor_id'] ||
                    !$this->roles->allows($s['actor_id'], $duty)
                ) {
                    throw new AccessDeniedException();
                }
            }
        }
        return $s;
    }

    private function lock(EntityId $student): array
    {
        $this->roles->lock();
        $s = $this->scope($student);
        $this->people->lockPerson(new EntityId($s['person_id']));
        $this->students->lock($student);
        $this->control->records->lock();
        return $s;
    }

    private function parent(EntityId $student, int $year, #[\SensitiveParameter] array $scope): array
    {
        $r = $this->awards->load(PellAwardLedger::id($student, $year)) ?? throw new RecordNotFoundException();
        if ($r['definition']['person_id'] !== $scope['person_id']) {
            throw new AccessDeniedException();
        }
        return $r;
    }

    private function accounting(): array
    {
        $book = $this->control->book('USD') ?? throw new \InvalidArgumentException(
            trans('Configure student accounting first.')
        );
        $this->control->assertActive($book);
        $date = $this->clock->now()->setTimezone(new DateTimeZone($book['definition']['timezone']))->format('Y-m-d');
        $mapping = $this->control->accounting('USD', $date);
        $period = $this->control->period($mapping['period_id']);
        return ['book_id' => $book['id'], 'book_position' => $book['position'], 'book_event_id' => $book['event_id'],
            'period_id' => $period['id'], 'period_position' => $period['position'],
            'timezone' => $book['definition']['timezone'], 'date' => $date];
    }

    private function account(
        #[\SensitiveParameter] array $parent,
        EntityId $source,
        ?EntityId $predecessor = null
    ): array {
        $d = $parent['definition'];
        $period = array_find($d['periods'], static fn(array $p): bool => $p['source']['id'] === $source->value)
        ?? throw new RecordNotFoundException();
        if (PellFinancialActions::paid($d, $source->value) < 1) {
            throw new \InvalidArgumentException(
                trans('Use a genuine paid Pell period before its recipient-cash workflow.')
            );
        }
        $row = $this->choices->account(new EntityId($d['student_id']), new EntityId($period['source']['period_id']));
        if ($row === null || $row['currency'] !== 'USD') {
            throw new CorruptHistoryException();
        }
        foreach ($d['financial_actions'] as $p) {
            if ($p['source_id'] === $source->value && $p['account_id'] !== $row['id']) {
                throw new CorruptHistoryException();
            }
        }
        $account = $this->accounts->get(new AccountId($row['id']), new HistoryReadBudget());
        if (
            $account->studentId()->value !== $d['student_id']
                || $account->termId()->value !== $period['source']['period_id']
            || $account->balance()->currency !== 'USD'
            || $account->playhead() > 2000
        ) {
            throw new CorruptHistoryException();
        }
        $payments = $this->payments->forAward($parent);
        $allowed = $predecessor === null ? [] : PellCashPaymentLedger::ancestors($payments, $predecessor);
        foreach ($payments as $cash) {
            $this->paidAccount($cash);
            if (
                !in_array($cash['id'], $allowed, true) &&
                in_array(
                    $cash['state']['status'],
                    ['reconciliation_required', 'restored_pending_resolution', 'unclaimed_pending_return',
                        'program_return_bank_reconciliation'],
                    true
                )
            ) {
                throw new ConcurrentModificationException(
                    trans('Reconcile the known failed payment before further cash.')
                );
            }
        }
        return [$period, $account];
    }

    private static function inputHash(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input
    ): string {
        return LedgerSchema::hash([$student->value, $year, $version, $accountVersion, $input]);
    }

    private function proposal(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        if ($accountVersion >= 2000) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        $scope = $this->scope($student);
        $r = $this->parent($student, $year, $scope);
        SapRules::text($reason, 1000, multiline: true);
        LedgerSchema::keys($input, ['source_id', 'amount_minor', 'method', 'asset_id', 'reference',
            'requirements_reference', 'qualifications', 'cash', 'allocations', 'reissue']);
        $id = PellCashPaymentRules::id($input['reference']);
        $returnJournal = PellCashReceipt::programReturnJournalId(
            PellCashPaymentRules::programReturnId($input['reference'])
        );
        if (
            $this->payments->load($id) !== null || $this->control->postedJournal((string) $returnJournal) !== null
        ) {
            throw new ConcurrentModificationException(
                trans('Reconcile the existing institution payment allocation first.')
            );
        }
        if ($r['definition']['paid_revision'] !== null) {
            throw new ConcurrentModificationException(
                trans('Resolve the recorded paid-award revision before another recipient payment.')
            );
        }
        if ($r['version'] !== $version || $version >= 64 || count($r['definition']['cash_ids']) >= 32) {
            throw new ConcurrentModificationException();
        }
        $predecessor = null;
        if ($input['reissue'] !== null) {
            LedgerSchema::keys($input['reissue'], ['payment_id', 'version', 'qualifications']);
            $predecessor = $this->payment($r, new EntityId($input['reissue']['payment_id']));
            if ($predecessor['version'] !== $input['reissue']['version'] || $predecessor['version'] >= 32) {
                throw new ConcurrentModificationException();
            }
        }
        $previousId = $predecessor === null ? null : new EntityId($predecessor['id']);
        [$period, $account] = $this->account($r, new EntityId($input['source_id']), $previousId);
        if ($account->playhead() !== $accountVersion) {
            throw new ConcurrentModificationException();
        }
        $accounting = $this->accounting();
        $date = $accounting['date'];
        unset($accounting['date']);
        $asset = $this->control->records->account($input['asset_id']);
        $book = $this->control->book('USD');
        if (
            $asset === null || $asset['currency'] !== 'USD' || $asset['kind'] !== 'asset' ||
            $asset['id'] === $book['definition']['receivable']['id']
        ) {
            throw new \InvalidArgumentException(trans('Select the actual approved institutional cash asset.'));
        }
        $cash = PellCashSources::input($account, $input['cash'], $period, $date);
        $position = PellCashRules::position($cash, PellCashRules::catalog($year));
        if ($position['account_balance_minor'] !== (string) $account->balance()->minor) {
            throw new CorruptHistoryException();
        }
        $previous = $this->payments->position($r, (string) $account->aggregateId());
        if ($previous !== null) {
            PellCashSources::retainLots($previous['cash_after'], $position);
        }
        $last = $r['history'][count($r['history']) - 1];
        $a = ['kind' => 'pay', 'payment_id' => $id->value, 'award_id' => $r['id'], 'award_version' => $version,
            'award_event_id' => $last['event_id'], 'award_hash' => LedgerSchema::hash($r['definition']),
            'student_id' => $student->value, 'person_id' => $scope['person_id'], 'year' => $year,
            'source_id' => $input['source_id'], 'account_id' => (string) $account->aggregateId(),
            'account_position' => $accountVersion, 'amount_minor' => $input['amount_minor'],
                'method' => $input['method'],
            'posted_on' => $date, 'reference' => $input['reference'],
                'requirements_reference' => $input['requirements_reference'],
            'qualifications' => $input['qualifications'], 'asset' => array_intersect_key(
                $asset,
                array_flip(['id', 'code', 'title'])
            ),
            'accounting' => $accounting, 'cash_input' => $cash, 'cash_before' => $position,
                'allocations' => $input['allocations'],
            'rules' => PellCashPaymentRules::catalog($year), 'reissue' => null];
        if ($predecessor !== null) {
            $state = $predecessor['state'];
            $a['reissue'] = ['payment_id' => $predecessor['id'], 'version' => $predecessor['version'],
                'event_id' => $predecessor['history'][$predecessor['version'] - 1]['event_id'],
                'state_hash' => LedgerSchema::hash($state), 'on' => $this->clock->now()
                    ->setTimezone(new DateTimeZone(PellCashPaymentRules::issueTimezone($state['payment'])))
                    ->format('Y-m-d'),
                'retry_due_on' => $state['retry_due_on'], 'unclaimed_due_on' => $state['unclaimed_due_on'],
                'qualifications' => $input['reissue']['qualifications'],
                'timezone' => PellCashPaymentRules::issueTimezone($state['payment'])];
            PellCashReissueRules::qualify($state, $a);
        }
        $a['cash_after'] = PellCashPaymentRules::after($a);
        PellCashPaymentRules::action($a);
        $trial = clone $account;
        $trial->post(
            PellCashPaymentRules::operation($id),
            EntryType::Refund,
            new Money($a['amount_minor'], 'USD'),
            new EntityId($scope['actor_id']),
            source: self::receipt($a, $id->value)->accountSource()
        );
        $trial->assertCaptureBudget();
        $p = ['action' => $a, 'reason' => $reason,
            'input_hash' => self::inputHash($student, $year, $version, $accountVersion, $input),
            'basis_hash' => LedgerSchema::hash([$scope, $r['definition'], $account->entries(), $accounting,
                $predecessor['state'] ?? null])];
        return ['proposal' => $p, 'parent' => $r, 'account' => $account, 'scope' => $scope,
            'balance' => $account->balance()->minor, 'entries_hash' => LedgerSchema::hash($account->entries()),
            'predecessor' => $predecessor];
    }

    private static function receipt(#[\SensitiveParameter] array $a, string $event): PellCashReceipt
    {
        return PellCashReceipt::fromAction($a, $a, $event);
    }

    private function payment(#[\SensitiveParameter] array $parent, EntityId $id): array
    {
        if (!in_array($id->value, $parent['definition']['cash_ids'], true)) {
            throw new RecordNotFoundException();
        }
        return array_find($this->payments->forAward($parent), static fn(array $r): bool => $r['id'] === $id->value)
        ?? throw new CorruptHistoryException();
    }

    private function paidAccount(#[\SensitiveParameter] array $cash): \Domain\Finance\StudentAccount
    {
        return (new PellCashAccounting($this->accounts, $this->control))->account($cash);
    }

    private function federalNotes(#[\SensitiveParameter] array $scope, string $mode): bool
    {
        if ($mode !== 'staff' || !$this->roles->allows($scope['actor_id'], FederalExchangeService::READ)) {
            return false;
        }
        try {
            return $this->access->requirePermission(FederalExchangeService::READ)->value === $scope['actor_id'];
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private static function summary(
        #[\SensitiveParameter] array $cash,
        string $mode,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory,
        bool $federalNotes
    ): array {
        $s = $cash['state'];
        $p = $s['payment'];
        $banks = \Domain\Aid\ValueObject\PellReturnBankRules::timeline($s);
        $returns = [];
        foreach ($s['program_returns'] as $a) {
            $bank = \Domain\Aid\ValueObject\PellReturnBankRules::summary($banks[$a['movement_id']]);
            if ($mode !== 'staff') {
                foreach ($bank['attempts'] as &$attempt) {
                    unset($attempt['id']);
                }
                unset($attempt);
            }
            $decision = \Domain\Aid\ValueObject\PellReturnCodRules::recorded($s, $a['movement_id']);
            $returns[] = ['amount_minor' => $a['amount_minor'], 'on' => $a['on'],
                'settled_on' => $banks[$a['movement_id']]['attempts'][$a['movement_id']]['settled_on'],
                'cod_reconciliation_current' => PellReturnCodSources::current(
                    $cash,
                    $a['movement_id'],
                    $peers,
                    $inventory
                ),
                'cod_reconciled_on' => $decision['on'] ?? null,
                'bank' => $bank, ...($mode === 'staff' ? ['id' => $a['movement_id']] : [])];
        }
        $status = $s['status'];
        if (
            $status === 'program_returned_cod_reconciled' && !PellReturnCodSources::allCurrent(
                $cash,
                $peers,
                $inventory
            )
        ) {
            $status = 'program_returned_pending_cod';
        }
        return ['id' => $cash['id'], 'version' => $cash['version'], 'source_id' => $p['source_id'],
            'timezone' => PellCashPaymentRules::issueTimezone($p),
            'restored_minor' => $s['restored_minor'], 'reissued_minor' => $s['reissued_minor'],
            'voided_minor' => $s['voided_minor'], 'unclaimed_on' => $s['unclaimed_on'],
            'voided_on' => $s['check_void']['on'] ?? null,
            'program_reduced_minor' => $s['program_reduced_minor'],
            'program_returns' => $returns,
            'is_reissue' => $p['reissue'] !== null,
            'amount_minor' => $p['amount_minor'], 'method' => $p['method'], 'status' => $status,
            'issued_on' => PellCashPaymentRules::issueOn($p)] +
        array_intersect_key($s, array_flip(['status', 'received_on', 'failed_on', 'pickup_due_on',
                'unclaimed_due_on', 'retry_due_on'])) + ($mode === 'staff' ? [
                'reference' => $p['reference'], 'asset' => $p['asset'],
                'reissue_of' => $p['reissue']['payment_id'] ?? null,
                'history' => array_map(static fn(array $h): array => [
                    'version' => $h['version'], 'kind' => $h['action']['kind'],
                    'on' => $h['action']['on'] ?? $h['action']['posted_on'],
                    'posted_on' => $h['action']['posted_on'] ?? null,
                    'amount_minor' => $h['action']['amount_minor'] ?? null,
                    'reference' => $h['action']['kind'] === 'reconcile_cod' && !$federalNotes
                        ? null : $h['action']['reference'], 'actor_id' => $h['actor_id'],
                    'event_id' => $h['event_id'], 'reason' => $h['action']['kind'] === 'reconcile_cod' && !$federalNotes
                        ? null : $h['reason'],
                    ...$h['action']['kind'] === 'void_check' ? ['unclaimed_on' => $h['action']['unclaimed_on'],
                        'void_method' => $h['action']['void_method'], 'return_due_on' => $h['action']['return_due_on'],
                        'policy_due_on' => $h['action']['policy_due_on']] : [],
                    ...$h['action']['kind'] === 'return_program' ? ['settled_on' => $h['action']['settled_on'],
                        'transfer_reference' => $h['action']['transfer_reference'],
                        'grant_reference' => $h['action']['grant_reference'],
                        'credit_allocations' => $h['action']['credit_allocations'],
                        'timeliness' => $h['action']['timeliness']] : [],
                ], $cash['history']),
            ] : []);
    }

    public function show(EntityId $student, int $year, string $mode = 'staff'): array
    {
        return $this->transactions->run(function () use ($student, $year, $mode): array {
            $this->roles->lock();
            $scope = $this->scope($student, $mode);
            $federalNotes = $this->federalNotes($scope, $mode);
            $parent = $this->parent($student, $year, $scope);
            $payments = $this->payments->forAward($parent);
            $hasCod = array_any($payments, static fn(array $p): bool => $p['state']['cod_reconciliations'] !== []);
            $peers = $hasCod ? $this->fence->inspect($parent) : [];
            $inventory = $hasCod
                ? (new PellDisbursementSources($this->accounts, $this->control, $this->payments))->capture($parent)
                : ['items' => [], 'basis_hash' => null];
            $items = [];
            foreach ($payments as $cash) {
                $this->paidAccount($cash);
                $items[] = self::summary($cash, $mode, $peers, $inventory['items'], $federalNotes);
            }
            if ($mode === 'staff') {
                $this->audit->record(new EntityId($scope['actor_id']), 'pell_cash.read', new EntityId($parent['id']));
            }
            $after = $this->parent($student, $year, $scope);
            if (
                $scope !== $this->scope($student, $mode) ||
                $federalNotes !== $this->federalNotes($scope, $mode) ||
                LedgerSchema::hash([$parent['definition'], $payments]) !==
                LedgerSchema::hash([$after['definition'], $this->payments->forAward($after)]) ||
                ($hasCod && ($peers !== $this->fence->inspect($after) || $inventory !==
                    (new PellDisbursementSources($this->accounts, $this->control, $this->payments))->capture($after)))
            ) {
                throw new ConcurrentModificationException();
            }
            $gross = PellFinancialActions::paid($parent['definition']);
            $returned = array_sum(array_column(array_column($payments, 'state'), 'program_reduced_minor'));
            return ['version' => $parent['version'], 'items' => $items, 'gross_pell_minor' => $gross,
                'program_reduced_minor' => $returned, 'net_pell_minor' => $gross - $returned,
                'paid_revision_pending' => $parent['definition']['paid_revision'] !== null];
        });
    }

    private function assetPage(?EntityId $after = null): array
    {
        $rows = $this->choices->counterparts($after, 'asset');
        $items = array_slice($rows, 0, 20);
        $receivable = $this->control->book('USD')['definition']['receivable']['id'] ?? null;
        return ['items' => array_values(array_filter($items, static fn(array $a): bool => $a['id'] !== $receivable)),
            'next_after' => count($rows) > 20 ? $items[19]['id'] : null];
    }

    public function assets(EntityId $student, ?EntityId $after = null): array
    {
        return $this->transactions->run(function () use ($student, $after): array {
            $scope = $this->lock($student);
            $page = $this->assetPage($after);
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_cash.choices_read', $student);
            if (
                $scope !== $this->scope($student)
                || LedgerSchema::hash($page) !== LedgerSchema::hash($this->assetPage($after))
            ) {
                throw new ConcurrentModificationException();
            }
            return $page;
        });
    }

    private function contextData(
        EntityId $student,
        int $year,
        #[\SensitiveParameter] array $scope,
        ?EntityId $source = null
    ): array {
        $parent = $this->parent($student, $year, $scope);
        $accounting = $this->accounting();
        $periods = [];
        foreach ($parent['definition']['periods'] as $p) {
            if (PellFinancialActions::paid($parent['definition'], $p['source']['id']) > 0) {
                $periods[] = ['source_id' => $p['source']['id'], 'starts_on' => $p['source']['starts_on'],
                    'ends_on' => $p['source']['ends_on']];
            }
        }
        $result = ['version' => $parent['version'], 'posted_on' => $accounting['date'],
            'timezone' => $accounting['timezone'], 'periods' => $periods, 'assets' => $this->assetPage()];
        if ($source === null) {
            return $result;
        }
        [, $account] = $this->account($parent, $source);
        return $result + $this->inventory($parent, $account);
    }

    private function inventory(
        #[\SensitiveParameter] array $parent,
        #[\SensitiveParameter] \Domain\Finance\StudentAccount $account
    ): array {
        $entries = [];
        foreach ($account->entries() as $entry) {
            if (
                $entry['reversed']
                || isset($entry['corrected_by_operation_id'])
                || $entry['type'] === 'charge_credit'
                || isset($entry['pell_cash_restoration_id']) || isset($entry['pell_cash_check_void_id'])
                    || isset($entry['pell_program_return_id'])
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
        $previous = $this->payments->position($parent, (string) $account->aggregateId());
        $lots = $previous['cash_after']['lots'] ?? [];
        if (count($entries) + count($lots) + 1 > PellCashRules::MAX_ITEMS) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        return ['account_id' => (string) $account->aggregateId(), 'account_version' => $account->playhead(),
            'balance_minor' => $account->balance()->minor, 'entries' => $entries, 'lots' => $lots];
    }

    public function context(EntityId $student, int $year, ?EntityId $source = null): array
    {
        return $this->transactions->run(function () use ($student, $year, $source): array {
            $scope = $this->lock($student);
            $result = $this->contextData($student, $year, $scope, $source);
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'pell_cash.context_read',
                PellAwardLedger::id($student, $year)
            );
            if (
                $scope !== $this->scope($student) ||
                LedgerSchema::hash($result) !== LedgerSchema::hash($this->contextData($student, $year, $scope, $source))
            ) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    /** Internal current-authority boundary for the coupled restoration workflow; call inside its unit of work. */
    public function paymentBasis(EntityId $student, int $year, EntityId $id, bool $fresh): array
    {
        $scope = $this->lock($student);
        $parent = $this->parent($student, $year, $scope);
        $cash = $this->payment($parent, $id);
        foreach ($this->payments->forAward($parent) as $linked) {
            $this->paidAccount($linked);
        }
        $account = $this->paidAccount($cash);
        $result = ['scope' => $scope, 'parent' => $parent, 'cash' => $cash, 'account' => $account];
        if (!$fresh) {
            return $result;
        }
        $p = $cash['state']['payment'];
        $period = array_find($parent['definition']['periods'], static fn(array $row): bool =>
            $row['source']['id'] === $p['source_id']) ?? throw new CorruptHistoryException();
        $route = $this->choices->account($student, new EntityId($period['source']['period_id']));
        if (
            $route === null || $route['id'] !== $p['account_id'] || $route['currency'] !== 'USD' ||
            $account->playhead() > 2000
        ) {
            throw new CorruptHistoryException();
        }
        return $result + ['period' => $period, 'accounting' => $this->accounting(),
            'inventory' => $this->inventory($parent, $account), 'assets' => $this->assetPage()];
    }

    public function reissueContext(EntityId $student, int $year, EntityId $id): array
    {
        return $this->transactions->run(function () use ($student, $year, $id): array {
            $r = $this->paymentBasis($student, $year, $id, true);
            [, $account] = $this->account($r['parent'], new EntityId($r['cash']['state']['payment']['source_id']), $id);
            if ($r['cash']['state']['check_void'] !== null) {
                throw new \InvalidArgumentException(trans('Complete the elected unclaimed-check program return.'));
            }
            $available = PellCashReissueRules::available($r['cash']['state']);
            if ($available === []) {
                throw new \InvalidArgumentException(trans('No restored original allocations remain for reissue.'));
            }
            $this->audit->record(new EntityId($r['scope']['actor_id']), 'pell_cash.reissue_context_read', $id);
            $after = $this->paymentBasis($student, $year, $id, true);
            $this->account($after['parent'], new EntityId($r['cash']['state']['payment']['source_id']), $id);
            if (
                LedgerSchema::hash([$r['scope'], $r['parent'], $r['cash'], $account->entries(),
                $r['accounting'], $r['assets']]) !== LedgerSchema::hash([$after['scope'], $after['parent'],
                $after['cash'], $after['account']->entries(), $after['accounting'], $after['assets']])
            ) {
                throw new ConcurrentModificationException();
            }
            $p = $r['cash']['state']['payment'];
            $original = array_column($p['cash_before']['lots'], null, 'id');
            $availableLots = [];
            foreach ($available as $key => $minor) {
                $availableLots[] = ['id' => $key, 'amount_minor' => $minor,
                    'created_on' => $original[$key]['created_on'], 'due_on' => $original[$key]['due_on']];
            }
            return $r['inventory'] + ['version' => $r['parent']['version'], 'predecessor_id' => $id->value,
                'predecessor_version' => $r['cash']['version'], 'source_id' => $p['source_id'],
                'posted_on' => $r['accounting']['date'], 'timezone' => $r['accounting']['timezone'],
                'reissue_on' => $this->clock->now()->setTimezone(
                    new DateTimeZone(PellCashPaymentRules::issueTimezone($p))
                )
                    ->format('Y-m-d'), 'original_timezone' => PellCashPaymentRules::issueTimezone($p),
                'retry_due_on' => $r['cash']['state']['retry_due_on'],
                'unclaimed_due_on' => $r['cash']['state']['unclaimed_due_on'],
                'available_minor' => array_sum($available), 'allocations' => $available,
                'available_lots' => $availableLots, 'assets' => $r['assets']];
        });
    }

    private function outcomeProposal(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] string $reason
    ): array {
        $scope = $this->scope($student);
        $parent = $this->parent($student, $year, $scope);
        $cash = $this->payment($parent, $id);
        if ($cash['version'] !== $version || $version >= 32) {
            throw new ConcurrentModificationException();
        }
        SapRules::text($reason, 1000, multiline: true);
        if (!in_array($action['kind'] ?? null, PellCashPaymentRules::OUTCOMES, true)) {
            throw new \InvalidArgumentException();
        }
        $after = PellCashPaymentRules::apply($cash['state'], $action);
        $date = $this->clock->now()->setTimezone(new DateTimeZone(
            PellCashPaymentRules::issueTimezone($cash['state']['payment'])
        ))
            ->format('Y-m-d');
        if ($action['on'] > $date) {
            throw new \InvalidArgumentException(
                trans('Record an actual outcome on or before today in the institution timezone.')
            );
        }
        $account = $this->paidAccount($cash);
        return ['action' => $action, 'reason' => $reason, 'summary' => self::summary(array_replace($cash, [
            'version' => $version + 1, 'state' => $after]), 'owner', [], [], false),
            'input_hash' => LedgerSchema::hash([$student->value, $year, $id->value, $version, $action]),
            'basis_hash' => LedgerSchema::hash([$scope, $parent['definition'], $cash['state'],
                $account->playhead(), $account->entries()])];
    }

    public function reviewOutcome(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] string $reason
    ): array {
        return $this->transactions->run(function () use ($student, $year, $id, $version, $action, $reason): array {
            $scope = $this->lock($student);
            $p = $this->outcomeProposal($student, $year, $id, $version, $action, $reason);
            $operation = EntityId::generate();
            $actor = new EntityId($scope['actor_id']);
            $this->audit->record($actor, 'pell_cash.outcome_reviewed', $id);
            if (
                $scope !== $this->scope($student) || LedgerSchema::hash($p) !==
                LedgerSchema::hash($this->outcomeProposal($student, $year, $id, $version, $action, $reason))
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'pell_cash',
                    'outcome',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirmOutcome(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmOutcomeStep(
            false,
            $student,
            $year,
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $token
        );
    }

    /** Reads back an accepted confirmOutcome without writing; throws when nothing was accepted. */
    public function confirmedOutcome(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmOutcomeStep(
            true,
            $student,
            $year,
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $token
        );
    }

    private function confirmOutcomeStep(
        bool $replay,
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->transactions->run(function () use (
            $replay,
            $student,
            $year,
            $id,
            $version,
            $action,
            $reason,
            $operation,
            $token
        ): array {
            $scope = $this->lock($student);
            $actor = new EntityId($scope['actor_id']);
            $parent = $this->parent($student, $year, $scope);
            $cash = $this->payment($parent, $id);
            foreach ($cash['history'] as $h) {
                if ($h['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $h['version'] !== $version + 1 || !in_array(
                        $h['action']['kind'],
                        PellCashPaymentRules::OUTCOMES,
                        true
                    ) ||
                    $h['actor_id'] !== $actor->value || $h['reason'] !== $reason ||
                    $h['input_hash'] !== LedgerSchema::hash([$student->value, $year, $id->value, $version, $action])
                ) {
                    throw new AccessDeniedException();
                }
                $state = null;
                foreach (array_slice($cash['history'], 0, $h['version']) as $item) {
                    $state = PellCashPaymentRules::apply($state, $item['action']);
                }
                $p = ['action' => $h['action'], 'reason' => $reason,
                    'summary' => self::summary(array_replace($cash, ['version' => $h['version'],
                        'state' => $state]), 'owner', [], [], false),
                    'input_hash' => $h['input_hash'], 'basis_hash' => $h['basis_hash']];
                $this->proof->validate(
                    $token,
                    'pell_cash',
                    'outcome',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->paidAccount($cash);
                if (!$replay) {
                    $this->audit->record($actor, 'pell_cash.receipt_read', $id);
                }
                if ($scope !== $this->scope($student)) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $id->value, 'version' => $h['version'], 'event_id' => $h['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $p = $this->outcomeProposal($student, $year, $id, $version, $action, $reason);
            $this->proof->validate($token, 'pell_cash', 'outcome', $id, $actor, $operation, LedgerSchema::hash($p));
            $account = $this->paidAccount($cash);
            $saved = $this->payments->record(
                $id,
                $version,
                $action,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason)
            );
            $this->audit->record($actor, 'pell_cash.outcome_recorded', $id);
            $afterParent = $this->parent($student, $year, $scope);
            $afterCash = $this->payment($afterParent, $id);
            $afterAccount = $this->paidAccount($afterCash);
            if (
                $scope !== $this->scope($student) || $afterCash['version'] !== $version + 1 ||
                LedgerSchema::hash($afterCash['state']) !==
                    LedgerSchema::hash(PellCashPaymentRules::apply($cash['state'], $action)) ||
                LedgerSchema::hash($afterParent['definition']) !== LedgerSchema::hash($parent['definition']) ||
                $afterAccount->playhead() !== $account->playhead() ||
                LedgerSchema::hash($afterAccount->entries()) !== LedgerSchema::hash($account->entries())
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, 'pell_cash', 'outcome', $id, $actor, $operation, LedgerSchema::hash($p));
            return $saved;
        });
    }

    public function review(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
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
            $r = $this->proposal($student, $year, $version, $accountVersion, $input, $reason);
            $p = $r['proposal'];
            $id = new EntityId($p['action']['payment_id']);
            $operation = EntityId::generate();
            $this->audit->record(new EntityId($scope['actor_id']), 'pell_cash.reviewed', $id);
            $after = $this->proposal($student, $year, $version, $accountVersion, $input, $reason);
            if (
                $scope !== $this->scope($student)
                || LedgerSchema::hash($p) !== LedgerSchema::hash($after['proposal'])
            ) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => array_replace($p, ['action' => array_diff_key($p['action'], ['cash_input' => true])]),
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_cash',
                    'pay',
                    $id,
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
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            false,
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token
        );
    }

    /** Reads back an accepted confirm without writing; throws when nothing was accepted. */
    public function confirmed(
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            true,
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token
        );
    }

    private function confirmStep(
        bool $replay,
        EntityId $student,
        int $year,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->transactions->run(function () use (
            $replay,
            $student,
            $year,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token
        ): array {
            $scope = $this->lock($student);
            $actor = new EntityId($scope['actor_id']);
            $parent = $this->parent($student, $year, $scope);
            $id = PellCashPaymentRules::id($input['reference']);
            $cash = $this->payments->load($id);
            if ($cash !== null) {
                if ($cash['state']['payment']['award_id'] !== $parent['id']) {
                    throw new ConcurrentModificationException(trans(
                        'Reconcile the existing institution payment allocation first.'
                    ));
                }
                $cash = $this->payment($parent, $id);
                $first = $cash['history'][0];
                if (
                    $first['operation_id'] !== $operation->value || $first['actor_id'] !== $actor->value ||
                    $first['reason'] !== $reason || $first['input_hash'] !== self::inputHash(
                        $student,
                        $year,
                        $version,
                        $accountVersion,
                        $input
                    )
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['action' => $first['action'], 'reason' => $reason,
                    'input_hash' => $first['input_hash'], 'basis_hash' => $first['basis_hash']];
                $this->proof->validate(
                    $token,
                    'pell_cash',
                    'pay',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->paidAccount($cash);
                if (!$replay) {
                    $this->audit->record($actor, 'pell_cash.receipt_read', $id);
                }
                if ($scope !== $this->scope($student)) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $id->value, 'version' => 1, 'event_id' => $first['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->proposal($student, $year, $version, $accountVersion, $input, $reason);
            $p = $r['proposal'];
            $a = $p['action'];
            $this->proof->validate($token, 'pell_cash', 'pay', $id, $actor, $operation, LedgerSchema::hash($p));
            $context = new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason);
            $saved = $this->payments->record($id, 0, $a, $p['basis_hash'], $p['input_hash'], $context);
            $d = $parent['definition'];
            $d['cash_ids'][] = $id->value;
            $this->awards->record(
                new EntityId($parent['id']),
                $d,
                'link_cash',
                $version,
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext(
                    $actor,
                    $context->effectiveAt,
                    PellCashPaymentLedger::linkOperation($operation),
                    causation: new EntityId($saved['event_id']),
                    reason: $reason
                )
            );
            $reissueLink = null;
            if ($r['predecessor'] !== null) {
                $ref = $a['reissue'];
                $reissueLink = ['kind' => 'link_reissue', 'payment_id' => $id->value,
                    'event_id' => $saved['event_id'], 'on' => $ref['on'], 'reference' => $a['reference'],
                    'amount_minor' => $a['amount_minor'], 'allocations' => $a['allocations']];
                $this->payments->record(
                    new EntityId($ref['payment_id']),
                    $ref['version'],
                    $reissueLink,
                    $p['basis_hash'],
                    $p['input_hash'],
                    new EventContext(
                        $actor,
                        $context->effectiveAt,
                        PellCashPaymentLedger::reissueOperation($operation),
                        causation: new EntityId($saved['event_id']),
                        reason: $reason
                    )
                );
            }
            $receipt = self::receipt($a, $saved['event_id']);
            $account = $r['account'];
            $account->post(
                $receipt->operation(),
                EntryType::Refund,
                new Money($a['amount_minor'], 'USD'),
                $actor,
                source: $receipt->accountSource()
            );
            $this->accounts->save($account, $context);
            $this->audit->record($actor, 'pell_cash.posted', $id);
            $actualParent = $this->parent($student, $year, $scope);
            $actualCash = $this->payments->load($id);
            $actualCash = $this->payment($actualParent, $id);
            $actual = $this->accounts->get(new AccountId($a['account_id']), new HistoryReadBudget());
            $entries = array_values(array_filter(
                $actual->entries(),
                static fn(array $e): bool => $e['operation_id'] !== $receipt->operation()->value
            ));
            $expected = $a['accounting'];
            $expected['period_position']++;
            $expected['date'] = $a['posted_on'];
            $target = $this->control->records->account($a['asset']['id']);
            $actualAsset = array_intersect_key($target ?? [], array_flip(['id', 'code', 'title']));
            $previousId = $a['reissue'] === null ? null : new EntityId($a['reissue']['payment_id']);
            [, $routed] = $this->account($actualParent, new EntityId($a['source_id']), $previousId);
            if ($previousId !== null) {
                $old = $this->payment($actualParent, $previousId);
                $before = $r['predecessor'];
                $originalToday = $this->clock->now()->setTimezone(new DateTimeZone(
                    PellCashPaymentRules::issueTimezone($before['state']['payment'])
                ))->format('Y-m-d');
                if (
                    $old['version'] !== $before['version'] + 1 || $originalToday !== $a['reissue']['on'] ||
                    LedgerSchema::hash($old['state']) !== LedgerSchema::hash(
                        PellCashReissueRules::apply($before['state'], $reissueLink)
                    )
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            if (
                $scope !== $this->scope($student) ||
                (string) $routed->aggregateId() !== $a['account_id'] ||
                $actualParent['version'] !== $version + 1 ||
                LedgerSchema::hash($actualParent['definition']) !== LedgerSchema::hash($d) ||
                $actualCash['version'] !== 1 ||
                $actual->playhead() !== $accountVersion + 1 ||
                $actual->balance()->minor !== $r['balance'] + $a['amount_minor'] ||
                LedgerSchema::hash($entries) !== $r['entries_hash'] ||
                LedgerSchema::hash($this->accounting()) !== LedgerSchema::hash($expected) ||
                $target === null ||
                $target['kind'] !== 'asset' ||
                $target['currency'] !== 'USD' ||
                LedgerSchema::hash($actualAsset) !== LedgerSchema::hash($a['asset'])
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, 'pell_cash', 'pay', $id, $actor, $operation, LedgerSchema::hash($p));
            return $saved;
        });
    }
}
