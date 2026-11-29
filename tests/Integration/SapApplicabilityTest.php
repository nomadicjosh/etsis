<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\SapApplicabilityRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapApplicabilityFixture;

final class SapApplicabilityTest extends TestCase
{
    private function fixture(): SapApplicabilityFixture
    {
        require_once dirname(__DIR__) . '/Support/SapApplicabilityFixture.php';
        return new SapApplicabilityFixture();
    }

    public function testActualCohortAndLoadSelectOneOfOverlappingCategoryPeriodsAndRetainOwnerSafeEvidence(): void
    {
        $f = $this->fixture();
        $cohort = $f->cohort();
        $load = $f->load();
        $f->schedule($cohort, 'FULL', true);
        $match = $f->match($load);
        self::assertSame($cohort['id'], $match['applicability']['cohort']['catalog']['year_id']);
        self::assertSame($load->value, $match['applicability']['load']['id']);
        $sap = $f->f->sap;
        $money = $sap->aid->g->sis->sql->rows('sis_journals');
        $id = new EntityId($sap->save(null, 0, $sap->aid->student, $f->assessment($load))['id']);
        $d = $sap->service->show($id)['definition'];
        self::assertSame('FULL', SapApplicabilityRules::context($d['selection']['applicability'])['load_code']);
        self::assertTrue($sap->service->recordedSourcesCurrent($d));
        self::assertSame($money, $sap->aid->g->sis->sql->rows('sis_journals'));
        $sap->aid->asOwner();
        $owner = $sap->service->show($id, 'owner');
        self::assertSame('2024-2025', $owner['current']['selection']['categories']['cohort_code']);
        self::assertSame('FULL', $owner['current']['selection']['categories']['load']['code']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        foreach (['event_id', '"sources":', 'position', 'PRIVATE', 'catalog_id', 'policy_reference'] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
    }

    public function testMissingAndNonmatchingEvidenceNeverFallBackToAnotherCategory(): void
    {
        $f = $this->fixture();
        $cohort = $f->cohort();
        $f->schedule($cohort, 'FULL', true);
        $this->reject(fn() => $f->match(), \InvalidArgumentException::class);
        $load = $f->load();
        self::assertSame($load->value, $f->match($load)['applicability']['load']['id']);
        $f->cohort(2025);
        $this->reject(fn() => $f->match(), \InvalidArgumentException::class);
        $this->reject(fn() => $f->match($load), \InvalidArgumentException::class);
    }

    public function testUnknownEarlierCohortCannotBeInferredFromTheEntryTermOrCurrentCatalog(): void
    {
        $f = $this->fixture();
        $year = $f->catalog->calendar->year(2024);
        $f->schedule(['id' => $year['id']], null);
        $this->reject(fn() => $f->match(), \InvalidArgumentException::class);
    }

    public function testLaterCohortChangesInvalidateFreshAcceptanceButAllowOriginalCorrectionsAndRetries(): void
    {
        $f = $this->fixture();
        $f->schedule($f->cohort());
        $sap = $f->f->sap;
        $input = $f->assessment();
        $reason = 'Fictional reviewed category selection.';
        $review = $sap->service->review(null, 0, $sap->aid->student, $input, $reason);
        $confirm = fn() => $sap->service->confirm(
            new EntityId($review['proposal']['id']),
            0,
            $sap->aid->student,
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $receipt = $confirm();
        $id = new EntityId($receipt['id']);
        $before = $sap->service->show($id)['definition'];
        $pending = $sap->service->review($id, 1, $sap->aid->student, $input, 'Fictional pending correction.');
        $f->cohort(2025);
        $this->reject(
            fn() => $sap->service->confirm(
                $id,
                1,
                $sap->aid->student,
                $input,
                'Fictional pending correction.',
                new EntityId($pending['operation_id']),
                $pending['review_token']
            ),
            \InvalidArgumentException::class
        );
        self::assertSame(LedgerSchema::hash($before), LedgerSchema::hash($sap->service->show($id)['definition']));
        self::assertFalse($sap->service->recordedSourcesCurrent($before));
        $input['selection_mode'] = 'retained';
        $input['selection_hash'] = null;
        $input['gpa_milli'] = 2100;
        $sap->save($id, 1, $sap->aid->student, $input);
        self::assertSame($before['selection'], $sap->service->show($id)['definition']['selection']);
        $sap->aid->g->sis->clock->time = $sap->aid->g->sis->clock->time->modify('+21 minutes');
        self::assertSame($receipt, $confirm());
    }

    public function testLoadChoicesAreScopedPagedAndRequireCurrentIndependentSqlAuthority(): void
    {
        $f = $this->fixture();
        $load = $f->load();
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $choices = fn(?EntityId $after = null) => $sap->service->loadChoices(
            $sap->aid->student,
            $sap->pursuit,
            $s->term,
            $after
        );
        self::assertSame($load->value, $choices()['items'][0]['id']);
        self::assertSame([], $choices($load)['items']);
        self::assertStringNotContainsString('sources', json_encode($choices(), JSON_THROW_ON_ERROR));
        $f->schedule(null, 'FULL');
        $input = $f->assessment($load);
        $review = $sap->service->review(null, 0, $sap->aid->student, $input, 'Fictional load-based SAP.');
        $f->grantLoad(false);
        $this->reject(fn() => $choices(), AccessDeniedException::class);
        $this->reject(fn() => $f->match($load), AccessDeniedException::class);
        $this->reject(
            fn() => $sap->service->confirm(
                new EntityId($review['proposal']['id']),
                0,
                $sap->aid->student,
                $input,
                'Fictional load-based SAP.',
                new EntityId($review['operation_id']),
                $review['review_token']
            ),
            AccessDeniedException::class
        );
        self::assertNull($sap->ledger->load(new EntityId($review['proposal']['id'])));
    }

    public function testRetainedLoadDoesNotChangeAfterLaterRegistrationOrLoadPolicyChanges(): void
    {
        $f = $this->fixture();
        $load = $f->load();
        $f->schedule(null, 'FULL', true);
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $before = $f->match($load);
        $input = $f->assessment($load);
        $id = new EntityId($sap->save(null, 0, $sap->aid->student, $input)['id']);
        $s->clock->time = new \DateTimeImmutable('2026-08-11T12:00:00Z');
        $enrollment = $s->sql->rows('sis_enrollments', ['student_id' => $sap->aid->student->value], 1)[0];
        $section = new EntityId($enrollment['section_id']);
        $drop = $s->drops->review($sap->aid->student, $section);
        $s->drops->commit(
            $sap->aid->student,
            $section,
            new EntityId($drop['enrollment_id']),
            $drop['version'],
            new EntityId($drop['operation_id']),
            $drop['revision'],
            $drop['effective_on']
        );
        $policies = $s->loadPolicies();
        $p = $policies->review(null, ['bands' => [
            ['code' => 'PART', 'label' => 'Part time', 'min_credits_milli' => 0],
            ['code' => 'FULL', 'label' => 'Full time', 'min_credits_milli' => 6000],
        ]], $policies->view()['revision'], 'Fictional changed load bands.');
        $policies->publish(
            null,
            new EntityId($p['operation_id']),
            $p['definition'],
            $p['revision'],
            $p['reason'],
            $p['review_token']
        );
        $s->clock->time = new \DateTimeImmutable('2026-12-21T12:00:00Z');
        self::assertSame($before['applicability'], $f->match($load)['applicability']);
        self::assertTrue($sap->service->recordedSourcesCurrent($sap->service->show($id)['definition']));
        self::assertSame('FULL', SapApplicabilityRules::context($before['applicability'])['load_code']);
    }

    public function testAnotherStudentsLoadAndEditedPeriodDatesCannotSupplyTheCategory(): void
    {
        $f = $this->fixture();
        $load = $f->load();
        $f->schedule(null, 'FULL');
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $other = $s->student();
        $pursuit = new EntityId($s->sql->rows('sis_student_programs', ['student_id' => $other->id->value], 1)[0]['id']);
        $this->reject(
            fn() => $sap->service->policyMatch($other->id, $pursuit, $s->term, $load),
            \InvalidArgumentException::class
        );
        $this->reject(
            fn() => $sap->service->loadChoices($other->id, $sap->pursuit, $s->term),
            AccessDeniedException::class
        );
        $s->sql->update('sis_terms', ['ends_on' => '2026-12-19'], ['id' => $s->term->value]);
        $this->reject(fn() => $f->match($load), \InvalidArgumentException::class);
    }

    public function testChangedCategorySourcesAfterRequiredAuditRollBackTheWholeConfirmation(): void
    {
        $f = $this->fixture();
        $cohort = $f->cohort();
        $f->schedule($cohort);
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $input = $f->assessment();
        $reason = 'Fictional source fence review.';
        $review = $sap->service->review(null, 0, $sap->aid->student, $input, $reason);
        $audit = new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private SapApplicabilityFixture $fixture)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'sap_assessment.recorded') {
                    $this->fixture->cohort(2025);
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $s->sql->rows('sis_history_events');
        $this->reject(
            fn() => $sap->make($audit)->confirm(
                new EntityId($review['proposal']['id']),
                0,
                $sap->aid->student,
                $input,
                $reason,
                new EntityId($review['operation_id']),
                $review['review_token']
            ),
            \InvalidArgumentException::class
        );
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertNull($sap->ledger->load(new EntityId($review['proposal']['id'])));
    }

    public function testTenRecordPagesAndCorruptLoadProjectionFailClosedWithoutExposingSources(): void
    {
        $f = $this->fixture();
        $ids = [];
        for ($i = 0; $i < 11; $i++) {
            $ids[] = $f->load();
        }
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $first = $sap->service->loadChoices($sap->aid->student, $sap->pursuit, $s->term);
        self::assertCount(10, $first['items']);
        self::assertNotNull($first['next_after']);
        $next = $sap->service->loadChoices(
            $sap->aid->student,
            $sap->pursuit,
            $s->term,
            new EntityId($first['next_after'])
        );
        self::assertCount(1, $next['items']);
        self::assertNull($next['next_after']);
        self::assertSame($ids[0]->value, $next['items'][0]['id']);
        $f->schedule(null, 'FULL');
        $s->sql->update('sis_load_determinations', ['classification_code' => 'PART'], ['id' => $ids[0]->value]);
        $this->reject(fn() => $f->match($ids[0]), \Domain\Shared\EventSourcing\CorruptHistoryException::class);
    }

    public function testGenuineHistoricalCohortVerificationSharesTheCallersByteBudget(): void
    {
        $f = $this->fixture();
        $f->cohort();
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $assignment = (new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql))
            ->assignment($sap->pursuit);
        $source = $s->programStatusLedger()->recordedCohort($assignment);
        $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget(maximumBytes: 1);
        $this->reject(
            fn() => $s->programStatusLedger()->recordedCohort($assignment, $source['position'], $budget),
            \Domain\Shared\EventSourcing\HistoryReadLimitException::class
        );
    }

    public function testLaterCohortChangesBlockARealNewOutcomeWithoutRewritingTheEarlierAssessment(): void
    {
        $f = $this->fixture();
        $f->schedule($f->cohort());
        $sap = $f->f->sap;
        $s = $sap->aid->g->sis;
        $id = new EntityId($sap->save(null, 0, $sap->aid->student, $f->assessment())['id']);
        $permission = $s->sql->one('sis_access_permissions', ['name' => \Domain\Aid\Service\SapOutcomeService::DECIDE]);
        $sap->aid->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            true
        );
        $service = new \Domain\Aid\Service\SapOutcomeService(
            new \Domain\Aid\Service\SapOutcomeLedger(
                new \Infrastructure\Persistence\Repository\SqlSapOutcomeRepository($s->sql),
                \EventStoreFixture::history($s->connection->queryBuilder())
            ),
            $sap->ledger,
            $sap->service,
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->access,
            $sap->aid->g->roles,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock)
        );
        $next = EntityId::generate();
        $s->sql->insert('sis_terms', ['id' => $next->value, 'code' => 'FICT.NEXT',
            'starts_on' => '2027-01-05', 'ends_on' => '2027-05-20', 'add_drop_ends_on' => '2027-01-20']);
        $input = ['kind' => 'decision', 'assessment_id' => $id->value, 'period_id' => $next->value,
            'warning' => false, 'prior_status' => 'first_evaluation', 'prior_reference' => 'FICTIONAL.REVIEW',
            'periods_reviewed' => true, 'occurred_on' => '2026-12-21'];
        $review = $service->review(null, 0, $sap->aid->student, $input, 'Fictional outcome review.');
        $before = $sap->service->show($id)['definition'];
        $f->cohort(2025);
        self::assertFalse($sap->service->show($id)['sources_current']);
        $this->reject(
            fn() => $service->confirm(
                new EntityId($review['proposal']['id']),
                0,
                $sap->aid->student,
                $input,
                'Fictional outcome review.',
                new EntityId($review['operation_id']),
                $review['review_token']
            ),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $sap->service->show($id)['definition']);
        self::assertSame([], $s->sql->rows('sis_sap_outcomes'));
    }

    private function reject(callable $run, string $class): void
    {
        try {
            $run();
            self::fail('A category scope or source guard did not hold.');
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e);
        }
    }
}
