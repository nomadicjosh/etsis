<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\JournalId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PaymentGatewayFixture;

/** Paid service-fee money moved to the student's account stays distinct from cash refunds and the charge. */
final class ServiceFeeCreditTest extends TestCase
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
    private function assess(PaymentGatewayFixture $g, string $currency = 'USD'): array
    {
        $s = $g->sis->student();
        $g->sis->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        $fee = $g->sis->fees()->prepare($s->personId, 'transcript', ['student_id' => $s->id->value], 'staff');
        $account = StudentAccount::open(new AccountId(), $s->id, $g->sis->term, $currency);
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

    private function credit(
        PaymentGatewayFixture $g,
        EntityId $fee,
        array $payment,
        AccountId $account,
        int $minor,
    ): array {
        return $g->sis->fees()->review($fee, 'credit', ['payment_id' => $payment['operation_id'], 'minor' => $minor,
            'account_id' => (string) $account], 'Fictional excess moved to the student account.');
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

    private function receivable(PaymentGatewayFixture $g): string
    {
        return $g->sis->studentLedger()->overview('USD')['book']['definition']['receivable']['id'];
    }

    private function expected(array $facts): array
    {
        ksort($facts);
        return $facts;
    }

    private function reconcile(PaymentGatewayFixture $g): array
    {
        $period = $g->sis->studentLedger()->overview('USD')['periods'][0];
        return $g->sis->studentLedger()->reconcile(new EntityId($period['id']));
    }

    public function testExcessMovesToTheStudentAccountBeforeRecognitionAndStaysDistinct(): void
    {
        [$g, $liability] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee, 3000);
        $before = $fees->show($fee, 'staff');
        self::assertSame([['id' => (string) $account, 'term_id' => $g->sis->term->value,
            'term_code' => $before['credit_accounts'][0]['term_code']]], $before['credit_accounts']);
        $journals = count($g->sis->sql->rows('sis_journals'));

        $review = $this->credit($g, $fee, $payment, $account, 500);
        self::assertSame((string) $account, $review['details']['account_id']);
        $receipt = $this->confirm($g, $review);

        self::assertSame('recorded', $receipt['status']);
        self::assertCount($journals + 1, $g->sis->sql->rows('sis_journals'));
        self::assertSame(
            $this->expected([$liability->value => 500, $this->receivable($g) => -500]),
            $this->last($g)
        );
        $after = $fees->show($fee, 'staff');
        self::assertSame(2500, $after['net_minor']);
        self::assertSame([], $after['refunds']);
        self::assertEquals([['payment_id' => $payment['operation_id'], 'minor' => 500,
            'account_id' => (string) $account]], $after['credits']);
        self::assertEquals([['payment_id' => $payment['operation_id'], 'minor' => 3000,
            'currency' => 'USD', 'channel' => 'staff']], $fees->show($fee, 'owner')['payments']);
        self::assertEquals(
            [['payment_id' => $payment['operation_id'], 'minor' => 500]],
            $fees->show($fee, 'owner')['credits'],
        );
        $saved = $g->sis->accounts->get($account);
        self::assertSame(-500, $saved->balance()->minor);
        $entry = $saved->entry(new EntityId($review['operation_id']));
        self::assertSame('payment', $entry['type']);
        self::assertSame($fee->value, $entry['service_fee_id']);
        self::assertNull($saved->paymentDetails(new EntityId($review['operation_id'])));

        // An interrupted confirmation is recovered without a second credit, entry or journal.
        $rows = $g->sis->sql->rows('sis_journals');
        self::assertSame($receipt, $this->confirm($g, $review));
        $check = $fees->receipt(
            $fee,
            new EntityId($review['operation_id']),
            'credit',
            $review['details'],
            $review['reason'],
            $review['revision'],
            $review['review_token'],
        );
        self::assertSame($receipt, $check);
        self::assertSame($rows, $g->sis->sql->rows('sis_journals'));

        $found = $fees->findReceipt($fee, new EntityId($review['operation_id']));
        self::assertSame('credit', $found['action']);
        self::assertSame((string) $account, $found['account_id']);
        self::assertSame($payment['operation_id'], $found['payment_id']);
        self::assertSame(
            ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 0, 'excess_minor' => 0],
            $found['balance_after']
        );

        $scan = $this->reconcile($g);
        self::assertTrue($scan['done']);
        self::assertSame('-500', $scan['ar_net_minor']);
    }

    public function testCreditAfterReceiptRecognitionReturnsIncomeLikeARefundWouldButWithoutCash(): void
    {
        [$g, $liability] = $this->configured('receipt');
        [$student, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $this->confirm($g, $this->credit($g, $fee, $payment, $account, 1000));
        // 500 of excess liability and 500 of recognized income move to receivables; no cash moves.
        self::assertSame($this->expected([$liability->value => 500, $g->income->value => 500,
            $this->receivable($g) => -1000]), $this->last($g));
        $this->confirm($g, $this->credit($g, $fee, $payment, $account, 500));
        self::assertSame($this->expected([$g->income->value => 500, $this->receivable($g) => -500]), $this->last($g));
        self::assertSame(1500, $g->sis->fees()->show($fee, 'staff')['net_minor']);
        self::assertSame(-1500, $g->sis->accounts->get($account)->balance()->minor);
        $scan = $this->reconcile($g);
        self::assertTrue($scan['done']);
        self::assertSame('-1500', $scan['ar_net_minor']);
        // Before acceptance, moving money off the fee reopens the unpaid balance, as a cash refund would.
        self::assertFalse($g->sis->fees()->show($fee, 'owner')['cleared']);
        self::assertNotNull($student);
    }

    public function testCreditAfterAcceptanceKeepsTheRequestAndReversesRecognizedIncome(): void
    {
        [$g, $liability] = $this->configured();
        [$student, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee);
        $g->campus->service->requestTranscript($fee, $student->id, 'pickup', '');
        $applied = $g->sis->fees()->show($fee, 'staff')['applied_to'];
        $this->confirm($g, $this->credit($g, $fee, $payment, $account, 2500));
        self::assertSame($this->expected([$g->income->value => 2500, $this->receivable($g) => -2500]), $this->last($g));
        $after = $g->sis->fees()->show($fee, 'staff');
        self::assertSame($applied, $after['applied_to']);
        self::assertSame(0, $after['net_minor']);
        self::assertArrayNotHasKey($liability->value, $this->last($g));
    }

    public function testCreditsAndRefundsShareTheReceiptLimitAndAConcurrentChangeNeedsAFreshReview(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee, 1000);
        $stale = $this->credit($g, $fee, $payment, $account, 600);
        $this->confirm($g, $fees->review($fee, 'refund', ['payment_id' => $payment['operation_id'], 'minor' => 600,
            'reference' => 'Fictional completed refund'], 'Fictional cash refund.'));
        try {
            $this->confirm($g, $stale);
            self::fail('A credit reviewed before the refund must be reviewed again.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame(0, $g->sis->accounts->get($account)->balance()->minor);
        try {
            $this->credit($g, $fee, $payment, $account, 401);
            self::fail('A credit cannot exceed what remains on the receipt.');
        } catch (ValidationException) {
        }
        $this->confirm($g, $this->credit($g, $fee, $payment, $account, 400));
        $show = $fees->show($fee, 'staff');
        self::assertSame(0, $show['net_minor']);
        self::assertSame(600, $show['refunds'][0]['minor']);
        self::assertSame(400, $show['credits'][0]['minor']);
        $breakdown = $fees->timeline($fee, 'staff', 201, 2);
        self::assertSame(600, $breakdown['refund_minor']);
        self::assertSame(400, $breakdown['credit_minor']);
        self::assertSame(['refund', 'credit'], array_column($breakdown['adjustments'], 'action'));
    }

    public function testOnlyTheStudentsAccountInTheFeeCurrencyCanReceiveCredit(): void
    {
        [$g] = $this->configured();
        [, $fee] = $this->assess($g, 'CAD');
        $payment = $this->pay($g, $fee);
        $show = $g->sis->fees()->show($fee, 'staff');
        self::assertSame('no_account', $show['credit_block']);
        $cad = new AccountId($g->sis->sql->rows('sis_student_accounts')[0]['id']);
        $other = $g->sis->student();
        $foreign = StudentAccount::open(new AccountId(), $other->id, $g->sis->term, 'USD');
        $g->sis->saveAccount($foreign);
        foreach ([$cad, new AccountId((string) $foreign->aggregateId()), new AccountId()] as $wrong) {
            try {
                $this->credit($g, $fee, $payment, $wrong, 100);
                self::fail('Only the fee holder\'s account in the fee currency can be chosen.');
            } catch (ValidationException) {
            }
        }
        self::assertSame([], $g->sis->fees()->show($fee, 'staff')['credits']);
    }

    public function testAProspectWithoutAStudentRecordCanOnlyReceiveACashRefund(): void
    {
        [$g] = $this->configured();
        $f = $g->sis;
        $person = $f->legacyPerson($f->access->actor, 'Fictional', 'Prospect')->id;
        $forms = new \Domain\Admissions\Service\ApplicationFormService(
            new \Infrastructure\Persistence\Repository\SqlApplicationFormRepository($f->sql),
            $f->admissionsService(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->submissionService()
        );
        $form = $forms->save(null, $f->program, 'Fictional fee form', [
            ['key' => 'statement', 'label' => 'Fictional statement', 'type' => 'textarea', 'required' => true],
        ], null);
        $forms->publish($form->id, 0);
        $f->fees()->savePolicy('application', 0, 2500, 'USD', true);
        $quote = $f->fees()->prepare($person, 'application', ['program_id' => $f->program->value,
            'term_id' => $f->term->value], 'owner');
        $fee = new EntityId($quote['fee_id']);
        $payment = $this->pay($g, $fee);
        self::assertSame('no_student', $f->fees()->show($fee, 'staff')['credit_block']);
        $this->expectException(ValidationException::class);
        $this->credit($g, $fee, $payment, new AccountId(), 100);
    }

    public function testAnUnmappedFeeInAnActiveLedgerCannotBeCredited(): void
    {
        $g = new PaymentGatewayFixture();
        [, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee);
        self::assertSame('accounting', $g->sis->fees()->show($fee, 'staff')['credit_block']);
        $this->expectException(ValidationException::class);
        $this->credit($g, $fee, $payment, $account, 100);
    }

    public function testAccountPostingDutyIsRequiredAtReviewConfirmationAndRetry(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $review = $this->credit($g, $fee, $payment, $account, 500);
        $access = $g->sis->access;
        $access->staff = false;
        $access->grants = ['sis:fees:manage', 'sis:person:manage', 'sis:student:read'];
        self::assertArrayNotHasKey('credit_accounts', $g->sis->fees()->show($fee, 'staff'));
        self::assertArrayNotHasKey('credit_block', $g->sis->fees()->show($fee, 'staff'));
        try {
            $this->confirm($g, $review);
            self::fail('Account posting duty is checked again at confirmation.');
        } catch (AccessDeniedException) {
        }
        self::assertSame(0, $g->sis->accounts->get($account)->balance()->minor);
        $access->staff = true;
        $receipt = $this->confirm($g, $review);
        $access->staff = false;
        try {
            $this->confirm($g, $review);
            self::fail('An accepted retry still needs the account posting duty.');
        } catch (AccessDeniedException) {
        }
        $access->staff = true;
        self::assertSame($receipt, $this->confirm($g, $review));
    }

    public function testTheAccountCannotReverseOrCorrectAFeeCreditButCanRefundItAsOrdinaryCredit(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $payment = $this->pay($g, $fee, 3000);
        $review = $this->credit($g, $fee, $payment, $account, 500);
        $this->confirm($g, $review);
        $saved = $g->sis->accounts->get($account);
        $operation = new EntityId($review['operation_id']);
        self::assertFalse($saved->canCorrectAmount($operation));
        self::assertFalse($saved->canRefundPayment($operation));
        try {
            $saved->reversalBalance($operation);
            self::fail('A fee credit is resolved on its fee, not reversed on the account.');
        } catch (\DomainException) {
        }
        // Like any account credit, it can later be refunded through the ordinary account refund.
        self::assertSame(0, $saved->postingBalance(
            \Domain\Finance\Enum\EntryType::Refund,
            new \Domain\Finance\ValueObject\Money(500, 'USD'),
        )->minor);
    }

    public function testACancelledRequestIsShownToStaffWithoutAnAutomaticRefund(): void
    {
        [$g] = $this->configured();
        [$student, $fee] = $this->assess($g);
        $this->pay($g, $fee);
        $request = EntityId::generate();
        $g->campus->service->requestTranscript($request, $student->id, 'pickup', '');
        self::assertArrayNotHasKey('service_ended', $g->sis->fees()->show($fee, 'staff'));
        $journals = $g->sis->sql->rows('sis_journals');
        $g->campus->service->transitionTranscript($request, 'cancelled', 0);
        $staff = $g->sis->fees()->show($fee, 'staff');
        self::assertSame('cancelled', $staff['service_ended']);
        self::assertSame(2500, $staff['net_minor']);
        self::assertSame([], $staff['refunds']);
        self::assertSame([], $staff['credits']);
        self::assertSame($journals, $g->sis->sql->rows('sis_journals'));
        self::assertArrayNotHasKey('service_ended', $g->sis->fees()->show($fee, 'owner'));
    }

    public function testRecordedFeeHistoryAndEarlierJournalsStayUnchanged(): void
    {
        [$g] = $this->configured();
        [, $fee, $account] = $this->assess($g);
        $fees = $g->sis->fees();
        $payment = $this->pay($g, $fee, 3000);
        $journals = $g->sis->sql->rows('sis_journals');
        $events = $g->sis->sql->rows('sis_history_events');
        $this->confirm($g, $this->credit($g, $fee, $payment, $account, 500));
        self::assertSame($journals, array_slice($g->sis->sql->rows('sis_journals'), 0, count($journals)));
        $after = $g->sis->sql->rows('sis_history_events');
        foreach ($events as $row) {
            self::assertContains($row, $after);
        }
        $history = $fees->timeline($fee, 'staff');
        self::assertSame('credit', $history['items'][0]['action']);
        self::assertSame(500, $history['items'][0]['minor']);
        self::assertSame(
            ['quote_minor' => 2500, 'basis' => 'quote', 'due_minor' => 0, 'excess_minor' => 0],
            $history['items'][0]['balance_after']
        );
        self::assertSame('payment', $history['items'][1]['action']);
        self::assertSame(3000, $history['items'][1]['minor']);
        $owner = $fees->timeline($fee, 'owner');
        self::assertNull($owner['items'][0]['reason']);
        self::assertSame(1, preg_match_all('/"credit"/', json_encode($owner)));
        self::assertStringNotContainsString((string) $account, json_encode($owner));
    }
}
