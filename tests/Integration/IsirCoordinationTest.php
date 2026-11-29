<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\IsirPersonIndexRebuilder;
use Domain\Aid\ValueObject\IsirSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

final class IsirCoordinationTest extends TestCase
{
    private function context(): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        $f = new IsirFixture();
        $ids = [];
        foreach ([2026, 2027] as $year) {
            $source = $f::source();
            $source['year'] = $year;
            $id = IsirSchema::id($source);
            $f->service->receive($source);
            $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
            $ids[] = $id;
        }
        return [$f, $ids[0], $ids[1], $f->verification()];
    }

    private function input(array $extra = []): array
    {
        return ['acted_on' => '2026-08-10', 'reference' => 'FICTIONAL.COORDINATED'] + $extra;
    }

    private function save($service, EntityId $id, string $action, array $input): array
    {
        $version = $service->show($id)['version'];
        $reason = 'Fictional findings and evidence retained in approved custody.';
        $r = $service->review($id, $version, $action, $input, $reason, true);
        return $service->confirm(
            $id,
            $version,
            $action,
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function open($service, EntityId $id, ?array $years = null): string
    {
        $input = $this->input(['title' => 'Fictional prior-year discrepancy']);
        if ($years !== null) {
            $input['affected_years'] = $years;
        }
        $this->save($service, $id, 'conflict_opened', $input);
        return $service->show($id)['resolution_summary']['issues'][0]['issue_id'];
    }

    private function decide($service, EntityId $id, string $issue, string $decision, ?int $year = null): array
    {
        $input = $this->input(['issue_id' => $issue, 'decision' => $decision]);
        if ($year !== null) {
            $input['review_year'] = $year;
        }
        return $this->save($service, $id, 'conflict_decided', $input);
    }

    public function testEveryAffectedYearMustBeReviewedBeforeAnotherYearCanCompleteIntake(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $issue = $this->open($service, $a, [2024, 2026]);
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        $this->decide($service, $a, $issue, 'resolved', 2024);
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        $this->decide($service, $a, $issue, 'not_affected', 2026);
        $before = $service->show($b);
        self::assertNotContains('cross_year_conflicts', $before['resolution_summary']['blockers']);
        self::assertContains('cross_year_review', $before['resolution_summary']['blockers']);
        $this->save($service, $b, 'source_clearance', $this->input(['c_resolved' => false]));
        $r = $service->show($b);
        self::assertTrue($r['resolution_summary']['intake_ready']);
        $basis = $r['resolution_summary']['current_clearance']['coordination'];
        self::assertSame($a->value, $basis['sources'][0]['id']);
        $f->decide($b, $r['version'], 'reviewed', 'reviewed');
        self::assertSame($basis, $f->service->show($b)['history'][3]['data']['coordination']);
        $history = $service->show($a)['history'];
        self::assertSame('open', $f->ledger->stateBefore($history, 3)['resolution']['issues'][$issue]['status']);
        $this->save($service, $a, 'source_clearance', $this->input(['c_resolved' => false]));
        $f->decide($a, $service->show($a)['version'], 'reviewed', 'reviewed');
        self::assertTrue($service->show($b)['resolution_summary']['intake_ready']);
        self::assertTrue($service->show($a)['resolution_summary']['intake_ready']);
        $this->decide($service, $a, $issue, 'reopened', 2024);
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        self::assertSame('reviewed', $f->service->show($b)['state']['disposition']);
    }

    public function testAddingAYearPreservesOriginalScopeAndRequiresItsOwnNewDecision(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $issue = $this->open($service, $a);
        $this->decide($service, $a, $issue, 'resolved');
        $original = $service->show($a)['history'];
        $this->save($service, $a, 'conflict_year_added', $this->input(['issue_id' => $issue, 'review_year' => 2025]));
        $r = $service->show($a);
        $item = $r['resolution_summary']['issues'][0];
        self::assertSame('resolved', $item['years'][2026]['status']);
        self::assertSame('open', $item['years'][2025]['status']);
        self::assertSame($original, array_slice($r['history'], 0, count($original)));
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        $this->expectException(\InvalidArgumentException::class);
        $this->save($service, $a, 'conflict_year_added', $this->input(['issue_id' => $issue, 'review_year' => 2025]));
    }

    public function testUnmatchingAndReassignmentCannotHideTheOriginalPersonsOpenCase(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $issue = $this->open($service, $a, [2025]);
        $f->decide($a, 3, 'unmatched', 'remove');
        $other = $f->sis->legacyPerson($f->sis->user(), 'Another', 'Person');
        $f->decide($a, 4, 'matched', $other->institutionalId->value);
        $oldPerson = $f->service->personConflicts($f->person->id);
        $newPerson = $f->service->personConflicts($other->id);
        self::assertCount(1, $oldPerson['issues']);
        self::assertFalse(array_values(array_filter($oldPerson['applications'], fn(array $r): bool =>
            $r['id'] === $a->value))[0]['currently_matched']);
        self::assertSame([], $newPerson['issues']);
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        $this->decide($service, $a, $issue, 'resolved', 2025);
        self::assertNotContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
        self::assertCount(2, $f->ledger->records->people($a));
    }

    public function testChangedRelatedCaseInvalidatesAPendingReviewEvenWhenItsOwnStreamIsUnchanged(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $input = $this->input(['c_resolved' => false]);
        $reason = 'Fictional cross-case review.';
        $r = $service->review($b, 2, 'source_clearance', $input, $reason, true);
        $this->open($service, $a, [2024]);
        try {
            $service->confirm(
                $b,
                2,
                'source_clearance',
                $input,
                $reason,
                true,
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('An unresolved other-year source reused a review.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $service->show($b)['version']);
        }
    }

    public function testAcceptedSourceAndIntakeRetriesRemainOriginalAfterLaterCrossYearDecisions(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $input = $this->input(['c_resolved' => false]);
        $reason = 'Fictional accepted source review.';
        $r = $service->review($b, 2, 'source_clearance', $input, $reason, true);
        $confirm = fn(): array => $service->confirm(
            $b,
            2,
            'source_clearance',
            $input,
            $reason,
            true,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $saved = $confirm();
        $intake = $f->service->review($b, 3, 'reviewed', 'reviewed', $reason, false);
        $confirmIntake = fn(): array => $f->service->confirm(
            $b,
            3,
            'reviewed',
            'reviewed',
            $reason,
            new EntityId($intake['operation_id']),
            $intake['review_token'],
            false
        );
        $accepted = $confirmIntake();
        $this->open($service, $a, [2025]);
        $f->sis->clock->time = $f->sis->clock->time->modify('+21 minutes');
        self::assertSame($saved, $confirm());
        self::assertSame($accepted, $confirmIntake());
        self::assertSame(4, $service->show($b)['version']);
        self::assertFalse($service->show($b)['resolution_summary']['intake_ready']);
    }

    public function testFinalAuditChangesToAnotherCaseRollBackTheNewSourceDecision(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $input = $this->input(['c_resolved' => false]);
        $reason = 'Fictional final cross-case fence.';
        $r = $service->review($b, 2, 'source_clearance', $input, $reason, true);
        $callback = function () use ($service, $a): void {
            $this->open($service, $a, [2025]);
        };
        $audit = new class ($f->sis->audit, $callback) implements AuditTrail {
            public function __construct(private AuditTrail $inner, private \Closure $callback)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->inner->record($actor, $action, $subject);
                if ($action === 'isir.resolution_recorded') {
                    ($this->callback)();
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return $this->inner->forSubject($subject);
            }
        };
        try {
            $f->verification($audit)->confirm(
                $b,
                2,
                'source_clearance',
                $input,
                $reason,
                true,
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('A changed related case passed the final fence.');
        } catch (ConcurrentModificationException) {
            self::assertSame(2, $service->show($b)['version']);
            self::assertSame([], $service->show($a)['resolution_summary']['issues']);
        }
    }

    public function testUnreadyIndexesFailClosedAndBoundedRepairRebuildsOnlyGenuineAssociations(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $this->open($service, $a, [2025]);
        $events = $f->sis->sql->rows('sis_history_events');
        $f->sis->sql->execute('DELETE FROM sis_isir_person_links WHERE application_id = ?', [$a->value]);
        $f->sis->sql->update('sis_isir_applications', ['people_indexed' => 0], ['id' => $a->value]);
        try {
            $f->service->personConflicts($f->person->id);
            self::fail('An incomplete index was treated as an empty case list.');
        } catch (CorruptHistoryException) {
            self::assertSame(2, $f->ledger->load($b)['version']);
        }
        $repair = new IsirPersonIndexRebuilder($f->ledger, $f->roles, $f->sis->transactions);
        self::assertSame('complete', $repair->rebuild()['status']);
        self::assertSame([$f->person->id->value], $f->ledger->records->people($a));
        self::assertCount(1, $f->service->personConflicts($f->person->id)['issues']);
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        self::assertSame('complete', $repair->rebuild()['status']);
    }

    public function testDuplicateEmptyUnknownAndUnreviewedYearTransitionsCannotCloseAnIssue(): void
    {
        [$f, $a, $b, $service] = $this->context();
        foreach ([[], [2026, 2026], ['2026'], [1899], range(2000, 2020)] as $years) {
            try {
                $this->open($service, $a, $years);
                self::fail('Invalid year scope was recorded.');
            } catch (\InvalidArgumentException) {
                self::assertSame(2, $service->show($a)['version']);
            }
        }
        $issue = $this->open($service, $a, [2024, 2026]);
        foreach ([null, 2025] as $year) {
            try {
                $this->decide($service, $a, $issue, 'resolved', $year);
                self::fail('An absent or unlisted year was closed.');
            } catch (\InvalidArgumentException) {
                self::assertSame('open', $service->show($a)['resolution_summary']['issues'][0]['status']);
            }
        }
        $this->decide($service, $a, $issue, 'voided');
        self::assertSame('voided', $service->show($a)['resolution_summary']['issues'][0]['status']);
        self::assertCount(1, $f->service->personConflicts($f->person->id)['issues']);
        self::assertContains('cross_year_review', $service->show($b)['resolution_summary']['blockers']);
    }

    public function testPersonQueuePagesWithoutDroppingTheOtherCasesFromReview(): void
    {
        [$f, $a, $b, $service] = $this->context();
        for ($i = 0; $i < 21; ++$i) {
            $this->open($service, $a, [2025]);
        }
        $first = $f->service->personConflicts($f->person->id);
        self::assertCount(20, $first['issues']);
        self::assertNotNull($first['next_after']);
        $second = $f->service->personConflicts($f->person->id, new EntityId($first['next_after']));
        self::assertCount(1, $second['issues']);
        self::assertNull($second['next_after']);
        self::assertContains('cross_year_conflicts', $service->show($b)['resolution_summary']['blockers']);
    }

    public function testIndexRepairStopsAtTwentyAndRequiresTheNextBatchBeforeCoordinatedReads(): void
    {
        [$f, $a, $b, $service] = $this->context();
        for ($i = 0; $i < 19; ++$i) {
            $source = $f::source();
            $source['application_uuid'] = sprintf('11111111-2222-3333-4444-%012d', $i);
            $f->service->receive($source);
        }
        $f->sis->sql->execute('UPDATE sis_isir_applications SET people_indexed = 0');
        $events = $f->sis->sql->rows('sis_history_events');
        $repair = new IsirPersonIndexRebuilder($f->ledger, $f->roles, $f->sis->transactions);
        $first = $repair->rebuild();
        self::assertSame('more', $first['status']);
        self::assertSame(20, $first['applications']);
        try {
            $f->service->personConflicts($f->person->id);
            self::fail('A partially rebuilt institution was treated as complete.');
        } catch (CorruptHistoryException) {
            self::assertNotNull($first['next_after']);
        }
        $second = $repair->rebuild(new EntityId($first['next_after']));
        self::assertSame('complete', $second['status']);
        self::assertSame(1, $second['applications']);
        self::assertCount(2, $f->service->personConflicts($f->person->id)['applications']);
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
    }

    public function testCollectionLimitAndRelatedDecisionChronologyFailClosed(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 days');
        $issue = $this->open($service, $a, [2025]);
        $this->save($service, $a, 'conflict_decided', array_replace($this->input([
            'issue_id' => $issue, 'decision' => 'resolved', 'review_year' => 2025,
        ]), ['acted_on' => '2026-08-11']));
        try {
            $this->save($service, $b, 'source_clearance', $this->input(['c_resolved' => false]));
            self::fail('A source review was dated before its related findings.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $service->show($b)['version']);
        }
        $source = $f::source(2);
        $source['verification'] = 'V1';
        $f->service->receive($source);
        $this->save($service, $a, 'verification_request', ['request_id' => null,
            'requested_on' => '2026-08-12', 'reference' => 'FICTIONAL.LATER.REQUEST', 'identity_requested' => false]);
        try {
            $this->save($service, $b, 'source_clearance', array_replace(
                $this->input(['c_resolved' => false]),
                ['acted_on' => '2026-08-11']
            ));
            self::fail('A source review was dated before related verification work.');
        } catch (\InvalidArgumentException) {
            self::assertSame(2, $service->show($b)['version']);
        }
        for ($i = 0; $i < 39; ++$i) {
            $source = $f::source();
            $source['application_uuid'] = sprintf('22222222-2222-3333-4444-%012d', $i);
            $id = IsirSchema::id($source);
            $f->service->receive($source);
            $f->decide($id, 1, 'matched', $f->person->institutionalId->value);
        }
        $this->expectException(\Domain\Shared\EventSourcing\HistoryReadLimitException::class);
        $f->service->personConflicts($f->person->id);
    }

    public function testExplicitNullYearAndScopeCannotCreateAnUnscopedDecision(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $issue = $this->open($service, $a, [2025]);
        foreach (
            [
            ['conflict_opened', $this->input(['title' => 'Fictional invalid scope', 'affected_years' => null])],
            ['conflict_year_added', $this->input(['issue_id' => $issue, 'review_year' => null])],
            ] as [$action, $input]
        ) {
            try {
                $this->save($service, $a, $action, $input);
                self::fail('An explicit null was treated as an absent scope.');
            } catch (\InvalidArgumentException) {
                self::assertSame(3, $service->show($a)['version']);
            }
        }
    }

    public function testMovingRelatedSourcesRetryOnceWithoutTakingLocksInTargetDependentOrder(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $source = $f::source(2);
        $advance = static function () use ($f, $source): void {
            $f->service->receive($source);
        };
        $records = new class ($f->ledger->records, $a, $advance) implements \Domain\Aid\Repository\IsirRepository {
            public array $locks = [];
            private bool $advanced = false;
            public function __construct(
                private \Domain\Aid\Repository\IsirRepository $inner,
                private EntityId $target,
                private \Closure $advance
            ) {
            }
            public function find(EntityId $id, bool $lock = true): ?array
            {
                $this->locks[] = $lock;
                $row = $this->inner->find($id, $lock);
                if (!$lock && $id->value === $this->target->value && !$this->advanced) {
                    $this->advanced = true;
                    ($this->advance)();
                }
                return $row;
            }
            public function page(?EntityId $after = null): array
            {
                return $this->inner->page($after);
            }
            public function people(EntityId $application): array
            {
                return $this->inner->people($application);
            }
            public function indexPeople(EntityId $application, array $people): void
            {
                $this->inner->indexPeople($application, $people);
            }
            public function forPerson(EntityId $person): array
            {
                return $this->inner->forPerson($person);
            }
            public function save(EntityId $id, array $data, int $expected): void
            {
                $this->inner->save($id, $data, $expected);
            }
        };
        $ledger = new \Domain\Aid\Service\IsirLedger(
            $records,
            \EventStoreFixture::history($f->sis->connection->queryBuilder())
        );
        $all = new \Domain\Aid\Service\IsirCoordination($ledger)->collect($f->person->id, $b);
        self::assertSame(3, $all['snapshot']['sources'][0]['version']);
        self::assertNotContains(true, $records->locks);
    }

    public function testReadRequiresCurrentIndependentSqlDutiesAndNeverLeaksAnotherPersonsCases(): void
    {
        [$f, $a, $b, $service] = $this->context();
        $this->open($service, $a, [2025]);
        $person = $f->sis->legacyPerson($f->sis->user(), 'Unrelated', 'Person');
        self::assertSame([], $f->service->personConflicts($person->id)['issues']);
        $p = $f->sis->sql->one('sis_access_permissions', ['name' => 'sis:isir:read']);
        $f->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $f->sis->access->actor,
            new EntityId($p['id']),
            false
        );
        $this->expectException(AccessDeniedException::class);
        $f->service->personConflicts($f->person->id);
    }
}
