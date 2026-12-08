<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\DegreeAudit\ValueObject\AuditRequirementsV3;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use StudentSpecializationRequirementsFixture;

final class StudentSpecializationRequirementReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
    }

    public function testNativeSetupPublishesReferencesWithoutStudentOutcomes(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementJourneySetup.php';
        $sis = new \SisFixture();
        $before = $sis->sql->rows('sis_student_programs', [], 100);
        $references = \Tests\Support\StudentSpecializationRequirementJourneySetup::create($sis);
        self::assertNotSame($references['specialization_requirements_1'], $references['specialization_requirements_2']);
        self::assertSame($before, $sis->sql->rows('sis_student_programs', [], 100));
    }

    public function testBoundReadsAndOriginalReceiptSurviveReplacementAndRemovalWithoutNewFacts(): void
    {
        $f = new StudentSpecializationRequirementsFixture();
        $id = new EntityId($f->choices['DATA']['id']);
        $before = $f->r->sis->sql->rows('sis_history_events', [], 100);
        $source = $f->service->assignedRequirements($f->student, $f->assignment, $id);
        $page = $f->service->requirementChoices($f->student, $f->assignment, $id);
        $review = $f->review();
        $expected = [
            'student_id' => $f->student->value,
            'person_id' => $f->r->sis->admissions->student($f->student)->personId->value,
            'assignment_id' => $f->assignment->value,
            'specialization_id' => $id->value,
        ];
        foreach ([$source, $page, $review] as $read) {
            self::assertSame($expected, array_intersect_key($read, $expected));
            self::assertSame(1, $read['version']);
            self::assertSame($source['revision'], $read['revision']);
        }
        self::assertSame($source['scope'], $page['scope']);
        self::assertSame($before, $f->r->sis->sql->rows('sis_history_events', [], 100));
        $receipt = $f->service->assignRequirements($f->student, $f->assignment, $id, $review['review_token']);
        self::assertSame($expected, array_intersect_key($receipt, $expected));
        self::assertSame($review['operation_id'], $receipt['operation_id']);
        self::assertSame(2, $receipt['first_version']);
        self::assertSame(2, $receipt['last_version']);
        $template = new EntityId($f->plans['DATA']['id']);
        $draft = $f->r->degrees->view($template);
        $definition = $draft['definition'];
        $definition['name'] = 'Fictional corrected requirements';
        $f->r->degrees->save($template, $draft['revision'], new AuditRequirementsV3($definition));
        $f->assign(version: $f->publish());
        $f->select([]);
        $later = $f->r->sis->sql->rows('sis_history_events', [], 100);
        self::assertSame(
            $receipt,
            $f->service->assignRequirements($f->student, $f->assignment, $id, $review['review_token'])
        );
        $current = $f->service->assignedRequirements($f->student, $f->assignment, $id);
        self::assertSame(4, $current['version']);
        self::assertNull($current['selection']);
        self::assertNull($current['requirements']);
        self::assertFalse($current['can_manage']);
        self::assertSame($later, $f->r->sis->sql->rows('sis_history_events', [], 100));
    }

    public function testFrozenPublicationContinuationHasFreshSubjectAndSharedDecisionVersion(): void
    {
        $f = new StudentSpecializationRequirementsFixture();
        $id = new EntityId($f->choices['DATA']['id']);
        $template = new EntityId($f->plans['DATA']['id']);
        for ($n = 2; $n <= 12; $n++) {
            $draft = $f->r->degrees->view($template);
            $definition = $draft['definition'];
            $definition['name'] = 'Fictional requirements ' . $n;
            $f->r->degrees->save($template, $draft['revision'], new AuditRequirementsV3($definition));
            $f->publish();
        }
        $first = $f->service->requirementChoices($f->student, $f->assignment, $id);
        self::assertCount(10, $first['items']);
        self::assertNotNull($first['next_cursor']);
        $f->assign();
        $before = $f->r->sis->sql->rows('sis_history_events', [], 100);
        $next = $f->service->requirementChoices($f->student, $f->assignment, $id, $first['next_cursor']);
        self::assertSame([11, 12], array_column($next['items'], 'version'));
        self::assertSame(2, $next['version']);
        self::assertNotSame($first['revision'], $next['revision']);
        foreach (['student_id', 'person_id', 'assignment_id', 'specialization_id', 'scope', 'template_id'] as $key) {
            self::assertSame($first[$key], $next[$key]);
        }
        self::assertSame($f->versions['DATA'], $next['current']['requirements_version_id']);
        self::assertSame($before, $f->r->sis->sql->rows('sis_history_events', [], 100));
    }
}
