<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Repository\PellAwardRepository;
use Domain\Aid\Service\PellAwardLedger;
use Domain\Aid\ValueObject\PellCreditAuthorization;
use Domain\Aid\ValueObject\PellFinancialActions;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\EventPage;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellPostingFixture;

final class PellCreditAuthorizationTest extends TestCase
{
    private function fixture(): PellPostingFixture
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        return new PellPostingFixture();
    }

    private function refuses(callable $work, string $class = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);
            return;
        }
        self::fail('An unverified original authorization was accepted.');
    }

    public function testEachActualCreditRetainsItsGenuineAuthorizationAndOriginalNotice(): void
    {
        $f = $this->fixture();
        $before = $f->p->ledger->load($f->award);
        $expected = PellCreditAuthorization::capture($before, $f->p->caseId->value);
        $review = $f->review();
        self::assertArrayNotHasKey('authorization', $review['proposal']['action']);
        $f->save();
        $first = $f->p->ledger->load($f->award);
        $credit = $first['definition']['financial_actions'][0];
        self::assertSame(LedgerSchema::hash($expected), LedgerSchema::hash($credit['authorization']));
        self::assertSame($expected['award_minor'], $credit['notice']['award_minor']);
        $f->save();
        $second = $f->p->ledger->load($f->award);
        self::assertSame($credit, $second['definition']['financial_actions'][0]);
        self::assertSame(
            LedgerSchema::hash(PellCreditAuthorization::capture($first, $f->p->caseId->value)),
            LedgerSchema::hash($second['definition']['financial_actions'][1]['authorization'])
        );
        self::assertNotSame(
            $credit['authorization']['award']['event_id'],
            $second['definition']['financial_actions'][1]['authorization']['award']['event_id']
        );
        $f->p->institution->settings = [];
        self::assertSame($credit, $f->p->ledger->load($f->award)['definition']['financial_actions'][0]);
        PellFinancialActions::action($credit);
    }

    public function testCurrentStaffAndOwnerViewsWithholdProtectedAuthorizationReferences(): void
    {
        $f = $this->fixture();
        $f->save();
        $staff = $f->p->service->show($f->student, 2026);
        self::assertArrayNotHasKey('authorization', $staff['definition']['financial_actions'][0]);
        $owner = $f->p->service->show($f->student, 2026, 'owner');
        self::assertStringNotContainsString('authorization', json_encode($owner, JSON_THROW_ON_ERROR));
        self::assertSame(5000, $owner['summary']['paid_minor']);
        self::assertSame(5000, $staff['summary']['paid_minor']);
    }

    public function testStructurallyValidForgedOriginalPositionsCannotAppendAnotherCredit(): void
    {
        $f = $this->fixture();
        $f->save();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $before = $f->p->ledger->load($f->award);
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_entries', 'sis_journals'];
        $rows = array_map($s->sql->rows(...), $tables);
        foreach (
            ['id' => EntityId::generate()->value, 'version' => 1,
            'event_id' => EntityId::generate()->value, 'source_hash' => str_repeat('a', 64)] as $key => $value
        ) {
            $operation = EntityId::generate();
            $a = $before['definition']['financial_actions'][0];
            $a['id'] = $operation->value;
            $a['authorization'] = PellCreditAuthorization::capture($before, $a['source_id']);
            $a['authorization']['award'][$key] = $value;
            PellFinancialActions::action($a);
            $after = $before['definition'];
            $after['financial_actions'][] = $a;
            $this->refuses(fn() => $f->p->ledger->record(
                $f->award,
                $after,
                'disburse',
                $before['version'],
                str_repeat('a', 64),
                str_repeat('b', 64),
                new EventContext(
                    $s->access->actor,
                    $s->clock->now(),
                    $operation,
                    reason: 'Fictional forged original authorization.'
                )
            ));
        }
        self::assertSame($rows, array_map($s->sql->rows(...), $tables));
    }

    public function testOriginalPeriodAndNoticeCannotBeReplacedByAnotherPlausibleAmount(): void
    {
        $f = $this->fixture();
        $f->save();
        $before = $f->p->ledger->load($f->award);
        $s = $f->p->f->sap->sap->aid->g->sis;
        foreach (['award_minor', 'period'] as $field) {
            $operation = EntityId::generate();
            $a = $before['definition']['financial_actions'][0];
            $a['id'] = $operation->value;
            $a['authorization'] = PellCreditAuthorization::capture($before, $a['source_id']);
            if ($field === 'award_minor') {
                $a['authorization']['award_minor']++;
                $a['notice']['award_minor']++;
            } else {
                $a['authorization']['period']['amount_minor']--;
            }
            PellFinancialActions::action($a);
            $after = $before['definition'];
            $after['financial_actions'][] = $a;
            $this->refuses(fn() => $f->p->ledger->record(
                $f->award,
                $after,
                'disburse',
                $before['version'],
                str_repeat('a', 64),
                str_repeat('b', 64),
                new EventContext(
                    $s->access->actor,
                    $s->clock->now(),
                    $operation,
                    reason: 'Fictional substituted original authorization.'
                )
            ));
        }
    }

    public function testReplayChecksTheActualPredecessorEvenWhenShapeIntentAndRoutingAgree(): void
    {
        $f = $this->fixture();
        $f->save();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $real = $f->p->ledger->load($f->award);
        $forged = $real['definition'];
        $forged['financial_actions'][0]['authorization']['award']['event_id'] = EntityId::generate()->value;
        $records = new class ($f->p->ledger->records, LedgerSchema::hash($forged)) implements PellAwardRepository {
            public function __construct(private PellAwardRepository $inner, private string $hash)
            {
            }
            public function find(EntityId $id): ?array
            {
                return array_replace($this->inner->find($id), ['source_hash' => $this->hash]);
            }
            public function page(?int $year, ?EntityId $after = null): array
            {
                return $this->inner->page($year, $after);
            }
            public function save(EntityId $id, array $row, int $expected): void
            {
                throw new \LogicException('The injected projection is read-only.');
            }
        };
        $inner = \EventStoreFixture::history($s->connection->queryBuilder());
        $history = new class ($inner, $forged) implements HistoricalEventStore {
            public function __construct(private HistoricalEventStore $inner, private array $definition)
            {
            }
            public function append(
                StreamReference $stream,
                EntityId $operation,
                int $expectedVersion,
                EventContext $context,
                array $events
            ): array {
                throw new \LogicException('The injected history is read-only.');
            }
            public function latest(StreamReference $stream): ?StoredEvent
            {
                return $this->inner->latest($stream);
            }
            public function verifyOperation(EntityId $operation): int
            {
                return $this->inner->verifyOperation($operation);
            }
            public function page(StreamReference $stream, ?string $cursor = null, int $limit = 50): EventPage
            {
                $page = $this->inner->page($stream, $cursor, $limit);
                $events = array_map(function (StoredEvent $stored) use ($stream): StoredEvent {
                    if ($stored->event->payload()['kind'] !== 'disburse') {
                        return $stored;
                    }
                    $registry = new HistoricalSchemaRegistry();
                    $data = $registry->describe($stored->event);
                    $data['payload']['definition'] = $this->definition;
                    $p = $data['payload'];
                    $data['payload']['intent'] = LedgerSchema::hash([$this->definition, $p['kind'],
                        $stored->context->reason, $p['basis_hash'], $p['input_hash']]);
                    $event = $registry->restore($stream, $stored->id->value, $stored->event->playhead(), $data);
                    return new StoredEvent(
                        $stored->id,
                        $event,
                        $stored->context,
                        $stored->recordedAt,
                        $stored->hash,
                        $stored->operation,
                    );
                }, $page->events);
                return new EventPage($events, $page->nextCursor, $page->throughVersion);
            }
        };
        $this->refuses(
            fn() => (new PellAwardLedger($records, $history))->load($f->award),
            CorruptHistoryException::class
        );
        self::assertSame($real, $f->p->ledger->load($f->award));
    }
}
