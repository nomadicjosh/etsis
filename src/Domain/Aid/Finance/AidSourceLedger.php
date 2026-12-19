<?php

declare(strict_types=1);

namespace Domain\Aid\Finance;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Aid\Event\AidFundWasPublished;
use Domain\Aid\Event\AidPackageWasRecorded;
use Domain\Aid\Event\PellAwardWasRecorded;
use Domain\Aid\Event\PellCashPaymentWasRecorded;
use Domain\Aid\Service\PellAwardLedger;
use Domain\Aid\Service\PellCashPaymentLedger;
use Domain\Aid\ValueObject\AidReceipt;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellReceipt;
use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Finance\Event\JournalWasPosted;
use Domain\Finance\Event\LedgerBookWasPublished;
use Domain\Finance\Event\StudentAccountWasOpened;
use Domain\Finance\Journal;
use Domain\Finance\LedgerLine;
use Domain\Finance\Service\ExternalSourceLedger;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\AccountSource;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\SourcePostingTarget;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;

/** Aid's adapter to Finance's external source ledger: verifies aid and Pell postings against Aid history. */
final readonly class AidSourceLedger implements ExternalSourceLedger
{
    public function __construct(
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
        private PellAwardLedger $pellAwards,
        private PellCashPaymentLedger $pellCash,
    ) {
    }

    /** Aid installed through a LedgerControl, or a fail-closed refusal when another ledger is configured. */
    public static function of(LedgerControl $control): self
    {
        return $control->sources instanceof self ? $control->sources : throw new CorruptHistoryException();
    }

    public function posting(
        DomainEvent $event,
        #[\SensitiveParameter] AccountSource $source,
        array $book,
    ): SourcePostingTarget {
        return match ($source->key) {
            'aid_receipt' => new SourcePostingTarget($this->aidSource($event, $book)),
            'pell_receipt' => new SourcePostingTarget($this->pellSource($event, $book)),
            'pell_cash_receipt' => $this->pellCashTarget($event, $book),
            default => throw new CorruptHistoryException(),
        };
    }

    public function reversal(DomainEvent $event, string $returnKey, array $book, array $original): array
    {
        if ($returnKey !== 'aid_return') {
            throw new CorruptHistoryException();
        }
        return $this->aidSource($event, $book, $original);
    }

    public function journal(
        array $source,
        Journal $journal,
        StoredEvent $stored,
        int $net,
        LedgerControl $control,
    ): int {
        if (($source['kind'] ?? null) !== 'pell_return_bank') {
            throw new CorruptHistoryException();
        }
        $cash = $this->pellCash->load(new EntityId($source['payment_id'])) ?? throw new CorruptHistoryException();
        $parent = $this->pellAwards->load(new EntityId($cash['state']['payment']['award_id']))
        ?? throw new CorruptHistoryException();
        $this->pellCash->forAward($parent);
        $item = array_find($cash['history'], static fn(array $h): bool => $h['event_id'] === $source['event_id'])
        ?? throw new CorruptHistoryException();
        $a = $item['action'];
        if (
            !in_array($a['kind'], ['return_bank_recovered', 'return_bank_retry'], true) || $net !== 0 ||
            (string) $journal->aggregateId() !== $a['journal_id']
        ) {
            throw new CorruptHistoryException();
        }
        foreach ($cash['history'] as $prior) {
            if (
                $prior['version'] <= $item['version'] &&
                in_array($prior['action']['kind'], ['return_bank_recovered', 'return_bank_retry'], true)
            ) {
                $this->verifyReturnBankJournal($cash, $prior, $control);
            }
        }
        $facts = static fn(array $lines): array => array_map(static fn(LedgerLine $l): array =>
            ['account_id' => $l->accountId->value, 'minor' => $l->amount->minor], $lines);
        $expected = $facts(PellReturnBankRules::lines($a));
        if (LedgerSchema::hash($facts($journal->lines())) !== LedgerSchema::hash($expected)) {
            throw new CorruptHistoryException();
        }
        return 0;
    }

    /** Internal paired source verification; the caller establishes current student/financial authority. */
    public function verifyReturnBankJournal(
        #[\SensitiveParameter] array $cash,
        #[\SensitiveParameter] array $item,
        LedgerControl $control,
    ): void {
        $a = $item['action'];
        if (!in_array($a['kind'], ['return_bank_recovered', 'return_bank_retry'], true)) {
            throw new CorruptHistoryException();
        }
        $page = new HistoryReadBudget(maximumEvents: 2, maximumBytes: 131072, maximumMilliseconds: 2000)
            ->page($this->history, new StreamReference(new JournalId($a['journal_id']), 'journal'));
        $stored = $page->events[0] ?? throw new CorruptHistoryException();
        $source = $this->evidence->recordedEvent(new EntityId($item['event_id']));
        $configuration = $this->evidence->recordedEvent(new EntityId($a['accounting']['book_event_id']));
        if (
            $page->throughVersion !== 1 || count($page->events) !== 1 ||
            !$stored->event instanceof JournalWasPosted || $stored->event->playhead() !== 1 ||
            !$source->event instanceof PellCashPaymentWasRecorded ||
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $source->event->aggregateId() !== $cash['id'] || $a['payment_id'] !== $cash['id'] ||
            (string) $stored->event->aggregateId() !== $a['journal_id'] ||
            (string) $configuration->event->aggregateId() !== $a['accounting']['book_id'] ||
            $configuration->event->playhead() !== $a['accounting']['book_position'] ||
            LedgerSchema::hash($source->event->payload()['action']) !== LedgerSchema::hash($a) ||
            $stored->context->describe() !== $source->context->describe()
        ) {
            throw new CorruptHistoryException();
        }
        $control->validateDecision($configuration);
        $book = $configuration->event->payload()['definition'];
        $period = array_find($book['periods'], static fn(array $p): bool => $p['id'] === $a['accounting']['period_id']);
        $lines = [];
        foreach (PellReturnBankRules::lines($a) as $line) {
            if ($line->accountId->value === $book['receivable']['id']) {
                throw new CorruptHistoryException();
            }
            $lines[] = ['account_id' => $line->accountId->value, 'minor' => $line->amount->minor];
        }
        $expected = ['reference' => PellReturnBankRules::journalReference($a),
            'posted_on' => $a['posted_on'], 'currency' => 'USD', 'lines' => $lines,
            'actor_id' => $source->context->actor?->value];
        if (
            $book['currency'] !== 'USD' || $period === null ||
            $a['posted_on'] < $period['starts_on'] || $a['posted_on'] > $period['ends_on'] ||
            LedgerSchema::hash($stored->event->payload()) !== LedgerSchema::hash($expected) ||
            LedgerSchema::hash($stored->event->metadata()['ledger_accounting'] ?? null) !== LedgerSchema::hash(
                PellReturnBankRules::accounting($a, $item['event_id'])
            )
        ) {
            throw new CorruptHistoryException();
        }
    }

    /** Recipient cash leaves through its recorded asset; a program return also retains its reduced Pell credit. */
    private function pellCashTarget(DomainEvent $event, array $book): SourcePostingTarget
    {
        $a = $this->pellCashAction($event, $book);
        $offsets = [];
        foreach ($a['credit_allocations'] ?? [] as $r) {
            $counterpart = new EntityId($r['counterpart']['id']);
            $offsets[] = new LedgerLine($counterpart, new Money(-$r['amount_minor'], 'USD'));
            $offsets[] = new LedgerLine($counterpart, new Money($r['amount_minor'], 'USD'));
        }
        return new SourcePostingTarget($a['asset'], $offsets);
    }

    private function pellCashAction(DomainEvent $event, array $book): array
    {
        $receipt = new PellCashReceipt($event->metadata()['pell_cash_receipt']);
        $f = $receipt->facts;
        $cash = $this->pellCash->load(new EntityId($f['payment_id'])) ?? throw new CorruptHistoryException();
        $p = $cash['state']['payment'];
        $parent = $this->pellAwards->load(new EntityId($p['award_id'])) ?? throw new CorruptHistoryException();
        $this->pellCash->forAward($parent);
        $item = array_find($cash['history'], static fn(array $h): bool => $h['event_id'] === $f['event_id'])
        ?? throw new CorruptHistoryException();
        $a = $item['action'];
        if (!in_array($a['kind'], ['pay', 'restore', 'void_check', 'return_program'], true)) {
            throw new CorruptHistoryException();
        }
        $source = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $stream = new StreamReference(new AccountId($f['account_id']), 'student_account');
        $opening = $this->history->page($stream, limit: 1)->events[0] ?? throw new CorruptHistoryException();
        $period = array_find($parent['definition']['periods'], static fn(array $row): bool =>
            $row['source']['id'] === $p['source_id']);
        $expected = PellCashReceipt::fromAction($p, $a, $item['event_id']);
        if (
            !$source->event instanceof PellCashPaymentWasRecorded ||
            !$opening->event instanceof StudentAccountWasOpened ||
            (string) $event->aggregateId() !== $p['account_id'] ||
            (string) $source->event->aggregateId() !== $f['payment_id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            $opening->event->payload()['student_id'] !== $p['student_id'] || $period === null ||
            $opening->event->payload()['term_id'] !== $period['source']['period_id'] ||
            $a['cash_input']['period_id'] !== $period['source']['period_id'] ||
            $a['cash_input']['first_day'] !== $period['source']['starts_on'] ||
            $event->playhead() !== $a['account_position'] + 1 ||
            $event->payload()['type'] !== $receipt->type()->value ||
            $book['currency'] !== 'USD' || $a['asset']['id'] === $book['receivable']['id'] ||
            LedgerSchema::hash($f) !== LedgerSchema::hash($expected->facts)
        ) {
            throw new CorruptHistoryException();
        }
        $configuration = $this->evidence->recordedEvent(new EntityId($a['accounting']['book_event_id']));
        if (
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $configuration->event->aggregateId() !== $a['accounting']['book_id'] ||
            $configuration->event->playhead() !== $a['accounting']['book_position'] ||
            LedgerSchema::hash($configuration->event->payload()['definition']) !== LedgerSchema::hash($book) ||
            $a['posted_on'] !== $posting->context->effectiveAt
                ->setTimezone(new \DateTimeZone($a['accounting']['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        return $a;
    }

    private function pellSource(DomainEvent $event, array $book): array
    {
        $receipt = new PellReceipt($event->metadata()['pell_receipt']);
        $f = $receipt->facts;
        $source = $this->evidence->recordedEvent(new EntityId($f['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $award = $this->pellAwards->load(new EntityId($f['award_id'])) ?? throw new CorruptHistoryException();
        $position = array_find($award['history'], static fn(array $h): bool => $h['event_id'] === $f['event_id']);
        $d = $position['definition'] ?? [];
        $actions = $d['financial_actions'] ?? [];
        $action = $actions === [] ? null : $actions[count($actions) - 1];
        $period = array_find($d['periods'] ?? [], static fn(array $p): bool => $p['source']['id'] === $f['source_id']);
        $opening = $this->history->page(
            new StreamReference(new AccountId($f['account_id']), 'student_account'),
            limit: 1
        )->events[0] ?? throw new CorruptHistoryException();
        if (
            !$source->event instanceof PellAwardWasRecorded || $position === null ||
            $position['kind'] !== 'disburse' || $action === null || $period === null ||
            !$opening->event instanceof StudentAccountWasOpened ||
            $opening->event->payload()['student_id'] !== $d['student_id'] ||
            $opening->event->payload()['term_id'] !== $period['source']['period_id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            (string) $source->event->aggregateId() !== $f['award_id'] ||
            (string) $event->aggregateId() !== $action['account_id'] ||
            $event->playhead() !== $action['account_position'] + 1 ||
            $event->payload()['type'] !== 'payment' || $book['currency'] !== 'USD' ||
            $f['counterpart']['id'] === $book['receivable']['id'] ||
            LedgerSchema::hash($f) !== LedgerSchema::hash([
                'award_id' => $f['award_id'], 'event_id' => $f['event_id'], 'action_id' => $action['id'],
                'source_id' => $action['source_id'], 'account_id' => $action['account_id'],
                'minor' => $action['amount_minor'], 'currency' => 'USD', 'counterpart' => $action['counterpart'],
                'posted_on' => $action['posted_on'],
            ])
        ) {
            throw new CorruptHistoryException();
        }
        $configuration = $this->evidence->recordedEvent(new EntityId($action['accounting']['book_event_id']));
        if (
            !$configuration->event instanceof LedgerBookWasPublished ||
            (string) $configuration->event->aggregateId() !== $action['accounting']['book_id'] ||
            $configuration->event->playhead() !== $action['accounting']['book_position'] ||
            LedgerSchema::hash($configuration->event->payload()['definition']) !== LedgerSchema::hash($book) ||
            $action['posted_on'] !== $posting->context->effectiveAt
                ->setTimezone(new \DateTimeZone($action['accounting']['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        return $action['counterpart'];
    }

    private function aidSource(DomainEvent $event, array $book, ?array $original = null): array
    {
        $return = $original !== null;
        $facts = $event->metadata()['aid_receipt'] ?? null;
        $source = $this->evidence->recordedEvent(new EntityId($return
            ? $event->metadata()['aid_return'] : $facts['event_id']));
        $posting = $this->evidence->recordedEvent(new EntityId((string) $event->eventId()));
        $d = $source->event->payload()['definition'] ?? [];
        $package = new EntityId((string) $source->event->aggregateId());
        $line = array_find($d['lines'] ?? [], static fn(array $line): bool =>
            AidReceipt::forFund($package, new EntityId($line['fund_id']))->value
                === $event->payload()['operation_id']);
        if (
            !$source->event instanceof AidPackageWasRecorded || $line === null ||
            $d['status'] !== ($return ? 'returned' : 'disbursed') ||
            $d['account_id'] !== (string) $event->aggregateId() || $d['currency'] !== $book['currency'] ||
            $line['fund']['liability']['id'] === $book['receivable']['id'] ||
            $source->context->describe() !== $posting->context->describe() ||
            $d[$return ? 'return' : 'disbursement']['posted_on'] !==
                $posting->context->effectiveAt?->setTimezone(new \DateTimeZone($book['timezone']))->format('Y-m-d')
        ) {
            throw new CorruptHistoryException();
        }
        $fund = $this->evidence->recordedEvent(new EntityId($line['fund_event_id']));
        if (
            !$fund->event instanceof AidFundWasPublished ||
            (string) $fund->event->aggregateId() !== $line['fund_id'] ||
            $fund->event->playhead() !== $line['fund_version'] ||
            LedgerSchema::hash($fund->event->payload()['definition']) !== LedgerSchema::hash($line['fund'])
        ) {
            throw new CorruptHistoryException();
        }
        if ($return) {
            $paid = $this->evidence->recordedEvent(new EntityId($d['return']['event_id']));
            $paidDefinition = $paid->event->payload()['definition'] ?? [];
            $expected = $d;
            $expected['status'] = 'disbursed';
            $expected['return'] = null;
            if (
                !$paid->event instanceof AidPackageWasRecorded ||
                (string) $paid->event->aggregateId() !== $package->value || $original['type'] !== 'payment' ||
                $original['minor'] !== $line['minor'] ||
                LedgerSchema::hash($paidDefinition) !== LedgerSchema::hash($expected)
            ) {
                throw new CorruptHistoryException();
            }
        } elseif (
            LedgerSchema::hash($facts) !== LedgerSchema::hash([
            'package_id' => $package->value, 'event_id' => (string) $source->event->eventId(),
            'fund_id' => $line['fund_id'], 'minor' => $line['minor'], 'currency' => $d['currency'],
            'liability' => $line['fund']['liability']]) || $event->payload()['minor'] !== $line['minor']
        ) {
            throw new CorruptHistoryException();
        }
        return $line['fund']['liability'];
    }
}
