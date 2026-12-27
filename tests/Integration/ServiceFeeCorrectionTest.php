<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;

/**
 * A staff payment, completed refund or account credit recorded in error is corrected by a new attributed
 * decision. The original entry and its journal stay recorded; reversing entries undo their effect.
 */
final class ServiceFeeCorrectionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
    }

    private function configured(string $recognition = 'acceptance'): array
    {
        $g = new PaymentGatewayFixture();
        $liability = $g->ledger->addAccount('UNEARN', 'Fictional unearned fees', 'USD', 'liability');
        $expense = $g->ledger->addAccount('COST', 'Fictional processing cost', 'USD', 'expense');
        $input = ['cash' => $g->bank->value, 'liability' => $liability->value, 'expense' => $expense->value,
            'application' => $g->income->value, 'transcript' => $g->income->value, 'recognition' => $recognition];
        $r = $g->sis->studentLedger()->reviewServiceFees('USD', $input, 'Approve fictional fee recognition.');
        $g->sis->studentLedger()->confirm($r['review_token']);
        return [$g, $liability];
    }

    /** @return array{\Domain\Student\Student, EntityId, AccountId} */
    private function assess(PaymentGatewayFixture $g): array
    {
        $s = $g->sis->student();
        $g->sis->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        $fee = $g->sis->fees()->prepare($s->personId, 'transcript', ['student_id' => $s->id->value], 'staff');
        $account = StudentAccount::open(new AccountId(), $s->id, $g->sis->term, 'USD');
        $g->sis->saveAccount($account);
        return [$s, new EntityId($fee['fee_id']), new AccountId((string) $account->aggregateId())];
    }

    private function confirm(PaymentGatewayFixture $g, array $r): array
    {
        return $g->sis->fees()->confirm(
            new EntityId($r['fee_id']),
            new EntityId($r['operation_id']),
            $r['action'],
            $r['details'],
            $r['reason'],
            $r['revision'],
            $r['review_token']
        );
    }

    private function pay(PaymentGatewayFixture $g, EntityId $fee, int $minor = 2500): array
    {
        $r = $g->sis->fees()->review($fee, 'payment', ['minor' => $minor, 'method' => 'cash',
            'reference' => 'Fictional receipt'], 'Fictional received fee.');
        $this->confirm($g, $r);
        return $r;
    }

    private function refund(PaymentGatewayFixture $g, EntityId $fee, array $payment, int $minor): array
    {
        $r = $g->sis->fees()->review($fee, 'refund', ['payment_id' => $payment['operation_id'], 'minor' => $minor,
            'reference' => 'Fictional completed refund ' . $minor], 'Fictional cash refund.');
        $this->confirm($g, $r);
        return $r;
    }

    private function credit(
        PaymentGatewayFixture $g,
        EntityId $fee,
        array $payment,
        AccountId $account,
        int $minor,
    ): array {
        $r = $g->sis->fees()->review($fee, 'credit', ['payment_id' => $payment['operation_id'], 'minor' => $minor,
            'account_id' => (string) $account], 'Fictional excess moved to the student account.');
        $this->confirm($g, $r);
        return $r;
    }

    private function correction(PaymentGatewayFixture $g, EntityId $fee, string $action, string $id): array
    {
        return $g->sis->fees()->review(
            $fee,
            $action,
            [substr($action, 5) . '_id' => $id],
            'Fictional entry recorded in error.',
        );
    }

    /** Net movement per ledger account in the latest journal, summing repeated accounts. */
    private function last(PaymentGatewayFixture $g): array
    {
        $rows = $g->sis->sql->rows('sis_journals');
        $journal = $g->sis->journalRepository()->get(new JournalId($rows[array_key_last($rows)]['id']));
        $facts = [];
        foreach ($journal->lines() as $line) {
            $facts[$line->accountId->value] = ($facts[$line->accountId->value] ?? 0) + $line->amount->minor;
        }
        $facts = array_filter($facts);
        ksort($facts);
        return $facts;
    }

    private function expected(array $facts): array
    {
        ksort($facts);
        return $facts;
    }

    private function receivable(PaymentGatewayFixture $g): string
    {
        return $g->sis->studentLedger()->overview('USD')['book']['definition']['receivable']['id'];
    }

    private function reconcile(PaymentGatewayFixture $g): array
    {
        $period = $g->sis->studentLedger()->overview('USD')['periods'][0];
        return $g->sis->studentLedger()->reconcile(new EntityId($period['id']));
    }

    public function testAStaffPaymentRecordedInErrorIsRemovedWithAReversingJournalAndStaysInHistory(): void
    {
        [$g, $liability] = $this->configured();
        [, $fee] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee);
        $journals = $g->sis->sql->rows('sis_journals');
        $events = $g->sis->sql->rows('sis_history_events');
        self::assertSame(
            [['action' => 'void_payment', 'id' => $payment['operation_id'], 'payment_id' => $payment['operation_id'],
                'minor' => 2500, 'reference' => 'Fictional receipt']],
            $fees->show($fee, 'staff')['correctable'],
        );

        $review = $this->correction($g, $fee, 'void_payment', $payment['operation_id']);
        self::assertSame(['payment_id' => $payment['operation_id'], 'minor' => 2500], $review['details']);
        $receipt = $this->confirm($g, $review);
        self::assertSame('recorded', $receipt['status']);

        // The original journal is untouched and a separate journal reverses the received cash.
        self::assertSame($journals, array_slice($g->sis->sql->rows('sis_journals'), 0, count($journals)));
        self::assertCount(count($journals) + 1, $g->sis->sql->rows('sis_journals'));
        self::assertSame($this->expected([$g->bank->value => -2500, $liability->value => 2500]), $this->last($g));
        foreach ($events as $row) {
            self::assertContains($row, $g->sis->sql->rows('sis_history_events'));
        }

        $staff = $fees->show($fee, 'staff');
        self::assertSame(0, $staff['net_minor']);
        self::assertFalse($staff['cleared']);
        self::assertSame([], $staff['payments']);
        self::assertArrayNotHasKey('correctable', $staff);
        self::assertSame([['action' => 'payment', 'payment_id' => $payment['operation_id'], 'minor' => 2500,
            'id' => $payment['operation_id'], 'reference' => 'Fictional receipt']], $staff['corrected']);
        $owner = $fees->show($fee, 'owner');
        self::assertSame(
            [['action' => 'payment', 'payment_id' => $payment['operation_id'], 'minor' => 2500]],
            $owner['corrected']
        );
        self::assertStringNotContainsString('Fictional receipt', json_encode($owner));

        $history = $fees->timeline($fee, 'staff');
        self::assertSame('void_payment', $history['items'][0]['action']);
        self::assertSame(2, $history['items'][0]['corrects_version']);
        self::assertSame(2, $history['items'][0]['payment_version']);
        self::assertSame('Fictional entry recorded in error.', $history['items'][0]['reason']);
        self::assertSame(
            ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 2500, 'excess_minor' => 0],
            $history['items'][0]['balance_after'],
        );
        self::assertSame('payment', $history['items'][1]['action']);
        self::assertNull($fees->timeline($fee, 'owner')['items'][0]['reason']);
        $breakdown = $fees->timeline($fee, 'staff', 201, 2);
        self::assertSame(2500, $breakdown['corrected_minor']);
        $selected = $fees->timeline($fee, 'staff', 201, 2, 3);
        self::assertSame(0, $selected['payment_net_after_minor']);

        // An interrupted confirmation and the recorded-decision check recover the same correction.
        $rows = $g->sis->sql->rows('sis_journals');
        self::assertSame($receipt, $this->confirm($g, $review));
        self::assertSame($receipt, $fees->receipt(
            $fee,
            new EntityId($review['operation_id']),
            'void_payment',
            $review['details'],
            $review['reason'],
            $review['revision'],
            $review['review_token']
        ));
        self::assertSame($rows, $g->sis->sql->rows('sis_journals'));
        $found = $fees->findReceipt($fee, new EntityId($review['operation_id']));
        self::assertSame('void_payment', $found['action']);
        self::assertSame($payment['operation_id'], $found['payment_id']);

        // A correction is final: the corrected payment cannot be corrected again or refunded.
        try {
            $this->correction($g, $fee, 'void_payment', $payment['operation_id']);
            self::fail('A corrected payment cannot be corrected twice.');
        } catch (ValidationException) {
        }
        try {
            $this->correction($g, $fee, 'void_payment', $review['operation_id']);
            self::fail('A correction cannot itself be corrected.');
        } catch (ValidationException) {
        }
        try {
            $fees->review($fee, 'refund', ['payment_id' => $payment['operation_id'], 'minor' => 100,
                'reference' => 'Fictional late refund'], 'Fictional cash refund.');
            self::fail('A corrected payment has nothing to refund.');
        } catch (ValidationException) {
        }
        self::assertTrue($this->reconcile($g)['done']);
    }

    public function testUnderReceiptRecognitionTheCorrectionReturnsRecognizedIncome(): void
    {
        [$g] = $this->configured('receipt');
        [, $fee] = $this->assess($g);
        $payment = $this->pay($g, $fee);
        self::assertSame($this->expected([$g->bank->value => 2500, $g->income->value => -2500]), $this->last($g));
        $this->confirm($g, $this->correction($g, $fee, 'void_payment', $payment['operation_id']));
        self::assertSame($this->expected([$g->bank->value => -2500, $g->income->value => 2500]), $this->last($g));
        self::assertTrue($this->reconcile($g)['done']);
    }

    public function testAPaymentIsCorrectedOnlyAfterRefundsTakenFromItAndARefundCorrectionRestoresIt(): void
    {
        [$g, $liability] = $this->configured();
        [, $fee] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee, 3000);
        $refund = $this->refund($g, $fee, $payment, 500);
        self::assertSame(['void_refund'], array_column($fees->show($fee, 'staff')['correctable'], 'action'));
        try {
            $this->correction($g, $fee, 'void_payment', $payment['operation_id']);
            self::fail('A payment with a refund taken from it needs that refund corrected first.');
        } catch (ValidationException $error) {
            self::assertStringContainsString('before the payment itself', json_encode($error->errors));
        }

        $review = $this->correction($g, $fee, 'void_refund', $refund['operation_id']);
        self::assertSame(['refund_id' => $refund['operation_id'], 'payment_id' => $payment['operation_id'],
            'minor' => 500], $review['details']);
        $this->confirm($g, $review);
        self::assertSame($this->expected([$g->bank->value => 500, $liability->value => -500]), $this->last($g));
        $show = $fees->show($fee, 'staff');
        self::assertSame(3000, $show['net_minor']);
        self::assertSame([], $show['refunds']);
        self::assertSame('refund', $show['corrected'][0]['action']);
        self::assertSame($refund['operation_id'], $show['corrected'][0]['id']);
        $breakdown = $fees->timeline($fee, 'staff', 201, 2);
        self::assertSame(0, $breakdown['refund_minor']);
        self::assertSame(['refund', 'void_refund'], array_column($breakdown['adjustments'], 'action'));
        self::assertSame(3, $breakdown['adjustments'][1]['corrects_version']);
        // The whole receipt can be refunded again, and the payment itself is now correctable.
        self::assertSame(['void_payment'], array_column($show['correctable'], 'action'));
        $this->confirm($g, $this->correction($g, $fee, 'void_payment', $payment['operation_id']));
        self::assertSame(0, $fees->show($fee, 'staff')['net_minor']);
        self::assertTrue($this->reconcile($g)['done']);
    }

    public function testACreditRecordedInErrorIsReversedOnTheStudentAccountWithBalancedOffsets(): void
    {
        [$g, $liability] = $this->configured('receipt');
        [, $fee, $account] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee, 3000);
        $credit = $this->credit($g, $fee, $payment, $account, 1000);
        self::assertSame(-1000, $g->sis->accounts->get($account)->balance()->minor);
        $journals = $g->sis->sql->rows('sis_journals');

        $review = $this->correction($g, $fee, 'void_credit', $credit['operation_id']);
        self::assertSame((string) $account, $review['details']['account_id']);
        self::assertSame(1000, $review['details']['minor']);
        $receipt = $this->confirm($g, $review);

        // The account reversal posts the only journal: receivable back, unearned fees and income restored.
        self::assertCount(count($journals) + 1, $g->sis->sql->rows('sis_journals'));
        self::assertSame($this->expected([$this->receivable($g) => 1000, $liability->value => -500,
            $g->income->value => -500]), $this->last($g));
        $saved = $g->sis->accounts->get($account);
        self::assertSame(0, $saved->balance()->minor);
        self::assertTrue($saved->isReversed(new EntityId($credit['operation_id'])));
        $show = $fees->show($fee, 'staff');
        self::assertSame(3000, $show['net_minor']);
        self::assertSame([], $show['credits']);
        self::assertSame((string) $account, $show['corrected'][0]['account_id']);
        self::assertStringNotContainsString((string) $account, json_encode($fees->show($fee, 'owner')));

        // A retry neither reverses the account again nor posts another journal.
        $rows = $g->sis->sql->rows('sis_journals');
        self::assertSame($receipt, $this->confirm($g, $review));
        self::assertSame($rows, $g->sis->sql->rows('sis_journals'));
        self::assertSame(0, $g->sis->accounts->get($account)->balance()->minor);
        $found = $fees->findReceipt($fee, new EntityId($review['operation_id']));
        self::assertSame($credit['operation_id'], $found['corrected_id']);
        self::assertSame((string) $account, $found['account_id']);

        $scan = $this->reconcile($g);
        self::assertTrue($scan['done']);
        self::assertSame('0', $scan['ar_net_minor']);
    }

    public function testACreditAlreadyUsedOnTheAccountLeavesTheAmountDueThere(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $saved = $g->sis->accounts->get($account);
        $saved->post(EntityId::generate(), EntryType::Charge, new Money(500, 'USD'), $g->sis->access->actor);
        $g->sis->saveAccount($saved);
        $credit = $this->credit($g, $fee, $payment, $account, 500);
        self::assertSame(0, $g->sis->accounts->get($account)->balance()->minor);
        $this->confirm($g, $this->correction($g, $fee, 'void_credit', $credit['operation_id']));
        // Like an aid return, the reversal restores the charge the credit had paid.
        self::assertSame(500, $g->sis->accounts->get($account)->balance()->minor);
        self::assertSame(3000, $g->sis->fees()->show($fee, 'staff')['net_minor']);
        self::assertTrue($this->reconcile($g)['done']);
    }

    public function testCorrectingCreditNeedsTheAccountPostingDutyAtReviewAndConfirmation(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $credit = $this->credit($g, $fee, $payment, $account, 500);
        $review = $this->correction($g, $fee, 'void_credit', $credit['operation_id']);
        $access = $g->sis->access;
        $access->staff = false;
        $access->grants = ['sis:fees:manage', 'sis:person:manage', 'sis:student:read'];
        $offered = $g->sis->fees()->show($fee, 'staff')['correctable'] ?? [];
        self::assertNotContains('void_credit', array_column($offered, 'action'));
        try {
            $this->correction($g, $fee, 'void_credit', $credit['operation_id']);
            self::fail('Reviewing a credit correction needs the account posting duty.');
        } catch (AccessDeniedException) {
        }
        try {
            $this->confirm($g, $review);
            self::fail('Account posting duty is checked again at confirmation.');
        } catch (AccessDeniedException) {
        }
        self::assertSame(-500, $g->sis->accounts->get($account)->balance()->minor);
        $access->staff = true;
        $this->confirm($g, $review);
        self::assertSame(0, $g->sis->accounts->get($account)->balance()->minor);
    }

    public function testAConcurrentChangeNeedsAFreshReview(): void
    {
        [$g] = $this->configured();
        [, $fee] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $refund = $this->refund($g, $fee, $payment, 500);
        $stale = $this->correction($g, $fee, 'void_refund', $refund['operation_id']);
        $this->refund($g, $fee, $payment, 200);
        try {
            $this->confirm($g, $stale);
            self::fail('A correction reviewed before another change must be reviewed again.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame(2300, $g->sis->fees()->show($fee, 'staff')['net_minor']);
    }

    public function testCorrectingAPaymentAfterAcceptanceKeepsTheRequest(): void
    {
        [$g] = $this->configured();
        [$student, $fee] = $this->assess($g);
        $payment = $this->pay($g, $fee);
        $g->campus->service->requestTranscript($fee, $student->id, 'pickup', '');
        $applied = $g->sis->fees()->show($fee, 'staff')['applied_to'];
        self::assertNotNull($applied);
        $this->confirm($g, $this->correction($g, $fee, 'void_payment', $payment['operation_id']));
        $after = $g->sis->fees()->show($fee, 'staff');
        self::assertSame($applied, $after['applied_to']);
        self::assertSame(0, $after['net_minor']);
        // Recognized income at acceptance returns with the cash, as a refund after acceptance would.
        self::assertSame($this->expected([$g->bank->value => -2500, $g->income->value => 2500]), $this->last($g));
        self::assertTrue($this->reconcile($g)['done']);
    }

    public function testAnUnmappedFeeCorrectionPostsNoJournal(): void
    {
        $g = new PaymentGatewayFixture();
        $g->sis->studentLedger();
        [, $fee] = $this->assess($g);
        $payment = $this->pay($g, $fee);
        $journals = $g->sis->sql->rows('sis_journals');
        $this->confirm($g, $this->correction($g, $fee, 'void_payment', $payment['operation_id']));
        self::assertSame($journals, $g->sis->sql->rows('sis_journals'));
        self::assertSame(0, $g->sis->fees()->show($fee, 'staff')['net_minor']);
    }
}
