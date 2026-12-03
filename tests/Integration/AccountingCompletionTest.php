<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\JournalId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;

final class AccountingCompletionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
    }

    private function fixture(): array
    {
        $g = new PaymentGatewayFixture();
        $liability = $g->ledger->addAccount('UNEARN', 'Fictional unearned fees', 'USD', 'liability');
        $expense = $g->ledger->addAccount('COST', 'Fictional processing cost', 'USD', 'expense');
        $mapping = ['cash' => $g->bank->value, 'liability' => $liability->value, 'expense' => $expense->value,
            'application' => $g->income->value, 'transcript' => $g->income->value, 'recognition' => 'acceptance'];
        $service = $g->sis->studentLedger();
        $review = $service->reviewServiceFees('USD', $mapping, 'Fictional approved fee recognition.');
        $service->confirm($review['review_token']);
        return [$g, $mapping, new EntityId($g->sis->sql->rows('sis_gl_periods')[0]['id'])];
    }

    private function expense(PaymentGatewayFixture $g, string $reference = 'COST.COMPLETION'): array
    {
        return $g->sis->studentLedger()->reviewExpense(
            'USD',
            150,
            $g->bank,
            $reference,
            '2026-08-10',
            '  Fictional actual processor charge.  '
        );
    }

    private function facts(PaymentGatewayFixture $g): array
    {
        $facts = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_gl_books',
            'sis_gl_periods', 'sis_gl_movements', 'sis_journals', 'sis_ledger_accounts'] as $table
        ) {
            $facts[$table] = $g->sis->sql->rows($table);
        }
        return $facts;
    }

    public static function changes(): iterable
    {
        yield 'actual reversal of the staged expense' => ['reversal'];
        yield 'actual second posting in the selected period' => ['posting'];
        yield 'actual publication of a different fee policy' => ['mapping'];
        yield 'selected chart account changed during audit' => ['account'];
        yield 'period routing version damaged during audit' => ['period'];
    }

    #[DataProvider('changes')]
    public function testExpenseCannotEscapeItsFinalReviewedSources(string $change): void
    {
        [$g, $mapping, $period] = $this->fixture();
        $review = $this->expense($g);
        $before = $this->facts($g);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $g,
            $mapping,
            $period,
            $change
): void {
            $g->sis->audit->record($actor, $action, $subject);
            if ($action !== 'ledger.expense') {
                return;
            }
            if ($change === 'reversal') {
                $g->ledger->reverse(new JournalId($subject->value), 1, 'Fictional actual reversal.');
            } elseif ($change === 'posting') {
                $next = $g->sis->studentLedger()->reviewExpense(
                    'USD',
                    75,
                    $g->bank,
                    'COST.SECOND',
                    '2026-08-10',
                    'Fictional second actual charge.'
                );
                $g->sis->studentLedger()->confirm($next['review_token']);
            } elseif ($change === 'mapping') {
                $mapping['recognition'] = 'receipt';
                $next = $g->sis->studentLedger()->reviewServiceFees('USD', $mapping, 'Fictional policy change.');
                $g->sis->studentLedger()->confirm($next['review_token']);
            } elseif ($change === 'account') {
                $g->sis->sql->update('sis_ledger_accounts', ['kind' => 'income'], ['id' => $mapping['expense']]);
            } else {
                $row = $g->sis->sql->one('sis_gl_periods', ['id' => $period->value]);
                $g->sis->sql->update('sis_gl_periods', ['position' => $row['position'] + 1], ['id' => $period->value]);
            }
        });
        try {
            $g->sis->studentLedger($audit)->confirm($review['review_token']);
            self::fail('A changed accounting decision returned a successful completion.');
        } catch (ConcurrentModificationException | CorruptHistoryException) {
            self::assertSame($before, $this->facts($g));
        }
    }

    public static function reconciliationChanges(): iterable
    {
        yield 'actual new posting' => ['posting'];
        yield 'actual new mapping publication' => ['mapping'];
    }

    #[DataProvider('reconciliationChanges')]
    public function testReconciliationRefusesStaleCompletionAndPreservesCommittedFinancialFacts(string $change): void
    {
        [$g, $mapping, $period] = $this->fixture();
        $first = $this->expense($g);
        $g->sis->studentLedger()->confirm($first['review_token']);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $g,
            $mapping,
            $change
): void {
            $g->sis->audit->record($actor, $action, $subject);
            if ($action !== 'ledger.reconciliation_read') {
                return;
            }
            if ($change === 'posting') {
                $next = $g->sis->studentLedger()->reviewExpense(
                    'USD',
                    75,
                    $g->bank,
                    'COST.SECOND',
                    '2026-08-10',
                    'Fictional second actual charge.'
                );
            } else {
                $mapping['recognition'] = 'receipt';
                $next = $g->sis->studentLedger()->reviewServiceFees('USD', $mapping, 'Fictional policy change.');
            }
            $g->sis->studentLedger()->confirm($next['review_token']);
        });
        try {
            $g->sis->studentLedger($audit)->reconcile($period);
            self::fail('Reconciliation reported a stale verified completion.');
        } catch (ConcurrentModificationException) {
            $fresh = $g->sis->studentLedger()->reconcile($period);
            self::assertTrue($fresh['done']);
            self::assertSame($change === 'posting' ? 2 : 1, $fresh['total']);
            self::assertSame('0', $fresh['ar_net_minor']);
            self::assertCount($change === 'posting' ? 2 : 1, $g->sis->sql->rows('sis_journals'));
            self::assertSame([], $g->sis->sql->rows('sis_account_entries'));
        }
    }

    public function testAnAcceptedExpenseRetryRetainsItsOriginalReceiptAfterReversalAndExpiry(): void
    {
        [$g] = $this->fixture();
        $review = $this->expense($g);
        self::assertSame('Fictional actual processor charge.', $review['reason']);
        $accepted = $g->sis->studentLedger()->confirm($review['review_token']);
        $g->ledger->reverse(new JournalId($accepted['id']), 1, 'Fictional later correction.');
        $g->sis->clock->time = $g->sis->clock->now()->modify('+30 minutes');
        $before = $this->facts($g);
        self::assertSame($accepted, $g->sis->studentLedger()->confirm($review['review_token']));
        self::assertSame($before, $this->facts($g));
        self::assertTrue($g->sis->journalRepository()->get(new JournalId($accepted['id']))->isReversed());
    }
}
