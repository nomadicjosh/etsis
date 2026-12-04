<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Reporting\Service\RelationalReportService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlGraduationRepository;
use Infrastructure\Persistence\Repository\SqlRelationalReportRepository;
use Infrastructure\Persistence\Repository\SqlReportRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use Infrastructure\Projection\SqlGraduationReportReconciliation;
use Infrastructure\Reporting\SqlRelationalReportSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\GraduationFixture;

final class GraduationReportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/GraduationFixture.php';
    }

    private function reports(GraduationFixture $f): RelationalReportService
    {
        $s = $f->sis;
        return new RelationalReportService(
            new SqlReportRepository($s->sql, $s->clock),
            new SqlRelationalReportRepository($s->sql),
            new SqlRelationalReportSource($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock,
            $s->reportLifecycles()
        );
    }

    private function query(string $dataset = 'graduation', ?array $fields = null): array
    {
        return ['dataset' => $dataset, 'columns' => array_map(
            static fn(string $name): array => ['field' => $name, 'label' => $name, 'aggregate' => 'none'],
            $fields ?? ['pursuit_id', 'status', 'credential_id', 'awarded_on', 'credential_title', 'honors'],
        )];
    }

    private function reconcile(GraduationFixture $f): SqlGraduationReportReconciliation
    {
        $s = $f->sis;
        return new SqlGraduationReportReconciliation(
            $s->sql,
            $f->curriculum->r->history,
            new SqlGraduationRepository($s->sql, $s->graduationReporting()),
            $s->graduationReader(),
            new SqlStudentRecordRepository($s->sql),
            $s->graduationReporting(),
            $s->transactions
        );
    }

    public function testCurrentCredentialCorrectionsRevocationAndStaticCapturesPreserveOriginalFacts(): void
    {
        $f = new GraduationFixture();
        $reports = $this->reports($f);
        $q = $this->query();
        self::assertSame([], $reports->preview($q, 0)['items']);
        $f->confirm($eligible = $f->review());
        $row = $reports->preview($q, 0)['items'][0];
        self::assertSame('reviewed_eligible', $row['c1']);
        self::assertSame([null, null, null, null], array_slice(array_values($row), 2));
        $f->confirm($award = $f->review('confer'));
        $original = $reports->preview($q, 0)['items'];
        self::assertSame('conferred', $original[0]['c1']);
        self::assertSame($award['operation_id'], $original[0]['c2']);
        self::assertSame($f->proposal['awarded_on'], $original[0]['c3']);
        $saved = EntityId::generate();
        $reports->save($saved, $saved, -1, 'Fictional original credentials', $q);
        $reports->configureReport($saved, EntityId::generate(), 0, 'static', null);
        $events = $f->sis->sql->rows('sis_history_events');
        $f->confirm($f->review('correct', ['title' => 'Corrected literal <title>', 'honors' => 'With distinction']));
        $current = $reports->preview($q, 0)['items'][0];
        self::assertSame($original[0]['c2'], $current['c2']);
        self::assertSame('Corrected literal <title>', $current['c4']);
        self::assertSame('With distinction', $current['c5']);
        self::assertSame($original, $reports->run($saved, 0)['items']);
        foreach ($events as $event) {
            self::assertSame($event, $f->sis->sql->one('sis_history_events', ['id' => $event['id']]));
        }
        $f->confirm($f->review('revoke'));
        $revoked = $reports->preview($q, 0)['items'][0];
        self::assertSame('revoked', $revoked['c1']);
        self::assertSame([null, null, null, null], array_slice(array_values($revoked), 2));
        self::assertSame($original, $reports->run($saved, 0)['items']);
        $before = $f->sis->sql->rows('sis_graduation_report_index');
        $f->confirm($eligible);
        $f->confirm($award);
        self::assertSame($before, $f->sis->sql->rows('sis_graduation_report_index'));
    }

    public function testClosedPursuitsNeverInventAnAwardAndUnreviewedStudentsRemainUnknown(): void
    {
        $f = new GraduationFixture(false);
        $s = $f->sis;
        $s->sql->update('sis_student_programs', ['status' => 'closed'], ['id' => $f->curriculum->assignment->value]);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame([], $this->reports($f)->preview($this->query(), 0)['items']);
        $q = $this->query('students', ['student_id', 'graduation_status', 'graduation_credential_id']);
        $q['joins'] = ['graduation' => 'left'];
        self::assertSame(
            [['c0' => $f->curriculum->student->value, 'c1' => null, 'c2' => null]],
            $this->reports($f)->preview($q, 0)['items']
        );
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame('not_tracked', $this->reconcile($f)->run($f->curriculum->assignment, null, true)['status']);
        self::assertSame([], $s->sql->rows('sis_graduation_report_index'));
    }

    public function testIneligibleReviewHasNoCredentialAndPrivateEvaluationEvidenceIsNotMetadata(): void
    {
        $f = new GraduationFixture(false);
        $f->confirm($f->review());
        $reports = $this->reports($f);
        self::assertSame('reviewed_ineligible', $reports->preview($this->query(), 0)['items'][0]['c1']);
        $dataset = array_column($reports->catalog()['datasets'], null, 'id')['graduation'];
        self::assertSame(
            ['reviewed_eligible', 'reviewed_ineligible', 'conferred', 'revoked'],
            array_keys($dataset['fields']['status']['choices'])
        );
        foreach (
            ['reason', 'attested', 'history_acknowledged', 'snapshot', 'inputs', 'sealed_state',
            'head_hash', 'source_hash', 'person_id', 'position'] as $private
        ) {
            self::assertArrayNotHasKey($private, $dataset['fields']);
        }
        self::assertStringNotContainsString('Fictional reviewed graduation evidence', json_encode($dataset));
    }

    public function testCurrentReviewAndStudentDutiesProtectBothSourceAndRelatedBranch(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $s = $f->sis;
        $s->access->staff = false;
        $s->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:student:read'];
        $reports = $this->reports($f);
        $catalog = array_column($reports->catalog()['datasets'], null, 'id');
        self::assertArrayNotHasKey('graduation', $catalog);
        self::assertArrayNotHasKey('graduation', $catalog['students']['relationships']);
        self::assertArrayNotHasKey('graduation_status', $catalog['students']['fields']);
        foreach ([$this->query(), $this->query('students', ['student_id', 'graduation_status'])] as $q) {
            try {
                $reports->preview($q, 0);
                self::fail('Missing graduation review duty exposed report data.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->grants = ['sis:reporting:manage', 'sis:reporting:run', 'sis:graduation:review'];
        $this->expectException(AccessDeniedException::class);
        $reports->preview($this->query(), 0);
    }

    public function testRetainedCredentialLabelsDoNotFollowCurrentCatalogOrTermRenaming(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        $q = $this->query(fields: ['credential_id', 'program_code', 'program_title', 'term_code']);
        $reports = $this->reports($f);
        $before = $reports->preview($q, 0)['items'];
        $s = $f->sis;
        $s->sql->update(
            'sis_programs',
            ['code' => 'RENAMED', 'title' => 'New current title'],
            ['id' => $s->program->value],
        );
        $s->sql->update('sis_terms', ['code' => 'RENAMED-TERM'], ['id' => $s->term->value]);
        self::assertSame($before, $reports->preview($q, 0)['items']);
    }

    public function testAwardDatesUseActualCredentialDatesForMonthGroupingAndDistinctHeadcounts(): void
    {
        $f = new GraduationFixture();
        foreach ([$f, $f->anotherCandidate()] as $candidate) {
            $candidate->confirm($candidate->review());
            $candidate->confirm($candidate->review('confer'));
        }
        $q = ['dataset' => 'graduation', 'columns' => [
            ['field' => 'awarded_on', 'label' => 'Month', 'aggregate' => 'none', 'date_bucket' => 'month'],
            ['field' => 'student_id', 'label' => 'Students', 'aggregate' => 'count_distinct'],
            ['field' => 'credential_id', 'label' => 'Credentials', 'aggregate' => 'count_distinct'],
        ]];
        self::assertSame(
            [['c0' => substr($f->proposal['awarded_on'], 0, 7), 'c1' => 2, 'c2' => 2]],
            $this->reports($f)->preview($q, 0)['items']
        );
    }

    public function testNamedRelatedRecordCopiesKeepDateFiltersAuthorityAndProjectionChecks(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $other = $f->anotherCandidate();
        $other->confirm($other->review());
        $other->confirm($other->review('confer'));
        $q = $this->query('students', ['student_id', 'copy1__graduation_status', 'copy1__graduation_credential_id']);
        $q['aliases'] = ['copy1' => ['relation' => 'graduation', 'label' => 'Latest recorded credential']];
        $q['joins'] = ['copy1' => 'left'];
        $q['join_filters'] = ['copy1' => ['condition' => 'AND', 'rules' => [
            ['id' => 'copy1__graduation_status', 'operator' => 'equal', 'value' => 'conferred'],
        ]]];
        $q['record_selection'] = ['copy1' => ['date_field' => 'copy1__graduation_awarded_on',
            'direction' => 'latest', 'ties' => 'all']];
        $reports = $this->reports($f);
        $rows = array_column($reports->preview($q, 0)['items'], null, 'c0');
        self::assertSame(
            ['c0' => $f->curriculum->student->value, 'c1' => null, 'c2' => null],
            $rows[$f->curriculum->student->value]
        );
        self::assertSame('conferred', $rows[$other->curriculum->student->value]['c1']);
        self::assertNotNull($rows[$other->curriculum->student->value]['c2']);
        $f->sis->sql->update(
            'sis_graduation_report_index',
            ['head_hash' => str_repeat('b', 64)],
            ['id' => $other->curriculum->assignment->value]
        );
        $this->expectException(ValidationException::class);
        $reports->preview($q, 0);
    }

    public function testDeletingBothSupportRowsCannotHideAnActualGraduationStream(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        foreach (['sis_graduation_report_index', 'sis_graduation_cases'] as $table) {
            $f->sis->sql->execute(
                'DELETE FROM ' . $f->sis->sql->quote($table) . ' WHERE id = ?',
                [$f->curriculum->assignment->value]
            );
        }
        $this->expectException(ValidationException::class);
        $this->reports($f)->preview($this->query(), 0);
    }

    public function testAnOrphanReportRowCannotBeTreatedAsAnActualGraduationDecision(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $row = $f->sis->graduationReporting()->current($f->curriculum->assignment);
        $row['id'] = EntityId::generate()->value;
        $f->sis->sql->insert('sis_graduation_report_index', $row);
        $this->expectException(ValidationException::class);
        $this->reports($f)->preview($this->query(), 0);
    }

    public static function damagedIndexes(): iterable
    {
        foreach (
            [
            'missing' => null,
            'old position' => ['position' => 0],
            'wrong head' => ['head_hash' => str_repeat('a', 64)],
            'wrong state' => ['source_hash' => str_repeat('a', 64)],
            'wrong student' => ['student_id' => '00000000000000000000000001'],
            'wrong person' => ['person_id' => '00000000000000000000000001'],
            'unknown state' => ['status' => 'graduated'],
            'false conferral' => ['status' => 'conferred'],
            'orphan credential' => ['credential_id' => '00000000000000000000000001'],
            ] as $label => $change
        ) {
            yield $label => [$change];
        }
    }

    #[DataProvider('damagedIndexes')]
    public function testMissingStaleOrMismatchedProjectionNeverReturnsAPartialReport(?array $change): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $s = $f->sis;
        $id = $f->curriculum->assignment;
        if ($change === null) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote('sis_graduation_report_index')
                . ' WHERE ' . $s->sql->quote('id') . ' = ?', [$id->value]);
        } else {
            $s->sql->update('sis_graduation_report_index', $change, ['id' => $id->value]);
        }
        $before = array_diff_key($f->facts(), ['sis_audit' => true]);
        $projection = $s->sql->rows('sis_graduation_report_index');
        foreach ([$this->query(), $this->query('students', ['student_id', 'graduation_status'])] as $q) {
            try {
                $this->reports($f)->preview($q, 0);
                self::fail('A damaged graduation source returned partial output.');
            } catch (ValidationException) {
                // The existing report access attempt audit is retained; business/history facts do not change.
                self::assertSame($before, array_diff_key($f->facts(), ['sis_audit' => true]));
                self::assertSame($projection, $s->sql->rows('sis_graduation_report_index'));
            }
        }
    }

    public function testExplicitReconciliationRestoresOnlyTheReportAfterCompleteAuthenticatedReplay(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $f->confirm($f->review('confer'));
        $s = $f->sis;
        $expected = $s->graduationReporting()->verified($s->graduationReporting()->current($f->curriculum->assignment));
        $s->sql->execute('DELETE FROM ' . $s->sql->quote('sis_graduation_report_index')
            . ' WHERE ' . $s->sql->quote('id') . ' = ?', [$f->curriculum->assignment->value]);
        $before = $f->facts();
        $reconcile = $this->reconcile($f);
        self::assertSame('needs_reconciliation', $reconcile->run($f->curriculum->assignment, null, false)['status']);
        self::assertSame($before, $f->facts());
        try {
            $reconcile->run($f->curriculum->assignment, null, true, 1);
            self::fail('A partial replay installed a report projection.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $f->facts());
        }
        self::assertSame('applied', $reconcile->run($f->curriculum->assignment, null, true)['status']);
        self::assertSame(
            $expected,
            $s->graduationReporting()->verified($s->graduationReporting()->current($f->curriculum->assignment))
        );
        self::assertSame('ready', $reconcile->run($f->curriculum->assignment, null, true)['status']);
        $after = $f->facts();
        self::assertSame(array_replace($before, [
            'sis_graduation_report_index' => $after['sis_graduation_report_index'],
        ]), $after);
    }

    public function testChangedSourceDuringPromotionRollsBackTheCandidateProjection(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $s = $f->sis;
        $id = $f->curriculum->assignment;
        $s->sql->execute('DELETE FROM sis_graduation_report_index WHERE id = ?', [$id->value]);
        $before = $f->facts();
        $history = $this->createMock(\Domain\Shared\EventSourcing\HistoricalEventStore::class);
        $calls = 0;
        $history->method('latest')->willReturnCallback(function ($stream) use ($f, $s, $id, &$calls) {
            $head = $f->curriculum->r->history->latest($stream);
            if (++$calls === 2) {
                $s->sql->update('sis_graduation_cases', ['source_hash' => str_repeat('c', 64)], ['id' => $id->value]);
            }
            return $head;
        });
        $history->expects(self::never())->method('append');
        $reconcile = new SqlGraduationReportReconciliation(
            $s->sql,
            $history,
            new SqlGraduationRepository($s->sql, $s->graduationReporting()),
            $s->graduationReader(),
            new SqlStudentRecordRepository($s->sql),
            $s->graduationReporting(),
            $s->transactions
        );
        try {
            $reconcile->run($id, null, true);
            self::fail('A changed graduation source installed a reporting projection.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $f->facts());
            self::assertNull($s->graduationReporting()->current($id));
        }
    }

    public function testMigrationRerunPreservesCurrentFactsGrantsAndProtectedReportCheckpoint(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $s = $f->sis;
        $before = $f->facts();
        $projection = $s->sql->rows('sis_graduation_report_index');
        $grants = $s->sql->rows('sis_access_role_permissions');
        $migration = new \CreateSisGraduationReportIndex('20261203000000');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter($s->connection, 'test_migrations')]));
        $migration->up();
        $migration->up();
        self::assertSame($before, $f->facts());
        self::assertSame($projection, $s->sql->rows('sis_graduation_report_index'));
        self::assertSame($grants, $s->sql->rows('sis_access_role_permissions'));
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function testCorruptSealedProjectionBlocksNewDecisionsUntilExplicitVerifiedRecovery(): void
    {
        $f = new GraduationFixture();
        $f->confirm($f->review());
        $review = $f->review('confer');
        $s = $f->sis;
        $s->sql->update(
            'sis_graduation_report_index',
            ['sealed_state' => 'fictional damaged checkpoint'],
            ['id' => $f->curriculum->assignment->value]
        );
        $before = $f->facts();
        try {
            $f->confirm($review);
            self::fail('A corrupt report checkpoint advanced a graduation decision.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $f->facts());
        }
        self::assertSame('applied', $this->reconcile($f)->run($f->curriculum->assignment, null, true)['status']);
        $f->confirm($review);
        self::assertSame('conferred', $this->reports($f)->preview($this->query(), 0)['items'][0]['c1']);
    }
}
