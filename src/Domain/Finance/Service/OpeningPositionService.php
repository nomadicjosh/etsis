<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Domain\Shared\Exception\RecordNotFoundException;
use Brick\Math\BigInteger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Event\LedgerBookWasPublished;
use Domain\Finance\Journal;
use Domain\Finance\Repository\JournalRepository;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerBookId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\OpeningPosition;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

/** Currency-scoped conversion of genuine recorded account positions, in reviewed bounded pages. */
final readonly class OpeningPositionService
{
    public function __construct(
        private LedgerControl $control,
        private StudentLedgerService $ledger,
        private JournalRepository $journals,
        private HistoricalEventEvidence $evidence,
        private UnitOfWork $transactions,
        private StudentAccess $access,
        private FinancialCommandPolicy $commands,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
    ) {
    }

    private function actor(): EntityId
    {
        $actor = $this->access->requirePermission('sis:finance:ledger');
        foreach (['sis:finance:read', 'sis:finance:close'] as $permission) {
            $this->commands->assertActor($actor, $permission);
        }
        return $actor;
    }

    private function fresh(EntityId $actor): void
    {
        if ($this->actor()->value !== $actor->value) {
            throw new AccessDeniedException('The accounting actor changed.');
        }
    }

    public function overview(string $currency): array
    {
        $actor = $this->actor();
        new Money(0, $currency);
        $book = $this->control->book($currency);
        $count = $this->control->records->openingAccountCount($currency);
        $requires = $book === null && $this->control->records->hasEarlierPostings($currency);
        $this->fresh($actor);
        $timezone = $book['definition']['timezone'] ?? $this->clock->now()->getTimezone()->getName();
        return ['currency' => $currency, 'book' => $book, 'account_count' => $count, 'default_timezone' => $timezone,
            'default_date' => $this->clock->now()->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d'),
            'requires_conversion' => $requires];
    }

    public function positions(string $currency, ?string $after = null): array
    {
        $actor = $this->actor();
        new Money(0, $currency);
        if ($after !== null) {
            new EntityId($after);
        }
        $book = $this->control->book($currency);
        $rows = $book === null ? [] : $this->control->records->openings($book['id'], $after);
        $next = count($rows) > 20 ? $rows[19]['id'] : null;
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $opening = $this->control->opening($row['id']) ?? throw new CorruptHistoryException();
            if ($opening['definition']['book_id'] !== $book['id'] || $opening['definition']['currency'] !== $currency) {
                throw new CorruptHistoryException();
            }
            $definition = $opening['definition'];
            $label = $this->control->records->openingLabel(
                $row['id'],
                $definition['student_id'],
                $definition['term_id']
            );
            $items[] = array_intersect_key($definition, array_flip(['account_id', 'student_id', 'term_id',
                'balance_minor', 'account_position', 'posted_on', 'reference', 'journal_id',
                'receivable', 'counterpart', 'charge', 'payment', 'refund'])) + $label;
        }
        $this->fresh($actor);
        return ['currency' => $currency, 'after' => $after, 'items' => $items, 'next_after' => $next];
    }

    private function selected(string $id, string $currency): array
    {
        $row = $this->control->records->account(new EntityId($id)->value);
        if ($row['currency'] !== $currency) {
            throw new DomainException('Every mapped account must use the selected currency.');
        }
        return ['id' => $row['id'], 'code' => $row['code'], 'title' => $row['title']];
    }

    public function reviewStart(string $currency, array $input, string $reason): array
    {
        $actor = $this->actor();
        new Money(0, $currency);
        $this->control->records->assertOpeningPopulation($currency);
        if ($this->control->book($currency) !== null || !$this->control->records->hasEarlierPostings($currency)) {
            throw new DomainException('Opening conversion requires existing records and no active accounting mapping.');
        }
        LedgerSchema::keys($input, ['timezone', 'receivable_code', 'receivable_title', 'charge', 'payment', 'refund',
            'counterpart', 'posted_on', 'period_label', 'starts_on', 'ends_on', 'reference',
            'expected_accounts', 'expected_debits', 'expected_credits', 'source_reviewed']);
        if (
            $input['source_reviewed'] !== true || !is_int($input['expected_accounts'])
            || $input['expected_accounts'] !== $this->control->records->openingAccountCount($currency)
        ) {
            throw new DomainException('Confirm the independently reviewed source totals and complete account count.');
        }
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($input['timezone']))->format('Y-m-d');
        if ($input['posted_on'] !== $today) {
            throw new DomainException('Begin an opening-position conversion on today’s accounting date.');
        }
        $counterpart = $this->control->records->account(new EntityId($input['counterpart'])->value);
        if (!in_array($counterpart['kind'] ?? null, ['asset', 'equity'], true)) {
            throw new DomainException('Classify the opening counterpart as an asset or equity account.');
        }
        $period = EntityId::generate()->value;
        $definition = ['currency' => $currency, 'timezone' => $input['timezone'],
            'receivable' => ['id' => EntityId::generate()->value, 'code' => trim($input['receivable_code']),
                'title' => trim($input['receivable_title'])],
            'charge' => $this->selected($input['charge'], $currency),
            'payment' => $this->selected($input['payment'], $currency),
            'refund' => $this->selected($input['refund'], $currency), 'charge_sources' => [], 'payment_methods' => [],
            'periods' => [['id' => $period, 'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on']]],
            'conversion' => ['status' => 'pending', 'counterpart' => $this->selected($input['counterpart'], $currency),
                'posted_on' => $input['posted_on'], 'period_id' => $period, 'reference' => $input['reference'],
                'expected_accounts' => $input['expected_accounts'], 'expected_debits' => $input['expected_debits'],
                'expected_credits' => $input['expected_credits'], 'cursor' => null, 'accounts' => 0,
                'journals' => 0, 'debits' => '0', 'credits' => '0', 'digest' => LedgerSchema::ZERO]];
        LedgerSchema::book($definition);
        $periodDefinition = ['book_id' => (string) LedgerBookId::forCurrency($currency), 'currency' => $currency,
            'label' => trim($input['period_label']), 'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'],
            'closed' => false, 'movement_count' => 0, 'digest' => LedgerSchema::ZERO, 'ar_net' => '0'];
        LedgerSchema::period($periodDefinition);
        if ($input['posted_on'] < $input['starts_on'] || $input['posted_on'] > $input['ends_on']) {
            throw new DomainException('The opening date must be within the first accounting period.');
        }
        return $this->issue($actor, 'start', $definition, 0, $reason, period: $periodDefinition);
    }

    private function pending(string $currency): array
    {
        $book = $this->control->book($currency);
        if (($book['definition']['conversion']['status'] ?? null) !== 'pending') {
            throw new DomainException('Choose a currency with a pending opening-position conversion.');
        }
        return $book;
    }

    public function reviewPage(string $currency, int $size, string $reason): array
    {
        $actor = $this->actor();
        $book = $this->pending($currency);
        $d = $book['definition'];
        $c = $d['conversion'];
        $budget = new HistoryReadBudget(maximumEvents: 2000, maximumBytes: 4194304, maximumMilliseconds: 3000);
        $rows = [];
        foreach ($this->control->records->openingAccounts($currency, $c['cursor'], $size) as $row) {
            if ($this->control->opening($row['id']) !== null) {
                throw new CorruptHistoryException();
            }
            $snapshot = $this->control->openingSnapshot($row, $d, $budget);
            if ($snapshot['balance_minor'] !== 0) {
                $snapshot['journal_id'] = EntityId::generate()->value;
                $c['journals']++;
            }
            OpeningPosition::validate($snapshot);
            $rows[] = $snapshot;
            $c['cursor'] = $row['id'];
            $c['accounts']++;
            $key = $snapshot['balance_minor'] < 0 ? 'credits' : 'debits';
            $c[$key] = (string) BigInteger::of($c[$key])->plus(abs($snapshot['balance_minor']));
            $c['digest'] = LedgerSchema::hash([$c['digest'], $row['id'], LedgerSchema::hash($snapshot)]);
        }
        if ($rows === []) {
            throw new DomainException('All accounts are converted. Reconcile the opening period before activation.');
        }
        $d['conversion'] = $c;
        LedgerSchema::book($d);
        return $this->issue($actor, 'page', $d, $book['position'], $reason, rows: $rows);
    }

    public function reviewActivation(string $currency, string $reconciliation, string $reason): array
    {
        $actor = $this->actor();
        $book = $this->pending($currency);
        $d = $book['definition'];
        $this->activation($d, $reconciliation);
        $d['conversion']['status'] = 'active';
        LedgerSchema::book($d);
        return $this->issue($actor, 'activate', $d, $book['position'], $reason, reconciliation: $reconciliation);
    }

    public function reviewTotals(
        string $currency,
        string $debits,
        string $credits,
        string $reference,
        bool $reviewed,
        string $reason
    ): array {
        $actor = $this->actor();
        $book = $this->pending($currency);
        if (!$reviewed) {
            throw new DomainException('Confirm the independently reviewed source totals and complete account count.');
        }
        $d = $book['definition'];
        $d['conversion']['expected_debits'] = $debits;
        $d['conversion']['expected_credits'] = $credits;
        $d['conversion']['reference'] = $reference;
        LedgerSchema::book($d);
        return $this->issue($actor, 'totals', $d, $book['position'], $reason);
    }

    private function activation(array $definition, string $reconciliation): void
    {
        $c = $definition['conversion'];
        if (
            $c['accounts'] !== $c['expected_accounts'] || $c['debits'] !== $c['expected_debits']
            || $c['credits'] !== $c['expected_credits']
        ) {
            throw new \Domain\Finance\Exception\AccountingControlException(
                \Domain\Finance\Enum\AccountingControlIssue::OpeningTotals
            );
        }
        $check = $c;
        $check['status'] = 'active';
        OpeningPosition::conversion($check);
        if (
            $this->control->records->openingAccountCount($definition['currency']) !== $c['expected_accounts']
            || $this->control->records->openingAccounts($definition['currency'], $c['cursor'], 1) !== []
        ) {
            throw new ConcurrentModificationException('The complete account population must match the conversion.');
        }
        $period = $this->ledger->assertReconciled(new EntityId($c['period_id']), $reconciliation);
        if (
            $period['definition']['closed'] || $period['definition']['movement_count'] !== $c['journals']
            || $period['definition']['ar_net'] !== (string) BigInteger::of($c['debits'])->minus($c['credits'])
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function issue(
        EntityId $actor,
        string $action,
        array $definition,
        int $position,
        string $reason,
        array $rows = [],
        ?array $period = null,
        ?string $reconciliation = null
    ): array {
        $claim = ['kind' => 'opening', 'action' => $action, 'definition' => $definition, 'position' => $position,
            'rows' => $rows, 'period' => $period, 'reconciliation' => $reconciliation,
            'actor' => $actor->value, 'reason' => $this->commands->reason($reason),
            'operation' => EntityId::generate()->value, 'issued' => $this->clock->now()->getTimestamp()];
        $token = $this->cipher->seal(json_encode($claim, JSON_THROW_ON_ERROR));
        if (strlen($token) > 262144) {
            throw new DomainException('Use a smaller opening-position page for these account histories.');
        }
        $response = ['action' => $action, 'definition' => $definition, 'position' => $position,
            'period' => $period, 'rows' => array_map(fn(array $row): array => array_intersect_key(
                $row,
                array_flip(['account_id', 'student_id', 'term_id', 'account_position', 'balance_minor', 'journal_id'])
            )
                + $this->control->records->openingLabel($row['account_id'], $row['student_id'], $row['term_id']), $rows),
            'reason' => $claim['reason'], 'review_token' => $token];
        $this->fresh($actor);
        return $response;
    }

    private function claim(string $token, EntityId $actor, bool $fresh): array
    {
        try {
            if (strlen($token) > 262144) {
                throw new DomainException();
            }
            $claim = json_decode($this->cipher->open($token), true, 20, JSON_THROW_ON_ERROR);
            if (
                ($claim['kind'] ?? null) !== 'opening' || !in_array($claim['action'] ?? null, ['start',
                    'page', 'activate', 'totals'], true)
                || !is_int($claim['issued'] ?? null)
            ) {
                throw new DomainException();
            }
            LedgerSchema::book($claim['definition']);
        } catch (\Throwable) {
            throw new DomainException('Review the opening-position instruction again.');
        }
        if ($claim['actor'] !== $actor->value) {
            throw new AccessDeniedException('This opening-position review belongs to another staff member.');
        }
        $age = $this->clock->now()->getTimestamp() - $claim['issued'];
        if ($fresh && ($age < 0 || $age >= 1200)) {
            throw new ConcurrentModificationException('This accounting review expired. Start again.');
        }
        return $claim;
    }

    public function confirm(#[\SensitiveParameter] string $token): array
    {
        return $this->confirming($token, false);
    }

    /** Read back an accepted opening instruction without recording anything. */
    public function confirmed(#[\SensitiveParameter] string $token): array
    {
        return $this->confirming($token, true);
    }

    private function confirming(#[\SensitiveParameter] string $token, bool $replay): array
    {
        $actor = $this->actor();
        $claim = $this->claim($token, $actor, false);
        return $this->transactions->run(function () use ($actor, $claim, $token, $replay): array {
            $this->control->records->lock();
            $operation = new EntityId($claim['operation']);
            $d = $claim['definition'];
            $id = (string) LedgerBookId::forCurrency($d['currency']);
            $result = ['id' => $id, 'action' => $claim['action'], 'position' => $claim['position'] + 1,
                'accounts' => $d['conversion']['accounts']];
            $saved = $this->evidence->operationEvents($operation);
            if ($saved !== null) {
                $stored = $saved[0];
                if (
                    !$stored->event instanceof LedgerBookWasPublished
                    || (string) $stored->event->aggregateId() !== $id
                    || $stored->context->actor?->value !== $actor->value
                        || $stored->context->reason !== $claim['reason']
                    || $stored->context->correlation?->value !== $operation->value
                    || LedgerSchema::hash($stored->event->payload()['definition']) !== LedgerSchema::hash($d)
                    || $stored->event->playhead() !== $result['position']
                ) {
                    throw new ConcurrentModificationException(
                        'This opening conversion belongs to another instruction.'
                    );
                }
                $this->control->validateDecision($stored);
                $this->fresh($actor);
                return $result;
            }
            if ($replay) {
                throw new RecordNotFoundException('The opening conversion was not recorded.');
            }
            $this->claim($token, $actor, true);
            $book = $this->control->book($d['currency']);
            if (($book['position'] ?? 0) !== $claim['position']) {
                throw new ConcurrentModificationException('The opening conversion changed. Review again.');
            }
            foreach (['charge', 'payment', 'refund'] as $key) {
                if (
                    LedgerSchema::hash($this->selected(
                        $d[$key]['id'],
                        $d['currency']
                    )) !== LedgerSchema::hash($d[$key])
                ) {
                    throw new ConcurrentModificationException('A selected account changed. Review again.');
                }
            }
            $c = $d['conversion'];
            if (
                LedgerSchema::hash($this->selected(
                    $c['counterpart']['id'],
                    $d['currency']
                )) !== LedgerSchema::hash($c['counterpart'])
                || !in_array(
                    $this->control->records->account($c['counterpart']['id'])['kind'] ?? null,
                    ['asset', 'equity'],
                    true
                )
            ) {
                throw new ConcurrentModificationException('The opening counterpart changed. Review again.');
            }
            $context = $this->commands->context($actor, $operation, $claim['reason']);
            $budget = new HistoryReadBudget(maximumEvents: 4000, maximumBytes: 8388608, maximumMilliseconds: 3000);
            if ($claim['action'] === 'start') {
                $this->control->records->assertOpeningPopulation($d['currency']);
                if (
                    $book !== null || !$this->control->records->hasEarlierPostings($d['currency'])
                    || $this->control->records->openingAccountCount($d['currency']) !== $c['expected_accounts']
                    || $c['posted_on'] !== $this->clock->now()->setTimezone(new \DateTimeZone(
                        $d['timezone']
                    ))->format('Y-m-d')
                ) {
                    throw new ConcurrentModificationException(
                        'The opening source population or accounting date changed.'
                    );
                }
                $ar = $d['receivable'];
                $this->journals->addLedgerAccount(
                    new EntityId($ar['id']),
                    $ar['code'],
                    $ar['title'],
                    $d['currency'],
                    'asset'
                );
                $this->control->saveBook($id, $d, 0, $context, $operation);
                $this->control->savePeriod(
                    $c['period_id'],
                    $claim['period'],
                    0,
                    'open',
                    null,
                    $context,
                    EntityId::generate()
                );
            } elseif ($claim['action'] === 'page') {
                $this->checkPage($book, $claim, $budget);
                foreach ($claim['rows'] as $row) {
                    $source = $this->control->saveOpening($row, $context);
                    if ($row['journal_id'] !== null) {
                        $journal = Journal::post(
                            new JournalId($row['journal_id']),
                            'OPEN.' . $row['account_id'],
                            new \DateTimeImmutable($row['posted_on']),
                            OpeningPosition::lines($row),
                            $actor,
                            $this->control->accounting(
                                $d['currency'],
                                $row['posted_on'],
                                ['kind' => 'opening_position', 'account_id' => $row['account_id'],
                                'event_id' => (string) $source->event->eventId()]
                            )
                        );
                        $this->journals->save($journal, $context);
                    }
                }
            } elseif ($claim['action'] === 'activate') {
                $this->pending($d['currency']);
                $this->activation($d, $claim['reconciliation']);
            } else {
                $this->pending($d['currency']);
            }
            if ($claim['action'] !== 'start') {
                $this->control->saveBook($id, $d, $claim['position'], $context, $operation);
            }
            $this->audit->record($actor, 'ledger.opening.' . $claim['action'], new EntityId($id));
            // Required auditing and independent SQL authority are part of the same atomic acceptance.
            if ($claim['action'] === 'page') {
                $this->checkPage($book, $claim, $budget, accepted: true);
            } elseif ($claim['action'] === 'activate') {
                $this->activation($d, $claim['reconciliation']);
            } elseif ($this->control->records->openingAccountCount($d['currency']) !== $c['expected_accounts']) {
                throw new ConcurrentModificationException('The opening source population changed.');
            }
            if ($claim['action'] === 'start') {
                $this->control->records->assertOpeningPopulation($d['currency']);
            }
            $this->claim($token, $actor, true);
            $this->fresh($actor);
            return $result;
        });
    }

    private function checkPage(array $book, array $claim, HistoryReadBudget $budget, bool $accepted = false): void
    {
        $definition = $book['definition'];
        if (($definition['conversion']['status'] ?? null) !== 'pending') {
            throw new ConcurrentModificationException('The opening conversion is no longer pending.');
        }
        $rows = $this->control->records->openingAccounts(
            $definition['currency'],
            $definition['conversion']['cursor'],
            count($claim['rows'])
        );
        if (array_column($rows, 'id') !== array_column($claim['rows'], 'account_id')) {
            throw new ConcurrentModificationException('The next opening-position page changed.');
        }
        foreach ($rows as $index => $row) {
            $snapshot = $this->control->openingSnapshot($row, $definition, $budget);
            $snapshot['journal_id'] = $claim['rows'][$index]['journal_id'];
            if (LedgerSchema::hash($snapshot) !== LedgerSchema::hash($claim['rows'][$index])) {
                throw new ConcurrentModificationException('An opening source changed. Review again.');
            }
            $opening = $this->control->opening($row['id']);
            if (
                (!$accepted && $opening !== null) || ($accepted
                && LedgerSchema::hash($opening['definition'] ?? null) !== LedgerSchema::hash($snapshot))
            ) {
                throw new CorruptHistoryException();
            }
        }
        $budget->checkTime();
    }
}
