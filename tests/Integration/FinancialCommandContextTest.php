<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\StudentAccountService;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class FinancialCommandContextTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
    }

    private function facts(SisFixture $s): array
    {
        return [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_account_balances'),
            $s->sql->rows('sis_history_events'), $s->sql->rows('sis_history_streams'),
            $s->sql->rows('sis_history_operations'), $s->sql->rows('sis_audit')];
    }

    private function history(SisFixture $s, AccountId $id): array
    {
        return \EventStoreFixture::history($s->connection->queryBuilder())
            ->page(new StreamReference($id, 'student_account'))->events;
    }

    private function account(SisFixture $s): AccountId
    {
        return $s->finance()->open($s->student()->id, $s->term, 'USD')->aggregateId();
    }

    public function testBusControllersKeepOpenPostingAndReversalResponsesWhileStatusReadsRecordNothing(): void
    {
        $s = new SisFixture();
        $buses = new \ServiceBuses($s->finance());
        $finance = new \Application\Http\Controller\SisFinanceController($buses->commands(), $buses->queries());
        $ledger = new \Application\Http\Controller\SisLedgerController($buses->commands(), $buses->queries());
        $request = static fn(array $body): \Qubus\Http\ServerRequest => new \Qubus\Http\ServerRequest()
            ->withParsedBody($body);
        $student = $s->student()->id;
        $opened = $finance->open($request([
            'student_id' => $student->value,
            'term_id' => $s->term->value,
            'currency' => 'USD',
        ]));
        self::assertSame(201, $opened->getStatusCode());
        $id = new AccountId(json_decode((string) $opened->getBody(), true)['id']);
        self::assertSame($student->value, $s->accounts->get($id)->studentId()->value);
        $operation = EntityId::generate();
        $body = [
            'operation_id' => $operation->value,
            'type' => 'payment',
            'amount_minor' => '1000',
            'currency' => 'USD',
            'position' => '1',
            'reason' => 'Fictional bank receipt.',
        ];
        $before = $this->facts($s);
        self::assertFalse($s->finance()->entryRecorded($id, $operation));
        self::assertSame($before, $this->facts($s));
        self::assertSame(['status' => 'posted'], json_decode((string) $finance->post($request($body), (string) $id)
            ->getBody(), true));
        $before = $this->facts($s);
        self::assertTrue($s->finance()->entryRecorded($id, $operation));
        self::assertSame(['status' => 'already_recorded'], json_decode((string) $finance->post(
            $request(['reason' => 'A retry cannot replace the earlier reason.'] + $body),
            (string) $id,
        )->getBody(), true));
        self::assertSame($before, $this->facts($s));
        self::assertSame('Fictional bank receipt.', $this->history($s, $id)[1]->context->reason);
        $reverse = ['position' => '2', 'reason' => 'Fictional reversal.'];
        self::assertFalse($s->finance()->entryReversed($id, $operation));
        self::assertSame($before, $this->facts($s));
        self::assertSame(['status' => 'reversed'], json_decode((string) $ledger->reverseEntry(
            $request($reverse),
            (string) $id,
            $operation->value,
        )->getBody(), true));
        $before = $this->facts($s);
        self::assertSame(['status' => 'already_recorded'], json_decode((string) $ledger->reverseEntry(
            $request($reverse),
            (string) $id,
            $operation->value,
        )->getBody(), true));
        self::assertSame($before, $this->facts($s));
        $s->access->staff = false;
        $s->access->grants = ['sis:finance:read'];
        try {
            $s->finance()->entryRecorded($id, $operation);
            self::fail('A reader without posting authority read posting state.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testManualPostingAndReversalRetainTrustedProtectedCommandContext(): void
    {
        $s = new SisFixture();
        $id = $this->account($s);
        $service = $s->finance();
        $operation = EntityId::generate();
        $reason = "Fictional bank receipt.\nPrivate <script>literal</script> detail.";
        self::assertSame(['status' => 'posted'], $service->post(
            $id,
            $operation,
            EntryType::Payment,
            new Money(1234, 'USD'),
            1,
            $reason
        ));
        $events = $this->history($s, $id);
        self::assertSame('command', $events[0]->context->origin);
        self::assertSame($s->access->actor->value, $events[0]->context->actor->value);
        self::assertSame((string) $id, $events[0]->context->correlation->value);
        self::assertSame($reason, $events[1]->context->reason);
        self::assertSame($operation->value, $events[1]->context->correlation->value);
        self::assertSame($operation->value, $events[1]->context->causation->value);
        self::assertSame($s->clock->now()->format('U.u'), $events[1]->context->effectiveAt->format('U.u'));
        self::assertNull($events[1]->context->sourceTransactionId);
        self::assertStringNotContainsString($reason, json_encode($s->sql->rows('sis_history_events')));
        $service->reverse($id, $operation, 2, 'Correct a fictional duplicate bank receipt.');
        $last = $this->history($s, $id)[2];
        self::assertSame('Correct a fictional duplicate bank receipt.', $last->context->reason);
        self::assertSame($operation->value, $last->context->causation->value);
        self::assertSame(0, $s->accounts->get($id)->balance()->minor);
    }

    public function testStaleFormsCannotPostNewEntriesAndRetriesPreserveOriginalReasonsAndLaterActivity(): void
    {
        $s = new SisFixture();
        $id = $this->account($s);
        $service = $s->finance();
        $operation = EntityId::generate();
        $service->post($id, $operation, EntryType::Payment, new Money(1000, 'USD'), 1, 'Original receipt.');
        $before = $this->facts($s);
        try {
            $service->post($id, EntityId::generate(), EntryType::Charge, new Money(100, 'USD'), 1, 'Stale form.');
            self::fail('A stale financial form posted a new entry.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($s));
        }
        $service->post($id, EntityId::generate(), EntryType::Charge, new Money(100, 'USD'), 2, 'Later charge.');
        $before = $this->facts($s);
        self::assertSame(['status' => 'already_recorded'], $service->post(
            $id,
            $operation,
            EntryType::Payment,
            new Money(1000, 'USD'),
            1,
            'A retry cannot replace the earlier reason.'
        ));
        self::assertSame($before, $this->facts($s));
        self::assertSame('Original receipt.', $this->history($s, $id)[1]->context->reason);
        try {
            $service->post($id, $operation, EntryType::Payment, new Money(999, 'USD'), 1, 'Changed amount.');
            self::fail('An accepted operation ID was reused for different monetary facts.');
        } catch (\DomainException) {
            self::assertSame($before, $this->facts($s));
        }
        $service->reverse($id, $operation, 3, 'Original reversal.');
        $service->post($id, EntityId::generate(), EntryType::Charge, new Money(50, 'USD'), 4, 'Later charge.');
        $before = $this->facts($s);
        self::assertSame(['status' => 'already_recorded'], $service->reverse($id, $operation, 3, 'Retry explanation.'));
        self::assertSame($before, $this->facts($s));
        self::assertSame('Original reversal.', $this->history($s, $id)[3]->context->reason);
        self::assertSame(150, $s->accounts->get($id)->balance()->minor);
    }

    public function testReasonsAndCurrentPostingAuthorityAreRequiredEvenForAnAcceptedRetry(): void
    {
        $s = new SisFixture();
        $id = $this->account($s);
        $operation = EntityId::generate();
        $service = $s->finance();
        $before = $this->facts($s);
        foreach (['', "\0", str_repeat('x', 2001)] as $reason) {
            try {
                $service->post($id, $operation, EntryType::Payment, new Money(100, 'USD'), 1, $reason);
                self::fail('An invalid financial reason was accepted.');
            } catch (ValidationException) {
                self::assertSame($before, $this->facts($s));
            }
        }
        $service->post($id, $operation, EntryType::Payment, new Money(100, 'USD'), 1, 'Fictional payment.');
        $before = $this->facts($s);
        $s->access->staff = false;
        $s->access->grants = ['sis:finance:read'];
        try {
            $service->post($id, $operation, EntryType::Payment, new Money(100, 'USD'), 1, 'Fictional retry.');
            self::fail('Read access allowed a posting retry.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testAuditFailureOrLostAuthorityRollsBackEventsReceiptsAndProjectionsTogether(): void
    {
        foreach (['audit', 'permission', 'actor'] as $failure) {
            $s = new SisFixture();
            $id = $this->account($s);
            $before = $this->facts($s);
            $other = $s->user();
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(static function () use ($s, $failure, $other): void {
                if ($failure === 'audit') {
                    throw new \RuntimeException('Fictional required audit failure.');
                }
                if ($failure === 'permission') {
                    $s->access->staff = false;
                    $s->access->grants = [];
                } else {
                    $s->access->actor = $other;
                }
            });
            $service = new StudentAccountService(
                $s->accounts,
                $s->admissions,
                $s->access,
                $s->transactions,
                $s->financialCommands(),
                $audit,
            );
            try {
                $service->post($id, EntityId::generate(), EntryType::Payment, new Money(100, 'USD'), 1, 'Receipt.');
                self::fail('An interrupted posting committed part of the financial decision.');
            } catch (\RuntimeException | AccessDeniedException) {
                self::assertSame($before, $this->facts($s));
            }
        }
    }

    public function testEffectiveTimeIsCapturedAfterAccountHistoryReadAndActorIsRechecked(): void
    {
        $s = new SisFixture();
        $id = $this->account($s);
        $inner = $s->accounts;
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('get')->willReturnCallback(static function (AccountId $id) use (
            $s,
            $inner,
        ): StudentAccount {
            $root = $inner->get($id);
            $s->clock->time = $s->clock->time->modify('+1 minute');
            return $root;
        });
        $repository->method('save')->willReturnCallback($inner->save(...));
        $service = new StudentAccountService(
            $repository,
            $s->admissions,
            $s->access,
            $s->transactions,
            $s->financialCommands(),
            $s->audit,
        );
        $service->post($id, EntityId::generate(), EntryType::Payment, new Money(100, 'USD'), 1, 'Receipt.');
        self::assertSame(
            $s->clock->now()->format('U.u'),
            $this->history($s, $id)[1]->context->effectiveAt->format('U.u')
        );
    }

    public function testRepositoryRejectsUnknownCommandContextAndDisagreeingActors(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $account = StudentAccount::open(new AccountId(), $student->id, $s->term, 'USD');
        foreach (
            [new EventContext($s->access->actor, $s->clock->now(), EntityId::generate()),
            new EventContext(null, null, null, origin: 'framework')] as $context
        ) {
            try {
                $s->accounts->save($account, $context);
                self::fail('An uncontextualized account write was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame([], $s->sql->rows('sis_history_events'));
            }
        }
        $s->saveAccount($account);
        $before = $this->facts($s);
        $account->post(EntityId::generate(), EntryType::Payment, new Money(100, 'USD'), $s->access->actor);
        try {
            $s->accounts->save($account, new EventContext(
                $s->user(),
                $s->clock->now(),
                EntityId::generate(),
                reason: 'Bad actor.',
            ));
            self::fail('A different actor was recorded than the one in the financial event.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testEarlierFrameworkFactsAndReceiptsSurviveNewAttributedCommands(): void
    {
        $s = new SisFixture();
        $root = StudentAccount::open(new AccountId(), $s->student()->id, $s->term, 'USD');
        $root->post(EntityId::generate(), EntryType::Payment, new Money(100, 'USD'), $s->access->actor);
        \EventStoreFixture::framework($s->connection->queryBuilder())->commit(
            ...iterator_to_array($root->getRecordedEvents()),
        );
        $s->sql->insert('sis_student_accounts', ['id' => (string) $root->aggregateId(),
            'student_id' => $root->studentId()->value, 'term_id' => $root->termId()->value, 'currency' => 'USD']);
        new \Infrastructure\EventSourcing\FinancialProjectionUpgrade(
            $s->connection->queryBuilder(),
            new \Infrastructure\EventSourcing\ProtectedEventCodec(
                \EventStoreFixture::config($s->connection->queryBuilder())
            ),
        )->run('student_account', entries: true);
        $oldEvents = $s->sql->rows('sis_history_events');
        $oldReceipts = $s->sql->rows('sis_history_operations');
        $s->finance()->post(
            $root->aggregateId(),
            EntityId::generate(),
            EntryType::Charge,
            new Money(20, 'USD'),
            2,
            'New attributed charge.'
        );
        self::assertSame($oldEvents, array_slice($s->sql->rows('sis_history_events'), 0, 2));
        self::assertSame($oldReceipts, array_slice($s->sql->rows('sis_history_operations'), 0, 2));
        $events = $this->history($s, $root->aggregateId());
        self::assertSame('framework', $events[0]->context->origin);
        self::assertNull($events[0]->context->actor);
        self::assertSame('command', $events[2]->context->origin);
        self::assertSame(-80, $s->accounts->get($root->aggregateId())->balance()->minor);
    }
}
