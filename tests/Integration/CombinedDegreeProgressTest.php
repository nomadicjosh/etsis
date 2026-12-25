<?php

declare(strict_types=1);

namespace Tests\Integration;

require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
require_once dirname(__DIR__) . '/Support/DegreeProgressFixture.php';

use Domain\DegreeAudit\Service\DegreeProgressService;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAcademicInputRepository;
use PHPUnit\Framework\TestCase;
use DegreeProgressFixture;
use ReusableGroupFixture;
use StudentSpecializationRequirementsFixture;
use TransferAwardFixture;

final class CombinedDegreeProgressTest extends TestCase
{
    private function fixture(
        string $sharing = 'one_component',
        bool $typed = false,
        bool $missingSelection = false,
        bool $organized = false,
        bool $linked = false,
        ?int $recencyMonths = null,
        bool $transferSource = false,
        ?int $evaluationMonths = null,
        ?string $cardOrigin = null,
        ?int $cardGrade = null,
        bool $sinceStart = false,
        bool $latest = false,
        ?\SisFixture $fixture = null,
    ): StudentSpecializationRequirementsFixture {
        $r = new ReusableGroupFixture($fixture);
        $includeTransferGrade = $transferSource || $cardOrigin !== null;
        $r->sis->gradeScale([
            ['code' => 'A','min_score_milli' => 90000,'max_score_milli' => 100000,'points_milli' => 4000,'passes' => true,'counts_gpa' => true],
            ['code' => 'B','min_score_milli' => 80000,'max_score_milli' => 89999,'points_milli' => 3000,'passes' => true,'counts_gpa' => true],
            ['code' => 'F','min_score_milli' => 0,'max_score_milli' => 79999,'points_milli' => 0,'passes' => false,'counts_gpa' => true],
            ...($includeTransferGrade ? [['code' => 'TR', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false]] : []),
        ]);
        $row = $r->groups->view($r->group);
        $d = CourseGroupDefinitionV2::blank($row['definition']['name'])->definition;
        $d['courses'] = $row['definition']['courses'];
        $d['min_credits_milli'] = 3000;
        $d['courses'] = array_slice($d['courses'], 0, 2);
        $d['rules'] = [['id' => EntityId::generate()->value,'mode' => 'choose','minimum_courses' => 1,'course_ids' => array_column($d['courses'], 'course_id')]];
        if ($cardOrigin !== null) {
            $d['rules'][0]['credit_origin'] = $cardOrigin;
        }
        if ($cardGrade !== null) {
            $d['rules'][0]['min_course_grade_points_milli'] = $cardGrade;
        }
        if ($recencyMonths !== null) {
            $d['work_eligibility']['max_age_months_at_pursuit_start'] = $recencyMonths;
        }
        if ($sinceStart) {
            $d['work_eligibility']['completed_since_pursuit_start'] = true;
        }
        if ($evaluationMonths !== null) {
            $d['work_eligibility']['max_age_months_at_evaluation'] = $evaluationMonths;
        }
        if ($transferSource) {
            $source = ['id' => EntityId::generate()->value, 'code' => 'ALLOW', 'name' => 'Fictional permitted college'];
            $r->sis->sql->insert('sis_external_institutions', $source);
            $d['work_eligibility']['transfer_institutions'] = [$source];
        }
        $r->groups->save($r->group, $row['revision'], new CourseGroupDefinitionV2($d));
        $r->groupVersion = $r->publishGroup();
        $r->groupDefinition = $d;
        $r->definition['groups'] = [['group_id' => $r->group->value,'version_id' => $r->groupVersion->value]];
        $r->definition['min_credits_milli'] = $r->definition['min_resident_milli'] = 3000;
        if ($latest) {
            $r->definition['policies']['repeat_gpa'] = 'latest_eligible';
            $r->definition['policies']['repeat_attempt_order'] = 'completion_date';
        }
        $f = new StudentSpecializationRequirementsFixture(
            $r,
            $sharing,
            $typed ? [
                'DATA' => \Domain\Catalog\ValueObject\CurriculumComponentKind::Major,
                'ART' => $linked
                    ? \Domain\Catalog\ValueObject\CurriculumComponentKind::Concentration
                    : \Domain\Catalog\ValueObject\CurriculumComponentKind::Minor,
            ] : [],
            $typed ? [
                'major' => ['minimum' => 1, 'maximum' => 1],
                ($linked ? 'concentration' : 'minor') => ['minimum' => 0, 'maximum' => 1],
            ] : [],
            !$missingSelection,
            $organized,
            $linked ? ['ART' => 'DATA'] : [],
        );
        $r->saveDegree();
        $version = new EntityId($r->publishDegree()['operation_id']);
        $requirements = $f->requirements();
        $review = $requirements->review(
            $f->student,
            $f->assignment,
            $r->degree,
            $version,
            new \Domain\DegreeAudit\ValueObject\PursuitStart('2026-01-31'),
            'Fictional retained degree selection.'
        );
        $requirements->assign($f->student, $f->assignment, $review['review_token']);
        if (!$missingSelection) {
            $f->assign();
        }
        return $f;
    }
    private function service(StudentSpecializationRequirementsFixture $f, int $steps = 100000, ?\Domain\DegreeAudit\Repository\AcademicInputRepository $repository = null): DegreeProgressService
    {
        return DegreeProgressFixture::service(
            $f->r->sis,
            $f->r->history,
            $f->requirements(),
            $f->r->catalog->fixture->cipher,
            $repository,
            $steps,
            $f->service
        );
    }
    private function preview(StudentSpecializationRequirementsFixture $f, ?HistoryReadBudget $budget = null): array
    {
        return $this->service($f)->combined($f->student, $f->assignment, $budget);
    }
    private function work(
        StudentSpecializationRequirementsFixture $f,
        int $index,
        string $grade = 'A',
        ?string $sectionCode = null,
        bool $graded = true,
    ): array {
        $s = $f->r->sis;
        $c = $f->r->groupDefinition['courses'][$index];
        $section = new Section(
            EntityId::generate(),
            new EntityId($c['course_id']),
            $s->term,
            $s->access->actor,
            $sectionCode ?? 'FICTIONAL.' . $index,
            20,
            true,
            true,
            new Money(0, 'USD')
        );
        $s->registration->addSection($section);
        $bindings = $f->r->catalog->bindings();
        $review = $bindings->review($section->id, new EntityId($c['version_id']), 'Fictional retained offering.');
        $bindings->commit($section->id, $review['review_token']);
        $enrollment = $s->service->register($f->student, $section->id)->id;
        if (!$graded) {
            return [$section, $enrollment, []];
        }
        $grades = array_column($s->academicCredits()->choices($f->student, $section->id, $enrollment)['items'], 'id', 'code');
        $review = $s->academicCredits()->review($f->student, $section->id, $enrollment, new EntityId($grades[$grade]), 0);
        $s->academicCredits()->commit($f->student, $section->id, $review['review_token']);
        return [$section,$enrollment,$grades];
    }
    private function snapshot(StudentSpecializationRequirementsFixture $f): array
    {
        $out = [];
        foreach (
            ['sis_history_events','sis_history_streams','sis_history_operations','sis_audit','sis_student_requirements',
            'sis_student_specializations','sis_student_specialization_requirements','sis_requirement_adjustments','sis_academic_credits','sis_student_accounts','sis_enrollments'] as $table
        ) {
            $out[$table] = $f->r->sis->sql->rows($table);
        }
        return $out;
    }
    public function testRepeatEvidenceExplainsLiveWorkWithoutChangingTheReproducedCalculation(): void
    {
        $f = $this->fixture('multiple_components', latest: true);
        $this->work($f, 0);
        $this->work($f, 0, 'B', 'FICTIONAL.REPEAT');
        $service = $this->service($f);
        $live = $this->preview($f)['components'][0]['progress']['records'];
        self::assertSame([null, null], array_column($live, 'ordering_on'));
        $basis = $service->capture($f->student, $f->assignment, new HistoryReadBudget());
        $captured = $basis['result']['components'][0]['progress']['records'];
        self::assertCount(2, $captured);
        self::assertSame([], array_column($captured, 'ordering_on'));
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis);
        self::assertTrue($service->verifySnapshot($snapshot));
        $basis['result']['components'][0]['progress']['records'][0]['course_title'] = 'Different course';
        self::assertFalse($service->verifySnapshot(new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis)));
    }

    public function testRetainedEvaluationIgnoresLaterDegreeAndGroupPublications(): void
    {
        $f = $this->fixture('multiple_components');
        $this->work($f, 0);
        $service = $this->service($f);
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $service->capture($f->student, $f->assignment, new HistoryReadBudget()),
        );
        $summary = $snapshot->summary();
        $fingerprint = $snapshot->fingerprint();

        $row = $f->r->groups->view($f->r->group);
        $group = $row['definition'];
        $group['min_credits_milli'] = 9000;
        $f->r->groups->save($f->r->group, $row['revision'], new CourseGroupDefinitionV2($group));
        $f->r->publishGroup();
        $degree = $f->r->degrees->view($f->r->degree);
        $definition = $degree['definition'];
        $definition['min_credits_milli'] = 9000;
        $f->r->degrees->save(
            $f->r->degree,
            $degree['revision'],
            new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($definition),
        );
        $f->r->publishDegree();

        self::assertTrue($service->verifySnapshot($snapshot));
        self::assertSame($summary, $snapshot->summary());
        self::assertSame($fingerprint, $snapshot->fingerprint());
        $credits = array_column($summary['components'][0]['minimums'], 'required_milli', 'key');
        self::assertSame(3000, $credits['min_credits_milli']);
        $live = array_column($this->preview($f)['components'][0]['progress']['minimums'], 'required_milli', 'key');
        self::assertSame(3000, $live['min_credits_milli'], 'The assigned version, not the newest, stays in force.');
    }

    public function testRetainedSummaryListsWhatRemainsFromItsOwnFrozenResult(): void
    {
        $f = $this->fixture('multiple_components');
        $service = $this->service($f);
        $before = $this->snapshot($f);
        $empty = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $service->capture($f->student, $f->assignment, new HistoryReadBudget()),
        );
        self::assertSame($before, $this->snapshot($f), 'Capturing and summarizing record nothing.');
        $unmet = $empty->summary()['unmet'];
        $minimums = array_values(array_filter($unmet, static fn (array $i): bool => $i['kind'] === 'minimum'));
        $keys = array_column($minimums, 'key');
        self::assertContains('min_credits_milli', $keys);
        $credits = $minimums[array_search('min_credits_milli', $keys, true)];
        self::assertSame(3000, $credits['required_milli']);
        self::assertSame(0, $credits['observed_milli']);
        self::assertSame(3000, $credits['shortfall_milli']);
        self::assertNotEmpty(array_filter(
            $unmet,
            static fn (array $i): bool => in_array($i['kind'], ['group', 'placement_unconfirmed'], true),
        ));
        $json = json_encode($unmet, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($f->student->value, $json);
        self::assertStringNotContainsString($f->r->group->value, $json);

        $this->work($f, 0);
        $complete = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $service->capture($f->student, $f->assignment, new HistoryReadBudget()),
        );
        $remaining = $complete->summary();
        self::assertSame('feasible', $remaining['outcome']);
        self::assertSame([], array_values(array_filter(
            $remaining['unmet'],
            static fn (array $i): bool => in_array($i['kind'], ['group', 'placement_unconfirmed'], true),
        )));
        self::assertSame($empty->summary()['unmet'], $unmet, 'An earlier summary keeps its own list.');
    }

    public function testJointSharingChangesFeasibilityWithoutDoublingOverallCreditsOrCollapsingReusableGroups(): void
    {
        foreach (['one_component' => 'infeasible','multiple_components' => 'feasible'] as $sharing => $expected) {
            $f = $this->fixture($sharing);
            $this->work($f, 0);
            $before = $this->snapshot($f);
            $result = $this->preview($f);
            self::assertSame('review', $result['status']);
            self::assertSame($expected, $result['outcome']);
            self::assertSame($sharing, $result['sharing']);
            self::assertCount(2, $result['components']);
            self::assertCount($sharing === 'one_component' ? 1 : 0, $result['competition']['conflicts']);
            if ($sharing === 'one_component') {
                $conflict = $result['competition']['conflicts'][0];
                self::assertSame([['component' => 0, 'group' => 0], ['component' => 1, 'group' => 0]], $conflict['groups']);
                self::assertSame(3000, $conflict['credit_shortfall_milli']);
                self::assertSame(1, $conflict['course_shortfall']);
                self::assertArrayNotHasKey('group_ids', $conflict);
                $portal = new \Domain\Portal\ValueObject\StudentDegreeProgress($result)->describe();
                self::assertEquals($conflict, $portal['competition']['conflicts'][0]);
                self::assertStringNotContainsString($f->r->group->value, json_encode($portal, JSON_THROW_ON_ERROR));
            }
            foreach ($result['components'] as $component) {
                $progress = $component['progress'];
                self::assertSame(1, $progress['current_record_count']);
                self::assertSame(3000, $progress['gpa']['overall']['credits_milli']);
                self::assertSame(4000, $progress['gpa']['overall']['milli']);
                $group = $progress['allocation']['groups'][0];
                self::assertSame($f->r->group->value, $group['id']);
                self::assertSame($f->r->groupVersion->value, $group['version_id']);
                self::assertCount($sharing === 'multiple_components' ? 1 : 0, $group['placements']);
            }
            self::assertSame($before, $this->snapshot($f));
        }
    }
    public function testTheSearchReservesDifferentCoursesForCompetingComponentsAndRefreshesCorrections(): void
    {
        $f = $this->fixture();
        $this->work($f, 0);
        [$section,$enrollment,$grades] = $this->work($f, 1);
        $first = $this->preview($f);
        self::assertSame('feasible', $first['outcome']);
        $placed = [];
        foreach ($first['components'] as $component) {
            $placed[] = $component['progress']['allocation']['groups'][0]['placements'][0]['course_id'];
        }
        self::assertCount(2, array_unique($placed));
        $s = $f->r->sis;
        $review = $s->academicCredits()->review($f->student, $section->id, $enrollment, new EntityId($grades['F']), 1, reason:'Fictional correction.');
        $s->academicCredits()->commit($f->student, $section->id, $review['review_token']);
        self::assertSame('infeasible', $this->preview($f)['outcome']);
        self::assertSame('feasible', $first['outcome']);
    }
    public function testEverySelectedSpecializationNeedsItsOwnAssignedPublicationAndOneInventoryIsCollected(): void
    {
        $f = $this->fixture('multiple_components');
        $f->select(['DATA','ART']);
        self::assertSame(['status' => 'needs_review','issues' => ['specialization_requirements_missing'],'mode' => 'combined_curriculum'], $this->preview($f));
        $f->assign('ART');
        $repository = new class ($f) implements \Domain\DegreeAudit\Repository\AcademicInputRepository {
            public int $calls = 0;public function __construct(private StudentSpecializationRequirementsFixture $f)
            {
            }
            public function selected(EntityId $credit): ?array
            {
                return new SqlAcademicInputRepository($this->f->r->sis->sql)->selected($credit);
            }
            public function inventory(EntityId $student): \Domain\DegreeAudit\ValueObject\AcademicInputInventory
            {
                $this->calls++;
                return new SqlAcademicInputRepository($this->f->r->sis->sql)->inventory($student);
            }
        };
        $result = $this->service($f, repository:$repository)->combined($f->student, $f->assignment);
        self::assertSame(1, $repository->calls);
        self::assertCount(3, $result['components']);
        self::assertSame(['degree','specialization','specialization'], array_column($result['components'], 'kind'));
    }
    public function testPreparationAndJointSearchLimitsNeverExposePartialComponentResults(): void
    {
        $f = $this->fixture();
        $this->work($f, 0);
        $this->work($f, 1);
        self::assertSame(['status' => 'limited','mode' => 'combined_curriculum'], $this->preview($f, new HistoryReadBudget(2, 2000)));
        self::assertSame(['status' => 'limited','mode' => 'combined_curriculum'], $this->service($f, 1)->combined($f->student, $f->assignment));
    }
    public function testReadScopeOriginalActorAndProjectionEvidenceAreRequired(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $s->access->staff = false;
        $s->access->grants = ['sis:student:read'];
        self::assertSame('review', $this->preview($f)['status']);
        $s->access->grants = ['sis:catalog:manage','sis:degree-audit:assign'];
        try {
            $this->preview($f);
            self::fail('Catalog authority read student progress.');

        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->access->staff = true;
        try {
            $this->service($f)->combined($s->student()->id, $f->assignment);
            self::fail('Foreign scope read combined progress.');

        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $s->sql->update('sis_student_specialization_requirements', ['reference_json' => '{}'], ['assignment_id' => $f->assignment->value]);
        self::assertSame(['status' => 'inconsistent','mode' => 'combined_curriculum'], $this->preview($f));
    }
    private function adjustments(StudentSpecializationRequirementsFixture $f): \Domain\DegreeAudit\Service\RequirementAdjustmentService
    {
        $s = $f->r->sis;
        return new \Domain\DegreeAudit\Service\RequirementAdjustmentService(
            new \Infrastructure\Persistence\Repository\SqlRequirementAdjustmentRepository($s->sql),
            $f->requirements(),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $f->r->history,
            $s->access,
            $s->transactions,
            $s->audit,
            $f->r->catalog->fixture->cipher,
            $s->clock,
            new \Domain\DegreeAudit\Service\PublishedRequirementsReader($f->r->history),
            new \Infrastructure\Persistence\Repository\SqlCourseSearchRepository($s->sql),
            new \Domain\DegreeAudit\Service\StudentCurriculumContext($f->requirements(), $f->service),
            new \Domain\DegreeAudit\Service\SavedCourseRulePreview(new \Domain\Catalog\Service\PublishedCourseReader($f->r->history)),
            $s->academicInputs($f->requirements()),
        );
    }
    private function useGroup(StudentSpecializationRequirementsFixture $f, EntityId $template, EntityId $groupVersion): EntityId
    {
        $row = $f->r->degrees->view($template);
        $d = $row['definition'];
        $d['groups'] = [['group_id' => $f->r->group->value,'version_id' => $groupVersion->value]];
        $f->r->degrees->save($template, $row['revision'], new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($d));
        $review = $f->r->degrees->review($template, 'Fictional retained group choice.');
        return new EntityId($f->r->degrees->publish($template, $review['review_token'])['operation_id']);
    }
    public function testEachComponentKeepsItsOwnGroupPublicationAndPerCourseGradeFloor(): void
    {
        $f = $this->fixture();
        $row = $f->r->groups->view($f->r->group);
        $d = $row['definition'];
        $d['min_course_grade_points_milli'] = 4000;
        $f->r->groups->save($f->r->group, $row['revision'], new CourseGroupDefinitionV2($d));
        $groupVersion = $f->r->publishGroup();
        $version = $this->useGroup($f, new EntityId($f->plans['DATA']['id']), $groupVersion);
        $f->assign('DATA', $version->value);
        $this->work($f, 0, 'B');
        $this->work($f, 1, 'A');
        $result = $this->preview($f);
        self::assertSame('feasible', $result['outcome']);
        $degree = $result['components'][0]['progress']['allocation']['groups'][0];
        $specialization = $result['components'][1]['progress']['allocation']['groups'][0];
        self::assertSame($f->r->groupVersion->value, $degree['version_id']);
        self::assertSame($groupVersion->value, $specialization['version_id']);
        self::assertSame($f->r->groupDefinition['courses'][0]['course_id'], $degree['placements'][0]['course_id']);
        self::assertSame($f->r->groupDefinition['courses'][1]['course_id'], $specialization['placements'][0]['course_id']);
        self::assertSame(4000, $specialization['minimum_grade_points_milli']);
    }
    public function testPursuitWideWaiversApplyToRequiredCoursesAcrossComponentsWithoutCreatingCredits(): void
    {
        $f = $this->fixture('multiple_components');
        $row = $f->r->groups->view($f->r->group);
        $d = $row['definition'];
        $a = $d['courses'][0]['course_id'];
        $b = $d['courses'][1]['course_id'];
        $d['rules'] = [['id' => EntityId::generate()->value,'mode' => 'all','minimum_courses' => 1,'course_ids' => [$a]],
            ['id' => EntityId::generate()->value,'mode' => 'pool','minimum_courses' => 0,'course_ids' => [$b]]];
        $f->r->groups->save($f->r->group, $row['revision'], new CourseGroupDefinitionV2($d));
        $groupVersion = $f->r->publishGroup();
        $version = $this->useGroup($f, $f->r->degree, $groupVersion);
        $requirements = $f->requirements();$review = $requirements->review(
            $f->student,
            $f->assignment,
            $f->r->degree,
            $version,
            new \Domain\DegreeAudit\ValueObject\PursuitStart('2026-01-31'),
            'Fictional degree assignment.'
        );
        $requirements->assign($f->student, $f->assignment, $review['review_token']);
        $version = $this->useGroup($f, new EntityId($f->plans['DATA']['id']), $groupVersion);
        $f->assign('DATA', $version->value);
        $this->work($f, 1);
        self::assertSame('infeasible', $this->preview($f)['outcome']);
        $adjustments = $this->adjustments($f);$waiver = $adjustments->reviewGrant(
            $f->student,
            $f->assignment,
            ['kind' => 'waiver','course_id' => $a],
            'Fictional required-course waiver.'
        );
        $adjustments->commit($f->student, $f->assignment, $waiver['review_token']);
        $before = $this->snapshot($f);
        $result = $this->preview($f);
        self::assertSame('feasible', $result['outcome']);
        foreach ($result['components'] as $component) {
            $p = $component['progress'];
            self::assertSame([$a], $p['allocation']['groups'][0]['waived_courses']);
            self::assertSame(3000, $p['gpa']['overall']['credits_milli']);
            self::assertSame(3000, $p['allocation']['groups'][0]['required_credits_milli']);
            self::assertSame($b, $p['allocation']['groups'][0]['placements'][0]['course_id']);
        }
        self::assertSame($before, $this->snapshot($f));

        $minimum = $adjustments->reviewGrant(
            $f->student,
            $f->assignment,
            [
                'kind' => 'minimum',
                'group_id' => $f->r->group->value,
                'minimum' => 'min_credits_milli',
                'required_milli' => 2000,
            ],
            'Fictional degree-only reduction.',
        );
        $adjustments->commit($f->student, $f->assignment, $minimum['review_token']);
        $records = $this->recordedService($f);
        $record = $records->review($f->student, $f->assignment, 'Fictional retained component review.');
        $components = $record['summary']['components'];
        foreach ($components as $component) {
            self::assertSame(1, $component['groups'][0]['waived_course_count']);
        }
        self::assertSame(
            [['key' => 'min_credits_milli', 'published_milli' => 3000, 'required_milli' => 2000]],
            $components[0]['groups'][0]['minimum_reductions'],
        );
        self::assertArrayNotHasKey('minimum_reductions', $components[1]['groups'][0]);
        self::assertStringNotContainsString($a, json_encode($components, JSON_THROW_ON_ERROR));
    }
    public function testLaterProgramPolicyChangesDoNotMoveSelectionsAndChangedCohortsRequireReview(): void
    {
        $f = $this->fixture();
        $this->work($f, 0);
        $s = $f->r->sis;
        $policy = new \Domain\Catalog\Service\SpecializationPolicyService(
            new \Infrastructure\Persistence\Repository\SqlSpecializationPolicyRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlProgramSpecializationRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
        );
        $policy->saveProgram($s->program, 1, 0, 2, 'multiple_components');
        $r = $f->program->service->review($s->program, $f->r->year, 'Fictional future sharing policy.');
        $next = $f->program->service->publish($s->program, $r['review_token']);
        $result = $this->preview($f);
        self::assertSame('one_component', $result['sharing']);
        self::assertSame('infeasible', $result['outcome']);
        $s->transactions->run(function () use ($s, $f, $next): void {
            $s->sql->lock('sis_students', $f->student->value, 'id');
            $catalogs = new \Infrastructure\Persistence\Repository\SqlCatalogYearRepository($s->sql);
            $catalogs->bind($f->assignment, new EntityId($next['operation_id']), $catalogs->binding($f->assignment)['version']);
        });
        self::assertSame(['status' => 'needs_review','issues' => ['cohort_changed'],'mode' => 'combined_curriculum'], $this->preview($f));
    }
    public function testClosedPursuitsRemainReadableButAChangedActorCannotReceiveACapturedReview(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $s->transactions->run(function () use ($s, $f): void {
            $records = new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql);
            $records->lock($f->student);
            $s->programStatusLedger()->change($records->assignment($f->assignment), 'closed', EntityId::generate(), $s->access->actor, 'Fictional closure.');
        });
        self::assertSame('review', $this->preview($f)['status']);
        $repository = new class ($f) implements \Domain\DegreeAudit\Repository\AcademicInputRepository {
            public function __construct(private StudentSpecializationRequirementsFixture $f)
            {
            }
            public function selected(EntityId $credit): ?array
            {
                return new SqlAcademicInputRepository($this->f->r->sis->sql)->selected($credit);
            }
            public function inventory(EntityId $student): \Domain\DegreeAudit\ValueObject\AcademicInputInventory
            {
                $s = $this->f->r->sis;
                $result = new SqlAcademicInputRepository($s->sql)->inventory($student);
                $s->access->actor = $s->user();
                return $result;
            }
        };
        $this->expectException(AccessDeniedException::class);
        $this->service($f, repository:$repository)->combined($f->student, $f->assignment);
    }
    private function grant(
        StudentSpecializationRequirementsFixture $f,
        array $definition,
        ?EntityId $specialization = null,
    ): array {
        $a = $this->adjustments($f);
        $review = $a->reviewGrant(
            $f->student,
            $f->assignment,
            $definition,
            "Fictional curriculum exception.",
            $specialization,
        );
        $a->commit($f->student, $f->assignment, $review["review_token"], $specialization);
        return $review;
    }
    private function route(StudentSpecializationRequirementsFixture $f, int $course, string $target): array
    {
        $c = $f->r->groupDefinition["courses"][$course];
        return [
            "kind" => "component_route",
            "course_id" => $c["course_id"],
            "course_version_id" => $c["version_id"],
            "target_version_id" => $target,
        ];
    }
    public function testRoutingRestrictsSharedCoursesAndRevocationRestoresThePublishedPolicy(): void
    {
        $f = $this->fixture("multiple_components");
        $this->work($f, 0);
        self::assertSame("feasible", $this->preview($f)["outcome"]);
        $review = $this->grant($f, $this->route($f, 0, $f->versions["DATA"]));
        $result = $this->preview($f);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertContains(
            "component_excluded",
            $result["components"][0]["progress"]["allocation"]["records"][0]["statuses"],
        );
        foreach ($result["components"] as $p) {
            self::assertSame(3000, $p["progress"]["gpa"]["overall"]["credits_milli"]);
        }
        $this->work($f, 1);
        $result = $this->preview($f);
        self::assertSame("feasible", $result["outcome"]);
        self::assertSame(
            $f->r->groupDefinition["courses"][1]["course_id"],
            $result["components"][0]["progress"]["allocation"]["groups"][0]["placements"][0]["course_id"],
        );
        self::assertSame(
            $f->r->groupDefinition["courses"][0]["course_id"],
            $result["components"][1]["progress"]["allocation"]["groups"][0]["placements"][0]["course_id"],
        );
        $a = $this->adjustments($f);
        self::assertTrue($a->routing($f->student, $f->assignment)["items"][0]["applicable"]);
        $revoke = $a->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($review["adjustment"]["adjustment_id"]),
            "Fictional route revocation.",
        );
        $a->commit($f->student, $f->assignment, $revoke["review_token"]);
        self::assertSame([], $a->routing($f->student, $f->assignment)["items"]);
        $history = $a->history($f->student, $f->assignment);
        self::assertCount(2, $history["items"]);
    }
    public function testSpecializationMinimumsUseTheExistingApprovalStreamWithoutChangingDegreeMinimums(): void
    {
        $f = $this->fixture("multiple_components");
        $id = new EntityId($f->choices["DATA"]["id"]);
        $a = $this->adjustments($f);
        $view = $a->view($f->student, $f->assignment, $id);
        self::assertSame("DATA", $view["component"]["code"]);
        $before = $a->view($f->student, $f->assignment)["effective_minimums"];
        $r = $this->grant(
            $f,
            ["kind" => "minimum", "group_id" => null, "minimum" => "min_resident_milli", "required_milli" => 2000],
            $id,
        );
        self::assertSame(
            2000,
            $a->view($f->student, $f->assignment, $id)["effective_minimums"]["degree"]["min_resident_milli"],
        );
        self::assertSame($before, $a->view($f->student, $f->assignment)["effective_minimums"]);
        $combined = $this->preview($f);
        self::assertSame(2000, $combined["components"][1]["progress"]["minimums"][1]["required_milli"]);
        $operation = new EntityId($r['adjustment']['adjustment_id']);
        $recorded = $a->receipt($f->student, $f->assignment, $operation, $id);
        self::assertSame(2000, $recorded['required_milli']);
        self::assertStringContainsString('DATA', $recorded['component_label']);
        $independent = $this->service($f)->specialization($f->student, $f->assignment, $id);
        self::assertSame(2000, $independent["minimums"][1]["required_milli"]);
        $version = $f->publish();
        $f->assign("DATA", $version);
        self::assertSame(
            3000,
            $a->view($f->student, $f->assignment, $id)["effective_minimums"]["degree"]["min_resident_milli"],
        );
        $before = $this->snapshot($f);
        $a->commit($f->student, $f->assignment, $r["review_token"], $id);
        self::assertSame($before, $this->snapshot($f));
    }
    public function testSpecializationWaiverAppliesAcrossThePursuitButSubstitutionsStayInTheirComponent(): void
    {
        $f = $this->fixture("multiple_components");
        $a = $this->adjustments($f);
        $id = new EntityId($f->choices["DATA"]["id"]);
        $courses = $f->r->groupDefinition["courses"];
        $this->grant(
            $f,
            [
                "kind" => "substitution",
                "course_id" => $courses[0]["course_id"],
                "replacement_course_id" => $courses[1]["course_id"],
                "replacement_version_id" => $courses[1]["version_id"],
            ],
            $id,
        );
        self::assertSame([], $a->view($f->student, $f->assignment)["effective_minimums"]["substitutions"]);
        self::assertCount(1, $a->view($f->student, $f->assignment, $id)["effective_minimums"]["substitutions"]);
        $revoke = $a->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($a->view($f->student, $f->assignment, $id)["items"][0]["adjustment_id"]),
            "Fictional replacement revocation.",
            $id,
        );
        $a->commit($f->student, $f->assignment, $revoke["review_token"], $id);
        $this->grant($f, ["kind" => "waiver", "course_id" => $courses[0]["course_id"]], $id);
        self::assertSame(
            [$courses[0]["course_id"]],
            $a->view($f->student, $f->assignment)["effective_minimums"]["waived_course_ids"],
        );
        self::assertSame(
            [$courses[0]["course_id"]],
            $a->view($f->student, $f->assignment, $id)["effective_minimums"]["waived_course_ids"],
        );
    }
    public function testRoutingAndPendingSpecializationApprovalsNoticeAssignmentChangesAndKeepAcceptedRetries(): void
    {
        $f = $this->fixture("multiple_components");
        $a = $this->adjustments($f);
        $route = $this->grant($f, $this->route($f, 0, $f->versions["DATA"]));
        $id = new EntityId($f->choices["DATA"]["id"]);
        $pending = $a->reviewGrant(
            $f->student,
            $f->assignment,
            ["kind" => "minimum", "group_id" => null, "minimum" => "min_resident_milli", "required_milli" => 2000],
            "Fictional pending approval.",
            $id,
        );
        $f->select([]);
        self::assertSame(["component_routing_changed"], $this->preview($f)["issues"]);
        $before = $this->snapshot($f);
        $a->commit($f->student, $f->assignment, $route["review_token"]);
        self::assertSame($before, $this->snapshot($f));
        try {
            $a->commit($f->student, $f->assignment, $pending["review_token"], $id);
            self::fail("Removed assignment must reject pending approval.");
        } catch (\InvalidArgumentException | \Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
        $f->select(["DATA"]);
        $f->assign();
        self::assertSame(["component_routing_changed"], $this->preview($f)["issues"]);
        $route2 = $this->grant($f, $this->route($f, 0, $f->versions["DATA"]));
        self::assertSame($route["adjustment"]["adjustment_id"], $route2["previous"]["adjustment_id"]);
        self::assertSame("review", $this->preview($f)["status"]);
    }

    public function testOwnerPortalUsesTheJointPlanAndWithholdsApprovalAndInternalReferences(): void
    {
        $f = $this->fixture("multiple_components");
        $this->work($f, 0);
        $this->grant($f, $this->route($f, 0, $f->versions["DATA"]));
        $s = $f->r->sis;
        $owner = $s->admissions->person($s->admissions->student($f->student)->personId)->ownerUserId;
        self::assertNotNull($owner);
        $s->access->staff = false;
        $s->access->actor = $owner;
        $portal = new \Domain\Portal\Service\StudentProgressService(
            new \Infrastructure\Persistence\Repository\SqlCampusRepository(
                $s->sql,
                $s->clock,
                new \Infrastructure\Portal\SymfonyContentMarkup(),
            ),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $this->service($f),
            $s->access,
        );
        $before = $this->snapshot($f);
        $result = $portal->review($f->student, $f->assignment);
        self::assertSame("combined_curriculum", $result["mode"]);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertCount(2, $result["components"]);
        self::assertSame("specialization", $result["components"][1]["progress"]["context"]["kind"]);
        self::assertStringContainsString("Specialization DATA", $result["components"][1]["label"]);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (
            [
                $f->student->value,
                $f->assignment->value,
                $f->versions["DATA"],
                "context_hash",
                "reason",
                "adjustment_id",
                "requirement_decision_id",
            ] as $secret
        ) {
            self::assertStringNotContainsString($secret, $json);
        }
        self::assertSame($before, $this->snapshot($f));
        try {
            $this->service($f)->combined($f->student, $f->assignment);
            self::fail("Staff route must remain staff-only.");
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->access->actor = $s->user();
        $this->expectException(RecordNotFoundException::class);
        $portal->review($f->student, $f->assignment);
    }
    public function testRoutingReviewsExpireAndRejectForeignTargetsOrClientSuppliedScopeWithoutWrites(): void
    {
        $f = $this->fixture();
        $a = $this->adjustments($f);
        $d = $this->route($f, 0, $f->versions["DATA"]);
        $pending = $a->reviewGrant($f->student, $f->assignment, $d, "Fictional pending routing.");
        $before = $this->snapshot($f);
        $f->r->sis->clock->time = $f->r->sis->clock->time->modify("+21 minutes");
        try {
            $a->commit($f->student, $f->assignment, $pending["review_token"]);
            self::fail("Expired routing review accepted.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
        foreach (
            [array_replace($d, ["target_version_id" => EntityId::generate()->value]), $d + ["component" => []]] as $invalid
        ) {
            try {
                $a->reviewGrant($f->student, $f->assignment, $invalid, "Fictional invalid routing.");
                self::fail("Invalid routing accepted.");
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $this->snapshot($f));
            }
        }
    }
    public function testSpecializationPlacementPublicationAndGroupMinimumApprovalsShareTheirRetainedScope(): void
    {
        $f = $this->fixture("multiple_components");
        $id = new EntityId($f->choices["DATA"]["id"]);
        $course = $f->r->groupDefinition["courses"][0];
        $this->grant(
            $f,
            ["kind" => "placement", "course_id" => $course["course_id"], "group_id" => $f->r->group->value],
            $id,
        );
        $this->grant(
            $f,
            [
                "kind" => "minimum",
                "group_id" => $f->r->group->value,
                "minimum" => "min_credits_milli",
                "required_milli" => 2000,
            ],
            $id,
        );
        $publications = $f->r->catalog->publications();
        $review = $publications->review(new EntityId($course["course_id"]), "Fictional new publication.");
        $version = $publications->publish(new EntityId($course["course_id"]), $review["review_token"])["operation_id"];
        $this->grant(
            $f,
            ["kind" => "course_version", "course_id" => $course["course_id"], "version_id" => $version],
            $id,
        );
        $a = $this->adjustments($f);
        $scoped = $a->view($f->student, $f->assignment, $id)["effective_minimums"];
        self::assertSame(2000, $scoped["groups"][$f->r->group->value]["min_credits_milli"]);
        self::assertSame($f->r->group->value, $scoped["placements"][$course["course_id"]]["group_id"]);
        self::assertTrue($scoped["accepted_course_versions"][$course["course_id"]][$version]);
        $degree = $a->view($f->student, $f->assignment)["effective_minimums"];
        self::assertSame([], $degree["placements"]);
        self::assertSame([], $degree["accepted_course_versions"]);
        self::assertSame(3000, $degree["groups"][$f->r->group->value]["min_credits_milli"]);
        self::assertCount(3, $a->history($f->student, $f->assignment)["items"]);
        $f->select([]);
        $former = $a->view($f->student, $f->assignment)["items"];
        self::assertCount(3, $former);
        self::assertFalse($former[0]["applicable"]);
        $revoke = $a->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($former[0]["adjustment_id"]),
            "Fictional obsolete specialization approval revocation.",
        );
        $a->commit($f->student, $f->assignment, $revoke["review_token"]);
        self::assertCount(2, $a->view($f->student, $f->assignment)["items"]);
    }

    public function testReassigningTheSamePublicationNeedsAFreshPlacementApprovalAndAllowsObsoleteCleanup(): void
    {
        $f = new StudentSpecializationRequirementsFixture();
        $f->assign();
        $id = new EntityId($f->choices["DATA"]["id"]);
        $d = [
            "kind" => "placement",
            "course_id" => $f->r->groupDefinition["courses"][0]["course_id"],
            "group_id" => $f->r->group->value,
        ];
        $first = $this->grant($f, $d, $id);
        $f->select([]);
        $f->select(["DATA"]);
        $f->assign();
        $next = $this->grant($f, $d, $id);
        self::assertSame($first["adjustment"]["adjustment_id"], $next["previous"]["adjustment_id"]);
        $a = $this->adjustments($f);
        self::assertTrue($a->view($f->student, $f->assignment, $id)["items"][0]["applicable"]);
        $f->select([]);
        $view = $a->view($f->student, $f->assignment);
        self::assertNull($view["selection"]);
        self::assertCount(1, $view["items"]);
        $revoke = $a->reviewRevoke(
            $f->student,
            $f->assignment,
            new EntityId($next["adjustment"]["adjustment_id"]),
            "Fictional obsolete approval cleanup before degree assignment.",
        );
        $a->commit($f->student, $f->assignment, $revoke["review_token"]);
        self::assertSame([], $a->view($f->student, $f->assignment)["items"]);
    }

    public function testEarlierSpecializationComparisonKeepsItsOriginalApprovalAfterACohortCorrection(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f->choices["DATA"]["id"]);
        $this->grant(
            $f,
            ["kind" => "minimum", "group_id" => null, "minimum" => "min_resident_milli", "required_milli" => 2000],
            $id,
        );
        $s = $f->r->sis;
        $r = $f->program->service->review($s->program, $f->r->year, "Fictional later program cohort.");
        $next = $f->program->service->publish($s->program, $r["review_token"]);
        $s->transactions->run(function () use ($s, $f, $next): void {
            $s->sql->lock("sis_students", $f->student->value, "id");
            $catalogs = new \Infrastructure\Persistence\Repository\SqlCatalogYearRepository($s->sql);
            $catalogs->bind(
                $f->assignment,
                new EntityId($next["operation_id"]),
                $catalogs->binding($f->assignment)["version"],
            );
        });
        $before = $this->snapshot($f);
        $old = $this->service($f)->specialization($f->student, $f->assignment, $id);
        self::assertTrue($old["context"]["cohort_changed"]);
        self::assertSame(2000, $old["minimums"][1]["required_milli"]);
        self::assertSame(["cohort_changed"], $this->preview($f)["issues"]);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testSavedRulePlacementApprovalsUseTheSameSpecializationScopeAndCombinedSearch(): void
    {
        $f = $this->fixture("multiple_components");
        $this->work($f, 0);
        $s = $f->r->sis;
        $course = $f->r->groupDefinition["courses"][0];
        $rules = new \Domain\Rules\Service\CourseRuleService(
            new \Infrastructure\Persistence\Repository\SqlCourseRuleRepository($s->sql),
            new \Domain\Catalog\Service\PublishedCourseReader($f->r->history),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
        $saved = $rules->save(null, null, "DA.SPECIALIZATION", "Fictional specialization rule", [
            "condition" => "AND",
            "rules" => [["id" => "course_id", "operator" => "equal", "value" => $course["course_id"]]],
        ]);
        $group = EntityId::generate();
        $d = CourseGroupDefinitionV2::blank("Fictional rule specialization")->definition;
        $d["min_credits_milli"] = 3000;
        $d["rules"] = [
            [
                "id" => EntityId::generate()->value,
                "mode" => "credits",
                "minimum_courses" => 0,
                "minimum_credits_milli" => 3000,
                "course_ids" => [],
                "eligibility" => $saved,
            ],
        ];
        $f->r->groups->create($group, new CourseGroupDefinitionV2($d));
        $review = $f->r->groups->review($group, "Fictional retained rule group.");
        $groupVersion = new EntityId($f->r->groups->publish($group, $review["review_token"])["operation_id"]);
        $plan = new EntityId($f->plans["DATA"]["id"]);
        $row = $f->r->degrees->view($plan);
        $definition = $row["definition"];
        $definition["groups"] = [["group_id" => $group->value, "version_id" => $groupVersion->value]];
        $f->r->degrees->save(
            $plan,
            $row["revision"],
            new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($definition),
        );
        $review = $f->r->degrees->review($plan, "Fictional rule specialization publication.");
        $requirements = $f->r->degrees->publish($plan, $review["review_token"])["operation_id"];
        $f->assign("DATA", $requirements);
        $id = new EntityId($f->choices["DATA"]["id"]);
        $a = $this->adjustments($f);
        self::assertSame(
            [],
            $a->placementGroups(
                $f->student,
                $f->assignment,
                new EntityId($course["course_id"]),
                new EntityId($course["version_id"]),
            )["placement_groups"],
        );
        $choices = $a->placementGroups(
            $f->student,
            $f->assignment,
            new EntityId($course["course_id"]),
            new EntityId($course["version_id"]),
            $id,
        );
        self::assertSame($group->value, $choices["placement_groups"][0]["id"]);
        $this->grant(
            $f,
            [
                "kind" => "placement",
                "course_id" => $course["course_id"],
                "rule_course_version_id" => $course["version_id"],
                "group_id" => $group->value,
            ],
            $id,
        );
        self::assertSame([], $a->view($f->student, $f->assignment)["effective_minimums"]["placements"]);
        self::assertSame("feasible", $this->preview($f)["outcome"]);
        $degree = $f->requirements()->view($f->student, $f->assignment)["requirements"]["version_id"];
        $this->grant($f, $this->route($f, 0, $degree));
        self::assertSame("infeasible", $this->preview($f)["outcome"]);
    }

    public function testMajorsAndMinorsUseTheSameRetainedRequirementsSharingAndPrivateOwnerResult(): void
    {
        $f = $this->fixture('multiple_components', typed: true);
        $f->select(['DATA', 'ART']);
        $f->assign('ART');
        $this->work($f, 0);
        $result = $this->preview($f);
        self::assertSame('review', $result['status']);
        $types = [];
        foreach ($result['components'] as $component) {
            if ($component['kind'] !== 'degree') {
                $types[] = $component['progress']['context']['specialization']['kind'];
            }
        }
        sort($types);
        self::assertSame(['major', 'minor'], $types);
        $s = $f->r->sis;
        $s->access->actor = $s->admissions->person($s->admissions->student($f->student)->personId)->ownerUserId;
        $s->access->staff = false;
        $owned = $this->service($f)->student($f->student, $f->assignment);
        self::assertSame('review', $owned['status']);
        $safe = new \Domain\Portal\ValueObject\StudentDegreeProgress($owned)->describe();
        self::assertCount(3, $safe['components']);
        $labels = implode(' ', array_column($safe['components'], 'label'));
        self::assertStringContainsString('Major DATA', $labels);
        self::assertStringContainsString('Minor ART', $labels);
        self::assertStringNotContainsString($f->choices['DATA']['id'], json_encode($safe, JSON_THROW_ON_ERROR));
        self::assertCount(1, $f->r->sis->sql->rows('sis_academic_credits'));
    }

    public function testRequiredMajorCannotDisappearThroughTheOwnerDegreeOnlyFastPath(): void
    {
        $f = $this->fixture(typed: true, missingSelection: true);
        $service = $this->service($f);
        $owner = $f->r->sis->admissions->person($f->r->sis->admissions->student($f->student)->personId)->ownerUserId;
        $f->r->sis->access->actor = $owner;
        $f->r->sis->access->staff = false;
        $result = $service->student($f->student, $f->assignment);
        self::assertSame('needs_review', $result['status']);
        self::assertSame(['component_selection_missing'], $result['issues']);
        self::assertArrayNotHasKey('allocation', $result);
    }

    public function testCombinedOwnerProgressRetainsDepartmentLabelsWithoutExposingOrganizationIds(): void
    {
        $f = $this->fixture('multiple_components', true, organized: true);
        $f->select(['DATA', 'ART']);
        $f->assign('ART');
        $result = $this->preview($f);
        self::assertSame('review', $result['status']);
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($result)->describe();
        $major = $owner['components'][1];
        self::assertSame('Fictional DATA department', $major['department']['title']);
        self::assertSame('Fictional Arts college', $major['department']['school']['title']);
        self::assertArrayNotHasKey('id', $major['department']);
        self::assertArrayNotHasKey('id', $major['department']['school']);
        $department = $result['components'][1]['progress']['context']['specialization']['department'];
        $f->r->sis->sql->update(
            'sis_catalog_classifications',
            ['title' => 'Current renamed department'],
            ['id' => $department['id']],
        );
        $fresh = new \Domain\Portal\ValueObject\StudentDegreeProgress($this->preview($f))->describe();
        self::assertSame($major['department'], $fresh['components'][1]['department']);
        self::assertSame('Minor ART', explode(' · ', $fresh['components'][2]['label'])[0]);
    }

    public function testRequiredMajorLabelsRemainHistoricalAndPrivateInCombinedProgress(): void
    {
        $f = $this->fixture('multiple_components', typed: true, linked: true);
        $f->select(['DATA', 'ART']);
        $f->assign('ART');
        $result = $this->preview($f);
        self::assertSame('review', $result['status']);
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($result)->describe();
        $child = $owner['components'][2];
        self::assertSame(['code' => 'DATA', 'title' => 'Fictional DATA'], $child['parent_major']);
        self::assertArrayNotHasKey('id', $child['parent_major']);
        $retained = $result['components'][2]['progress']['context']['specialization'];
        self::assertArrayHasKey('id', $retained['parent_major']);
        $f->r->sis->sql->update(
            'sis_program_specializations',
            ['title' => 'Current changed major'],
            ['id' => $f->choices['DATA']['id']],
        );
        $fresh = new \Domain\Portal\ValueObject\StudentDegreeProgress($this->preview($f))->describe();
        self::assertSame($child['parent_major'], $fresh['components'][2]['parent_major']);
    }


    private function recordedService(
        StudentSpecializationRequirementsFixture $f,
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ): \Domain\DegreeAudit\Service\DegreeProgressRecordService {
        $s = $f->r->sis;
        return new \Domain\DegreeAudit\Service\DegreeProgressRecordService(
            $this->service($f),
            new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $f->service,
            $s->admissions,
            $f->r->history,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($f->r->catalog->fixture->cipher, $s->clock),
            new \Domain\DegreeAudit\Service\RecordedProgressReader(
                new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
                $f->r->history,
            ),
        );
    }

    private function subgroupFixture(
        string $sharing = "one_component",
        int $scarceCourses = 2,
    ): StudentSpecializationRequirementsFixture {
        $f = $this->fixture($sharing);
        $r = $f->r;
        $pool = $r->groupDefinition["courses"];
        foreach (range(103, 102 + $scarceCourses) as $number) {
            $code = "SCI." . $number;
            $id = EntityId::generate();
            $r->sis->registration->addCourse(new \Domain\Catalog\Course($id, $code, "Fictional " . $code, 3000));
            $review = $r->catalog->publications()->review($id, "Fictional surplus coursework.");
            $version = $r->catalog->publications()->publish($id, $review["review_token"]);
            $pool[] = ["course_id" => $id->value, "version_id" => $version["operation_id"]];
        }
        $references = $r->definition["groups"];
        foreach (range(1, $scarceCourses) as $index) {
            $surplus = $index === $scarceCourses;
            $name = $surplus ? "Connected surplus group" : "Scarce group " . $index;
            $definition = $r->groupDefinition;
            $definition["name"] = $name;
            $definition["courses"] = $surplus
            ? [$pool[0], ...array_slice($pool, $scarceCourses)]
            : array_slice($pool, 0, $scarceCourses);
            $definition["rules"][0]["id"] = EntityId::generate()->value;
            $definition["rules"][0]["course_ids"] = array_column($definition["courses"], "course_id");
            $group = EntityId::generate();
            $r->groups->create($group, new CourseGroupDefinitionV2($definition));
            $review = $r->groups->review($group, "Fictional subgroup proof fixture.");
            $version = $r->groups->publish($group, $review["review_token"]);
            $references[] = ["group_id" => $group->value, "version_id" => $version["operation_id"]];
        }
        $row = $r->degrees->view($r->degree);
        $definition = $row["definition"];
        $definition["groups"] = $references;
        $r->degrees->save(
            $r->degree,
            $row["revision"],
            new \Domain\DegreeAudit\ValueObject\AuditRequirementsV3($definition),
        );
        $version = new EntityId($r->publishDegree()["operation_id"]);
        $requirements = $f->requirements();
        $review = $requirements->review(
            $f->student,
            $f->assignment,
            $r->degree,
            $version,
            new \Domain\DegreeAudit\ValueObject\PursuitStart("2026-01-31"),
            "Fictional retained subgroup requirements.",
        );
        $requirements->assign($f->student, $f->assignment, $review["review_token"]);
        // The work helper uses this course list; the retained first group remains the original two-course pool.
        $r->groupDefinition["courses"] = $pool;
        return $f;
    }

    public function testFiveGroupShortagePreservesTheEarlierBoundDuringReplay(): void
    {
        $f = $this->subgroupFixture(scarceCourses: 4);
        $sis = $f->r->sis;
        $sis->registration->configureWindow(
            $sis->term,
            new \Domain\Registration\RegistrationWindow($sis->registration->window($sis->term)->dates, 6),
        );
        foreach (range(0, 5) as $index) {
            $this->work($f, $index);
        }
        $before = $this->snapshot($f);
        $service = $this->service($f);
        $basis = $service->capture($f->student, $f->assignment, new HistoryReadBudget());
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis);
        self::assertTrue($service->verifySnapshot($snapshot));
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($basis['result'])->describe();
        self::assertCount(1, $owner['competition']['conflicts']);
        $shortage = $owner['competition']['conflicts'][0];
        self::assertCount(5, $shortage['groups']);
        self::assertSame(3000, $shortage['credit_shortfall_milli']);
        self::assertSame(1, $shortage['course_shortfall']);
        self::assertArrayNotHasKey('analysis_limited', $owner['competition']);
        unset($basis['shortage_search']);
        self::assertFalse($service->verifySnapshot(new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis)));
        $basis['result']['competition'] = ['conflicts' => [], 'more_conflicts' => false, 'analysis_limited' => true];
        self::assertTrue($service->verifySnapshot(new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis)));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testSubgroupShortageSurvivesOwnerCurationAndFrozenReplayAfterGradeCorrection(): void
    {
        $f = $this->subgroupFixture();
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        foreach ([1, 2, 3] as $index) {
            $this->work($f, $index);
        }
        $before = $this->snapshot($f);
        $result = $this->preview($f);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertCount(1, $result["competition"]["conflicts"]);
        $conflict = $result["competition"]["conflicts"][0];
        self::assertCount(3, $conflict["groups"]);
        self::assertSame(3000, $conflict["credit_shortfall_milli"]);
        self::assertSame(1, $conflict["course_shortfall"]);
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($result)->describe();
        self::assertEquals($result["competition"], $owner["competition"]);
        self::assertStringNotContainsString("group_ids", json_encode($owner["competition"], JSON_THROW_ON_ERROR));
        self::assertSame($before, $this->snapshot($f));
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional subgroup observation.");
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        $events = iterator_to_array(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
            ),
        );
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($events[0]->payload()["snapshot"]);
        self::assertEquals($result["competition"], $snapshot->data["result"]["competition"]);
        $grades = array_column(
            $s->academicCredits()->choices($f->student, $section->id, $enrollment)["items"],
            "id",
            "code",
        );
        $correction = $s->academicCredits()->review(
            $f->student,
            $section->id,
            $enrollment,
            new EntityId($grades["F"]),
            1,
            reason: "Fictional attributed final-grade correction.",
        );
        $s->academicCredits()->commit($f->student, $section->id, $correction["review_token"]);
        self::assertNotSame($result["competition"], $this->preview($f)["competition"]);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
    }

    public function testSubgroupBoundRespectsPermittedSharingAcrossCurriculumComponents(): void
    {
        $f = $this->subgroupFixture("multiple_components");
        foreach ([0, 1, 2, 3] as $index) {
            $this->work($f, $index);
        }
        $result = $this->preview($f);
        self::assertSame("feasible", $result["outcome"]);
        self::assertSame([], $result["competition"]["conflicts"]);
    }

    public function testRecordedReviewFreezesItsBasisAndOriginalRetryAfterNewAcademicFacts(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $this->work($f, 0);
        $records = $this->recordedService($f);
        $before = $s->sql->rows("sis_history_events");
        $review = $records->review($f->student, $f->assignment, "Fictional advising review.");
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        self::assertArrayNotHasKey("inputs", $review);
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $record = $records->show(
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            "staff",
        );
        self::assertEquals($review["summary"], $record["summary"]);
        self::assertStringNotContainsString("work_ids", json_encode($record, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(
            "course_review",
            json_encode($record, JSON_THROW_ON_ERROR),
        );
        $events = \EventStoreFixture::framework(
            $s->connection->queryBuilder(),
        )->getAggregateHistoryFor(
            new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
        );
        $event = iterator_to_array($events)[0];
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $event->payload()["snapshot"],
        );
        $this->work($f, 1);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        $s->clock->time = $s->clock->time->modify("+21 minutes");
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame(
            $record,
            $records->show(
                $f->student,
                $f->assignment,
                new EntityId($review["operation_id"]),
                "staff",
            ),
        );
        self::assertCount(1, $s->sql->rows("sis_degree_progress_records"));
        $page = $records->listing($f->student, $f->assignment, "staff");
        self::assertCount(1, $page["items"]);
        self::assertTrue($page["can_record"]);
    }

    public function testSavedReviewKeepsItsFrozenExplanationsWithoutListingInProgressWork(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $this->work($f, 0);
        $this->work($f, 1, graded: false);
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional advising review.");
        $records->confirm(
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        );
        $id = new EntityId($review["operation_id"]);
        $saved = $records->show($f->student, $f->assignment, $id, "staff")["summary"]["explanations"];
        self::assertSame("recorded", $saved["status"]);
        // The journal stores keys canonically; the content is the same as the reviewed preview.
        self::assertEquals($review["summary"]["explanations"], $saved);
        $group = $saved["components"][0]["report"]["groups"][0];
        // The completed course keeps its explanation; the in-progress registration is only counted.
        $codes = array_column(array_column($group["rows"], "explanation"), "code");
        self::assertCount(1, $codes);
        self::assertContains($codes[0], ["applied", "eligible"]);
        self::assertSame(1, $group["in_progress_not_listed"]);
        $json = json_encode($saved, JSON_THROW_ON_ERROR);
        foreach ($saved["components"] as $component) {
            foreach ($component["report"]["groups"] as $each) {
                self::assertNotContains("in_progress", array_column($each["rows"], "status"));
            }
        }
        self::assertStringNotContainsString('"reason"', $json);
        $payload = iterator_to_array(\EventStoreFixture::framework($s->connection->queryBuilder())
            ->getAggregateHistoryFor(new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($id->value)))[0]
            ->payload();
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($payload["snapshot"]);
        self::assertSame($snapshot->fingerprint(), $payload["explanations"]["snapshot_fingerprint"]);

        // Later coursework changes the live audit, never the saved explanations.
        $this->work($f, 0, 'B', 'FICTIONAL.REPEAT');
        self::assertSame($saved, $records->show($f->student, $f->assignment, $id, "staff")["summary"]["explanations"]);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));

        // Altered explanations or a different snapshot binding are corrupt history.
        foreach (
            [
                fn(array $p): array => ["explanations" => ["digest" => str_repeat("0", 64)] + $p["explanations"]] + $p,
                fn(array $p): array => [
                    "explanations" => ["snapshot_fingerprint" => str_repeat("a", 64)] + $p["explanations"],
                ] + $p,
                fn(array $p): array => ["explanations" => ["format" => 2] + $p["explanations"]] + $p,
            ] as $tamper
        ) {
            try {
                \Domain\DegreeAudit\RecordedDegreeProgress::validate($tamper($payload));
                self::fail("Altered saved explanations were accepted.");
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAReviewSavedBeforeExplanationsStaysUnchangedAndSaysTheyWereNotRecorded(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $this->work($f, 0);
        $records = $this->recordedService($f);
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $this->service($f)->capture($f->student, $f->assignment, new HistoryReadBudget()),
        );
        $id = EntityId::generate();
        $reason = "Fictional earlier review.";
        $payload = [
            "operation_id" => $id->value,
            "snapshot" => $snapshot->data,
            "intent" => hash("sha256", json_encode([
                $f->student->value,
                $f->assignment->value,
                $snapshot->fingerprint(),
                $reason,
            ], JSON_THROW_ON_ERROR)),
        ];
        $at = $s->clock->now();
        $f->r->history->append(
            new \Domain\Shared\EventSourcing\StreamReference(
                new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($id->value),
                "recorded_degree_progress",
            ),
            $id,
            0,
            new \Domain\Shared\EventSourcing\EventContext($s->access->actor, $at, $id, reason: $reason),
            [
                \Domain\DegreeAudit\Event\DegreeProgressWasRecorded::occur(
                    new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($id->value),
                    $payload,
                    ["__aggregate_type" => "recorded_degree_progress"],
                )->withPlayhead(1),
            ],
        );
        $reader = new \Domain\DegreeAudit\Service\RecordedProgressReader(
            new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql),
            $f->r->history,
        );
        (new \Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository($s->sql))
            ->insert($reader->projection($id, $snapshot, $at));
        $before = $s->sql->rows("sis_history_events");
        $shown = $records->show($f->student, $f->assignment, $id, "staff");
        self::assertSame(["status" => "not_recorded"], $shown["summary"]["explanations"]);
        self::assertEquals($snapshot->summary(), array_diff_key($shown["summary"], ["explanations" => true]));
        $events = $s->sql->rows("sis_history_events");
        self::assertSame(array_column($before, "payload"), array_column($events, "payload"));
        $stored = iterator_to_array(\EventStoreFixture::framework($s->connection->queryBuilder())
            ->getAggregateHistoryFor(new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($id->value)))[0]
            ->payload();
        $keys = array_keys($stored);
        sort($keys);
        self::assertSame(["intent", "operation_id", "snapshot"], $keys);
        self::assertSame($snapshot->fingerprint(), (new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $stored["snapshot"],
        ))->fingerprint());
        self::assertSame($id->value, $reader->read($id, new HistoryReadBudget())?->event->payload()["operation_id"]);
    }

    public static function recordingFailures(): array
    {
        return [["source"], ["audit"], ["actor"], ["duty"], ["expiry"]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("recordingFailures")]
    public function testRecordingChecksRollBackAuditProjectionAndHistory(string $failure): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $this->work($f, 0);
        $review = $this->recordedService($f)->review(
            $f->student,
            $f->assignment,
            "Fictional protected reason.",
        );
        $tables = [
            "sis_history_events",
            "sis_history_operations",
            "sis_academic_credits",
            "sis_degree_progress_records",
            "sis_audit",
        ];
        $before = array_map($s->sql->rows(...), $tables);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method("record")->willReturnCallback(function () use ($f, $s, $failure): void {
            if ($failure === "source") {
                $this->work($f, 1);
            } elseif ($failure === "audit") {
                throw new \RuntimeException("Fictional audit refusal.");
            } elseif ($failure === "actor") {
                $s->access->actor = $s->user();
            } elseif ($failure === "duty") {
                $s->access->staff = false;
                $s->access->grants = ["sis:student:read"];
            } else {
                $s->clock->time = $s->clock->time->modify("+21 minutes");
            }
        });
        try {
            $this->recordedService($f, $audit)->confirm(
                $f->student,
                $f->assignment,
                new EntityId($review["operation_id"]),
                $review["revision"],
                $review["reason"],
                $review["review_token"],
            );
            self::fail("A changed recording context was accepted.");
        } catch (\RuntimeException $e) {
            self::assertSame(
                $failure === "audit"
                    ? \RuntimeException::class
                    : (in_array($failure, ["actor", "duty"], true)
                        ? AccessDeniedException::class
                        : \Domain\Shared\Exception\ConcurrentModificationException::class),
                $e::class,
            );
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
        }
    }

    public function testRecordingDutyIsIndependentAndOwnerReadsHaveNoIndividualHistoricalWork(): void
    {
        $f = $this->fixture();
        $s = $f->r->sis;
        $this->work($f, 0);
        $records = $this->recordedService($f);
        $s->access->staff = false;
        $s->access->grants = ["sis:student:read"];
        self::assertFalse($records->listing($f->student, $f->assignment, "staff")["can_record"]);
        try {
            $records->review($f->student, $f->assignment, "Fictional review.");
            self::fail("Student readers gained recording authority.");
        } catch (AccessDeniedException) {
            self::assertSame([], $s->sql->rows("sis_degree_progress_records"));
        }
        $s->access->grants[] = "sis:degree-audit:record";
        $review = $records->review($f->student, $f->assignment, "Fictional confidential reason.");
        $records->confirm(
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        );
        $staff = $s->access->actor;
        $s->access->actor = $s->admissions->person(
            $s->admissions->student($f->student)->personId,
        )->ownerUserId;
        $s->access->grants = [];
        $shown = $records->show(
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            "owner",
        );
        self::assertFalse($records->listing($f->student, $f->assignment, "owner")["can_record"]);
        $json = json_encode($shown, JSON_THROW_ON_ERROR);
        foreach (
            [
                "Fictional confidential reason",
                "source_references",
                "course_review",
                "record_index",
                "requirements_version_id",
                "inputs",
                "placements",
            ] as $private
        ) {
            self::assertStringNotContainsString($private, $json);
        }
        $s->access->actor = $staff;
        $s->access->staff = true;
        try {
            $records->show(
                $f->student,
                $f->assignment,
                new EntityId($review["operation_id"]),
                "owner",
            );
            self::fail("A staff role bypassed the owner-only route.");
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->sql->update(
            "sis_degree_progress_records",
            ["source_hash" => str_repeat("0", 64)],
            ["id" => $review["operation_id"]],
        );
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $records->show($f->student, $f->assignment, new EntityId($review["operation_id"]), "staff");
    }

    public function testRecordingRejectsIncompleteSourcesAndAStaleUnacceptedReview(): void
    {
        $f = $this->fixture(typed: true, missingSelection: true);
        $records = $this->recordedService($f);
        try {
            $records->review($f->student, $f->assignment, "Fictional unselected component.");
            self::fail("An incomplete curriculum was recorded.");
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertSame([], $f->r->sis->sql->rows("sis_degree_progress_records"));
        }
        $f = $this->fixture();
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional stale review.");
        $this->work($f, 0);
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $records->confirm(
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        );
    }

    public static function invalidRecordedSnapshots(): array
    {
        return [
            ["extra"],
            ["size"],
            ["context"],
            ["count"],
            ["duplicate"],
            ["component"],
            ["references"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("invalidRecordedSnapshots")]
    public function testRecordedSnapshotsRejectUnboundedOrInconsistentCapturedBasis(
        string $failure,
    ): void {
        $f = $this->fixture();
        $this->work($f, 0);
        $basis = $this->service($f)->capture($f->student, $f->assignment, new HistoryReadBudget());
        $basis["as_of_date"] = "2026-08-10";
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis);
        self::assertSame(
            $snapshot->fingerprint(),
            new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
                array_reverse($basis, true),
            )->fingerprint(),
        );
        self::assertStringNotContainsString(
            "source_references",
            json_encode($snapshot, JSON_THROW_ON_ERROR),
        );
        if ($failure === "extra") {
            $basis["extra"] = true;
        } elseif ($failure === "size") {
            $basis["inputs"][0]["course_title"] = str_repeat("x", 262145);
        } elseif ($failure === "context") {
            $basis["context_hash"] = "invalid";
        } elseif ($failure === "count") {
            $basis["result"]["current_record_count"] = 2;
        } elseif ($failure === "duplicate") {
            $basis["inputs"][] = $basis["inputs"][0];
            $basis["result"]["current_record_count"] = 2;
        } elseif ($failure === "component") {
            $basis["components"][0]["requirements"]["version_id"] = EntityId::generate()->value;
        } else {
            $basis["source_references"] = array_fill(0, 2001, []);
        }
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($basis);
    }

    public function testRecordedReadRechecksTheActorAfterRequiredAccessAudit(): void
    {
        $f = $this->fixture();
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional recorded review.");
        $id = new EntityId($review["operation_id"]);
        $records->confirm(
            $f->student,
            $f->assignment,
            $id,
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        );
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method("record")->willReturnCallback(function () use ($f): void {
            $f->r->sis->access->actor = $f->r->sis->user();
        });
        $this->expectException(AccessDeniedException::class);
        $this->recordedService($f, $audit)->show($f->student, $f->assignment, $id, "staff");
    }

    public function testRecordedProgressReadRefusesEvidenceDamagedDuringTheRequiredAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $f = $this->fixture(fixture: $workflow->sis);
            $s = $f->r->sis;
            $service = $this->recordedService($f);
            $review = $service->review($f->student, $f->assignment, 'Fictional progress review.');
            $id = new EntityId($review['operation_id']);
            $service->confirm(
                $f->student,
                $f->assignment,
                $id,
                $review['revision'],
                $review['reason'],
                $review['review_token'],
            );
            $expected = $service->show($f->student, $f->assignment, $id, 'staff');
            $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
            $audit->expects(self::once())->method('record')->with($s->access->actor, 'degree.progress_record_read', $id)
                ->willReturnCallback(static function () use ($s, $id): void {
                    $s->sql->update(
                        'sis_history_operations',
                        ['sealed_receipt' => 'fictional invalid degree progress receipt'],
                        ['id' => $id->value]
                    );
                });
            try {
                $this->recordedService($f, $audit)->show($f->student, $f->assignment, $id, 'staff');
                self::fail('Returned an academic observation after its receipt was damaged.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertSame($expected, $service->show($f->student, $f->assignment, $id, 'staff'));
            }
        } finally {
            $workflow->close();
        }
    }

    public function testRecordedReviewRetainsTheInstitutionDateAcrossUtcMidnight(): void
    {
        $f = $this->fixture();
        $f->r->sis->clock->time = new \DateTimeImmutable(
            "2026-08-10 23:55:00",
            new \DateTimeZone("America/Los_Angeles"),
        );
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional late local review.");
        $id = new EntityId($review["operation_id"]);
        $records->confirm(
            $f->student,
            $f->assignment,
            $id,
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        );
        $shown = $records->show($f->student, $f->assignment, $id, "staff");
        self::assertSame("2026-08-10", $shown["summary"]["as_of_date"]);
        self::assertSame("2026-08-11 06:55:00", $f->r->sis->sql->rows("sis_degree_progress_records")[0]["recorded_at"]);
    }

    public function testPursuitCompletionBoundaryUsesOneRetainedStartAcrossComponentsAndOwnerViews(): void
    {
        $f = $this->fixture('multiple_components', sinceStart: true);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $before = $this->snapshot($f);
        $unknown = $this->preview($f);
        self::assertSame('needs_review', $unknown['status']);
        self::assertArrayNotHasKey('outcome', $unknown);
        self::assertSame($before, $this->snapshot($f));
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            '2026-01-31',
            1,
            'Fictional actual completion at the retained start.'
        );
        $dates->commit($f->student, $section->id, $review['review_token']);
        $before = $this->snapshot($f);
        $current = $this->preview($f);
        self::assertSame('feasible', $current['outcome']);
        foreach ($current['components'] as $component) {
            $group = $component['progress']['allocation']['groups'][0];
            self::assertTrue($group['work_eligibility']['completed_since_pursuit_start']);
            self::assertSame(
                ['pursuit_started_on' => '2026-01-31', 'earliest_completion_on' => '2026-01-31'],
                $group['work_eligibility_context']
            );
        }
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($current)->describe();
        $group = $owner['components'][0]['progress']['allocation']['groups'][0];
        self::assertTrue($group['work_eligibility']['completed_since_pursuit_start']);
        self::assertSame('2026-01-31', $group['work_eligibility_context']['earliest_completion_on']);
        self::assertSame($before, $this->snapshot($f));
        $row = $f->r->groups->view($f->r->group);
        $later = $row['definition'];
        $later['work_eligibility']['completed_since_pursuit_start'] = false;
        $f->r->groups->save($f->r->group, $row['revision'], new CourseGroupDefinitionV2($later));
        $f->r->publishGroup();
        self::assertSame($current, $this->preview($f));
        $tampered = $current;
        $tampered['components'][0]['progress']['allocation']['groups'][0]
        ['work_eligibility_context']['earliest_completion_on'] = '2026-01-30';
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new \Domain\Portal\ValueObject\StudentDegreeProgress($tampered);
    }

    public function testRecordedPursuitCompletionReproducesAfterAnActualCompletionCorrection(): void
    {
        $f = $this->fixture('multiple_components', sinceStart: true);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            '2026-01-31',
            1,
            'Fictional completion at pursuit start.'
        );
        $dates->commit($f->student, $section->id, $review['review_token']);
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, 'Fictional pursuit completion observation.');
        $args = [$f->student, $f->assignment, new EntityId($review['operation_id']), $review['revision'],
            $review['reason'], $review['review_token']];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], 'staff');
        self::assertTrue($original['summary']['components'][0]['groups'][0]
            ['work_eligibility']['completed_since_pursuit_start']);
        $events = iterator_to_array(\EventStoreFixture::framework($s->connection->queryBuilder())
            ->getAggregateHistoryFor(new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($args[2]->value)));
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($events[0]->payload()['snapshot']);
        $change = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            '2026-01-30',
            2,
            'Fictional correction before pursuit start.'
        );
        $dates->commit($f->student, $section->id, $change['review_token']);
        $before = $this->snapshot($f);
        $fresh = $this->preview($f);
        self::assertSame('infeasible', $fresh['outcome']);
        self::assertSame(4000, $fresh['components'][0]['progress']['gpa']['overall']['milli']);
        self::assertSame(3000, array_column(
            $fresh['components'][0]['progress']['minimums'],
            'actual_minimum_milli',
            'key'
        )['min_credits_milli']);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        self::assertSame($before, $this->snapshot($f));
        $s->clock->time = $s->clock->time->modify('+1 year');
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], 'staff'));
    }

    public function testPursuitCompletionReviewRejectsChangedSourcesEvenWhenPlacementStillSucceeds(): void
    {
        $f = $this->fixture('multiple_components', sinceStart: true);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            '2026-01-31',
            1,
            'Fictional completion at pursuit start.'
        );
        $dates->commit($f->student, $section->id, $review['review_token']);
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, 'Fictional observation before a source correction.');
        $change = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            '2026-02-01',
            2,
            'Fictional later actual completion.'
        );
        $dates->commit($f->student, $section->id, $change['review_token']);
        self::assertSame('feasible', $this->preview($f)['outcome']);
        $before = $this->snapshot($f);
        try {
            $records->confirm(
                $f->student,
                $f->assignment,
                new EntityId($review['operation_id']),
                $review['revision'],
                $review['reason'],
                $review['review_token']
            );
            self::fail('An earlier pursuit completion review accepted changed sources.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
            self::assertSame([], $s->sql->rows('sis_degree_progress_records'));
        }
    }
    public function testRecencyUsesOneRetainedPursuitStartAcrossDegreeAndSelectedComponents(): void
    {
        $f = $this->fixture("multiple_components", recencyMonths: 12);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2025-01-31",
            1,
            "Fictional actual completion.",
        );
        $dates->commit($f->student, $section->id, $review["review_token"]);
        $before = $s->sql->rows("sis_history_events");
        $result = $this->preview($f);
        self::assertSame("feasible", $result["outcome"]);
        foreach ($result["components"] as $component) {
            $context = $component["progress"]["allocation"]["groups"][0]["work_eligibility_context"];
            self::assertSame("2026-01-31", $context["pursuit_started_on"]);
            self::assertSame("2025-01-31", $context["earliest_completion_on"]);
        }
        $selected = new EntityId($f->choices["DATA"]["id"]);
        $single = $this->service($f)->specialization($f->student, $f->assignment, $selected);
        self::assertSame("feasible", $single["allocation"]["outcome"]);
        self::assertSame(
            "2025-01-31",
            $single["allocation"]["groups"][0]["work_eligibility_context"][
                "earliest_completion_on"
            ],
        );
        self::assertSame($before, $s->sql->rows("sis_history_events"));
        $owner = new \Domain\Portal\ValueObject\StudentDegreeProgress($result)->describe();
        self::assertSame(
            "2025-01-31",
            $owner["components"][0]["progress"]["allocation"]["groups"][0][
                "work_eligibility_context"
            ]["earliest_completion_on"],
        );
        $row = $f->r->groups->view($f->r->group);
        $later = $row["definition"];
        $later["work_eligibility"]["max_age_months_at_pursuit_start"] = 24;
        $f->r->groups->save($f->r->group, $row["revision"], new CourseGroupDefinitionV2($later));
        $f->r->publishGroup();
        self::assertSame($result, $this->preview($f));
    }
    public function testRecordedRecencyContextReproducesAfterARealCompletionCorrection(): void
    {
        $f = $this->fixture("multiple_components", recencyMonths: 12);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $dates = $s->academicDates();
        $review = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2025-01-31",
            1,
            "Fictional actual completion.",
        );
        $dates->commit($f->student, $section->id, $review["review_token"]);
        $records = $this->recordedService($f);
        $review = $records->review(
            $f->student,
            $f->assignment,
            "Fictional retained recency observation.",
        );
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        self::assertSame(
            "2025-01-31",
            $original["summary"]["components"][0]["groups"][0]["work_eligibility_context"][
                "earliest_completion_on"
            ],
        );
        $stream = \EventStoreFixture::framework(
            $s->connection->queryBuilder(),
        )->getAggregateHistoryFor(
            new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
        );
        $event = iterator_to_array($stream)[0];
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $event->payload()["snapshot"],
        );
        $change = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2025-01-30",
            2,
            "Fictional reasoned correction.",
        );
        $dates->commit($f->student, $section->id, $change["review_token"]);
        self::assertSame("infeasible", $this->preview($f)["outcome"]);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        $s->clock->time = $s->clock->time->modify("+1 year");
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
    }
    public function testRecordedSendingInstitutionRuleReproducesWithRetainedAwardEvidence(): void
    {
        require_once dirname(__DIR__) . "/Support/TransferAwardFixture.php";
        $f = $this->fixture("multiple_components", transferSource: true);
        $s = $f->r->sis;
        $course = $f->r->groupDefinition["courses"][0];
        $t = new TransferAwardFixture(
            $s,
            $f->r->catalog->fixture->cipher,
            $f->student,
            course: new EntityId($course["course_id"]),
            courseVersion: new EntityId($course["version_id"]),
        );
        $result = $this->preview($f);
        self::assertSame(
            "infeasible",
            $result["components"][0]["progress"]["allocation"]["outcome"],
        );
        self::assertSame(
            3000,
            array_column(
                $result["components"][0]["progress"]["minimums"],
                "actual_minimum_milli",
                "key",
            )["min_credits_milli"],
        );
        $records = $this->recordedService($f);
        $review = $records->review(
            $f->student,
            $f->assignment,
            "Fictional retained source restriction.",
        );
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        $group = $original["summary"]["components"][0]["groups"][0];
        $policy = $group["work_eligibility"]["transfer_institutions"];
        self::assertSame([["code" => "ALLOW", "name" => "Fictional permitted college"]], $policy);
        $events = iterator_to_array(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
            ),
        );
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $events[0]->payload()["snapshot"],
        );
        $s->sql->update(
            "sis_external_institutions",
            ["name" => "Renamed today"],
            ["id" => $t->equivalency->externalInstitutionId->value],
        );
        $s->clock->time = $s->clock->time->modify("+1 year");
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
    }

    public function testReviewDateExpirationFreezesOneDateForAllComponentsAndRecordedReplay(): void
    {
        $f = $this->fixture("multiple_components", evaluationMonths: 12);
        $s = $f->r->sis;
        [$section, $enrollment] = $this->work($f, 0);
        $dates = $s->academicDates();
        $proof = $dates->review(
            $f->student,
            $section->id,
            $enrollment,
            "2025-08-10",
            1,
            "Fictional actual completion.",
        );
        $dates->commit($f->student, $section->id, $proof["review_token"]);
        $before = $this->snapshot($f);
        $current = $this->preview($f);
        self::assertSame("feasible", $current["outcome"]);
        foreach ($current["components"] as $component) {
            self::assertSame(
                ["evaluated_on" => "2026-08-10", "earliest_completion_on" => "2025-08-10"],
                $component["progress"]["allocation"]["groups"][0]["work_evaluation_context"],
            );
        }
        self::assertSame($before, $this->snapshot($f));
        $records = $this->recordedService($f);
        $review = $records->review(
            $f->student,
            $f->assignment,
            "Fictional dated expiration review.",
        );
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        $events = iterator_to_array(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
            ),
        );
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $events[0]->payload()["snapshot"],
        );
        $s->clock->time = $s->clock->time->modify("+1 day");
        $fresh = $this->preview($f);
        self::assertSame("infeasible", $fresh["outcome"]);
        self::assertSame(
            "2025-08-11",
            $fresh["components"][0]["progress"]["allocation"]["groups"][0][
                "work_evaluation_context"
            ]["earliest_completion_on"],
        );
        self::assertSame(
            array_column(
                $current["components"][0]["progress"]["minimums"],
                "actual_minimum_milli",
                "key",
            ),
            array_column(
                $fresh["components"][0]["progress"]["minimums"],
                "actual_minimum_milli",
                "key",
            ),
        );
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
        $bad = $snapshot->data;
        $bad["components"][0]["effective"]["evaluated_on"] = "2026-08-11";
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($bad);
    }

    public function testRetainedCardOriginRejectsTransferWithoutChangingAwardedCreditOrRecordedReview(): void
    {
        require_once dirname(__DIR__) . "/Support/TransferAwardFixture.php";
        $f = $this->fixture("multiple_components", cardOrigin: "institutional");
        $s = $f->r->sis;
        $course = $f->r->groupDefinition["courses"][0];
        $t = new TransferAwardFixture(
            $s,
            $f->r->catalog->fixture->cipher,
            $f->student,
            course: new EntityId($course["course_id"]),
            courseVersion: new EntityId($course["version_id"]),
        );
        $result = $this->preview($f);
        self::assertSame("infeasible", $result["outcome"]);
        self::assertSame(
            3000,
            array_column(
                $result["components"][0]["progress"]["minimums"],
                "actual_minimum_milli",
                "key",
            )["min_credits_milli"],
        );
        $records = $this->recordedService($f);
        $review = $records->review(
            $f->student,
            $f->assignment,
            "Fictional retained card-origin review.",
        );
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        self::assertSame(
            [["requirement" => 1, "credit_origin" => "institutional"]],
            $original["summary"]["components"][0]["groups"][0]["requirement_origins"],
        );
        $events = iterator_to_array(
            \EventStoreFixture::framework($s->connection->queryBuilder())->getAggregateHistoryFor(
                new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
            ),
        );
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $events[0]->payload()["snapshot"],
        );
        $this->work($f, 0);
        self::assertSame("feasible", $this->preview($f)["outcome"]);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
        self::assertSame(
            "A",
            $s->sql->one("sis_academic_credits", ["id" => $t->credit->value])["status"],
        );
    }

    public function testRecordedCardGradeFloorReproducesAfterAnAttributedGradeCorrection(): void
    {
        $f = $this->fixture("multiple_components", cardGrade: 3500);
        $s = $f->r->sis;
        [$section, $enrollment, $grades] = $this->work($f, 0, "B");
        self::assertSame("infeasible", $this->preview($f)["outcome"]);
        $records = $this->recordedService($f);
        $review = $records->review($f->student, $f->assignment, "Fictional per-card grade review.");
        $args = [
            $f->student,
            $f->assignment,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["reason"],
            $review["review_token"],
        ];
        $receipt = $records->confirm(...$args);
        $original = $records->show($f->student, $f->assignment, $args[2], "staff");
        self::assertSame(
            [["requirement" => 1, "minimum_points_milli" => 3500]],
            $original["summary"]["components"][0]["groups"][0]["requirement_grade_floors"],
        );
        $stream = \EventStoreFixture::framework(
            $s->connection->queryBuilder(),
        )->getAggregateHistoryFor(
            new \Domain\DegreeAudit\ValueObject\DegreeProgressRecordId($review["operation_id"]),
        );
        $event = iterator_to_array($stream)[0];
        $snapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot(
            $event->payload()["snapshot"],
        );
        self::assertSame('candidate_relevance', $snapshot->data['saved_rule_evidence']);
        $earlierBasis = $snapshot->data;
        unset($earlierBasis['saved_rule_evidence']);
        $earlierSnapshot = new \Domain\DegreeAudit\ValueObject\DegreeProgressSnapshot($earlierBasis);
        self::assertSame($snapshot->summary(), $earlierSnapshot->summary());
        self::assertTrue($this->service($f)->verifySnapshot($earlierSnapshot));
        $correction = $s
            ->academicCredits()
            ->review(
                $f->student,
                $section->id,
                $enrollment,
                new EntityId($grades["A"]),
                1,
                reason: "Fictional reasoned grade correction.",
            );
        $s->academicCredits()->commit($f->student, $section->id, $correction["review_token"]);
        self::assertSame("feasible", $this->preview($f)["outcome"]);
        self::assertTrue($this->service($f)->verifySnapshot($snapshot));
        $s->clock->time = $s->clock->time->modify("+1 year");
        self::assertSame($receipt, $records->confirm(...$args));
        self::assertSame($original, $records->show($f->student, $f->assignment, $args[2], "staff"));
    }
    public function testStaffCombinedAndSpecializationPdfsMatchTheirScreensAndRecordNoHistory(): void
    {
        $f = $this->fixture("multiple_components");
        $this->work($f, 0);
        $s = $f->r->sis;
        $captured = [];
        $renderer = new class ($captured) implements \Domain\DegreeAudit\Service\DegreeAuditDocumentRenderer {
            public function __construct(private array &$captured)
            {
            }
            public function html(array $document): string
            {
                return new \Infrastructure\Documents\DegreeAuditPdfRenderer()->html($document);
            }
            public function pdf(array $document): string
            {
                $this->captured[] = $document;
                return new \Infrastructure\Documents\DegreeAuditPdfRenderer()->pdf($document);
            }
        };
        $documents = new \Domain\DegreeAudit\Service\DegreeAuditDocuments(
            $s->admissions,
            new \Domain\Transcript\ValueObject\TranscriptIssuer('Fictional College'),
            $renderer,
            $s->clock,
        );
        $id = new EntityId($f->choices["DATA"]["id"]);
        $journal = static fn(): array => [
            $s->sql->rows('sis_history_events'),
            $s->sql->rows('sis_history_streams'),
            $s->sql->rows('sis_history_operations'),
        ];
        $before = $journal();

        $combined = new \Application\Http\Controller\SisAcademicWorkController($this->bus(
            new \Domain\DegreeAudit\Query\CombinedDegreeProgressDocumentQueryHandler($this->service($f), $documents),
        ));
        $response = $combined->combinedDocument($f->student->value, $f->assignment->value);
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(
            'attachment; filename="unofficial-combined-degree-audit.pdf"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertStringStartsWith('%PDF', (string) $response->getBody());
        $document = $captured[0];
        self::assertSame('combined', $document['scope']);
        self::assertFalse($document['test']);
        $screen = new \Domain\DegreeAudit\Query\CombinedDegreeProgressQueryHandler($this->service($f))
            ->handle(new \Domain\DegreeAudit\Query\CombinedDegreeProgressQuery($f->student, $f->assignment));
        self::assertCount(2, $document['reports']);
        foreach ($screen['components'] as $index => $component) {
            $report = $document['reports'][$index];
            unset($report['label']);
            self::assertSame($component['progress']['report'], $report);
        }
        self::assertSame('Degree', $document['reports'][0]['label']);
        self::assertStringContainsString('DATA · Fictional DATA', $document['reports'][1]['label']);
        self::assertSame(array_column($document['reports'], 'label'), array_column($document['summary'], 'label'));
        foreach ($document['summary'] as $row) {
            self::assertContains($row['status'], ['completed', 'in_progress', 'not_started', 'review']);
        }
        $html = $renderer->html($document);
        self::assertStringContainsString('Combined degree audit', $html);
        self::assertStringContainsString('Summary by component', $html);
        self::assertStringContainsString('class="component"', $html);
        self::assertStringContainsString('Fictional DATA', $html);
        self::assertStringContainsString('Unofficial', $html);

        $handler = new \Domain\DegreeAudit\Query\SpecializationProgressDocumentQueryHandler($this->service($f), $documents);
        $specialization = new \Application\Http\Controller\SisStudentSpecializationController(
            new class implements \Codefy\CommandBus\CommandBus {
                public function execute(\Codefy\CommandBus\Command $command): mixed
                {
                    throw new \LogicException('A progress document dispatches no command.');
                }
            },
            $this->bus($handler),
        );
        $response = $specialization->progressDocument($f->student->value, $f->assignment->value, $id->value);
        self::assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(
            'attachment; filename="unofficial-specialization-audit.pdf"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertStringStartsWith('%PDF', (string) $response->getBody());
        $document = $captured[1];
        self::assertSame('specialization', $document['scope']);
        self::assertSame('BSCS · Computer Science', $document['program']);
        self::assertSame([], $document['summary']);
        self::assertCount(1, $document['reports']);
        self::assertStringContainsString('DATA · Fictional DATA', $document['reports'][0]['label']);
        $screen = new \Domain\DegreeAudit\Query\SpecializationProgressQueryHandler($this->service($f))
            ->handle(new \Domain\DegreeAudit\Query\SpecializationProgressQuery($f->student, $f->assignment, $id));
        $report = $document['reports'][0];
        unset($report['label']);
        self::assertSame($screen['report'], $report);
        $html = $renderer->html($document);
        self::assertStringContainsString('Specialization audit', $html);
        self::assertStringContainsString('Parent program', $html);
        self::assertStringNotContainsString('Summary by component', $html);
        self::assertSame($before, $journal());

        $owner = $s->admissions->person($s->admissions->student($f->student)->personId)->ownerUserId;
        self::assertNotNull($owner);
        $s->access->staff = false;
        $s->access->actor = $owner;
        foreach (
            [
                fn() => $combined->combinedDocument($f->student->value, $f->assignment->value),
                fn() => $handler->handle(new \Domain\DegreeAudit\Query\SpecializationProgressDocumentQuery(
                    $f->student,
                    $f->assignment,
                    $id,
                )),
            ] as $read
        ) {
            try {
                $read();
                self::fail('A student must not download a staff progress document.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        self::assertCount(2, $captured);
    }

    public function testOwnerCombinedPdfSummarizesEachComponentFromTheSameOwnerRead(): void
    {
        $f = $this->fixture("multiple_components");
        $this->work($f, 0);
        $s = $f->r->sis;
        $owner = $s->admissions->person($s->admissions->student($f->student)->personId)->ownerUserId;
        self::assertNotNull($owner);
        $s->access->staff = false;
        $s->access->actor = $owner;
        $portal = new \Domain\Portal\Service\StudentProgressService(
            new \Infrastructure\Persistence\Repository\SqlCampusRepository(
                $s->sql,
                $s->clock,
                new \Infrastructure\Portal\SymfonyContentMarkup(),
            ),
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            $this->service($f),
            $s->access,
        );
        $captured = [];
        $renderer = new class ($captured) implements \Domain\DegreeAudit\Service\DegreeAuditDocumentRenderer {
            public function __construct(private array &$captured)
            {
            }
            public function html(array $document): string
            {
                return new \Infrastructure\Documents\DegreeAuditPdfRenderer()->html($document);
            }
            public function pdf(array $document): string
            {
                $this->captured[] = $document;
                return '%PDF-fictional';
            }
        };
        $documents = new \Domain\DegreeAudit\Service\DegreeAuditDocuments(
            $s->admissions,
            new \Domain\Transcript\ValueObject\TranscriptIssuer('Fictional College'),
            $renderer,
            $s->clock,
        );
        new \Domain\Portal\Query\StudentDegreeAuditDocumentQueryHandler($portal, $documents)
            ->handle(new \Domain\Portal\Query\StudentDegreeAuditDocumentQuery($f->student, $f->assignment));
        $document = $captured[0];
        self::assertNull($document['scope']);
        self::assertCount(2, $document['summary']);
        self::assertSame(array_column($document['reports'], 'label'), array_column($document['summary'], 'label'));
        $html = $renderer->html($document);
        self::assertStringContainsString('Summary by component', $html);
        self::assertStringNotContainsString($f->assignment->value, $html);
    }

    private function bus(\Codefy\QueryBus\QueryHandler $handler): \Codefy\QueryBus\QueryBus
    {
        return new class ($handler) implements \Codefy\QueryBus\QueryBus {
            public function __construct(private \Codefy\QueryBus\QueryHandler $handler)
            {
            }

            public function execute(\Codefy\QueryBus\Query $query): mixed
            {
                return $this->handler->handle($query);
            }
        };
    }
}
