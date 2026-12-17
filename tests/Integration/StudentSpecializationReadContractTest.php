<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use ReusableGroupFixture;
use StudentSpecializationFixture;
use StudentSpecializationRequirementsFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class StudentSpecializationReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentSpecializationFixture.php';
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
    }

    public function testBoundReadReviewAndReceiptPreserveTheOriginalResultAfterRemoval(): void
    {
        $f = new StudentSpecializationFixture();
        $before = $f->sis->sql->rows('sis_history_events', [], 100);
        $view = $f->service->view($f->student, $f->assignment);
        self::assertSame($f->student->value, $view['student_id']);
        self::assertSame($f->assignment->value, $view['assignment_id']);
        self::assertSame($f->sis->admissions->student($f->student)->personId->value, $view['person_id']);
        self::assertSame(0, $view['version']);
        $review = $f->review([$f->choices[0]['id']]);
        self::assertSame($view['student_id'], $review['student_id']);
        self::assertSame($view['person_id'], $review['person_id']);
        self::assertSame($view['assignment_id'], $review['assignment_id']);
        self::assertSame($view['revision'], $review['revision']);
        self::assertSame($before, $f->sis->sql->rows('sis_history_events', [], 100));
        $receipt = $f->service->commit($f->student, $f->assignment, $review['review_token']);
        self::assertSame($review['operation_id'], $receipt['operation_id']);
        self::assertSame($view['student_id'], $receipt['student_id']);
        self::assertSame($view['person_id'], $receipt['person_id']);
        self::assertSame($view['assignment_id'], $receipt['assignment_id']);
        self::assertSame(1, $receipt['first_version']);
        self::assertSame(1, $receipt['last_version']);
        $f->select([]);
        $later = $f->sis->sql->rows('sis_history_events', [], 100);
        self::assertSame($receipt, $f->service->commit($f->student, $f->assignment, $review['review_token']));
        self::assertSame([], $f->service->view($f->student, $f->assignment)['selection']['specializations']);
        self::assertSame($later, $f->sis->sql->rows('sis_history_events', [], 100));
    }

    public function testFrozenHistoryRowsRetainTheirCutoffWhileCurrentVersionAdvances(): void
    {
        $f = new StudentSpecializationFixture();
        for ($n = 0; $n < 12; $n++) {
            $f->select($n % 2 ? [] : [$f->choices[0]['id']]);
        }
        $page = $f->service->history($f->student, $f->assignment);
        self::assertCount(10, $page['items']);
        self::assertSame(12, $page['through_version']);
        self::assertNotNull($page['next_cursor']);
        $f->select([$f->choices[1]['id']]);
        $later = $f->sis->sql->rows('sis_history_events', [], 100);
        $next = $f->service->history($f->student, $f->assignment, $page['next_cursor']);
        self::assertCount(2, $next['items']);
        self::assertSame(13, $next['version']);
        self::assertSame(12, $next['through_version']);
        self::assertSame([11, 12], array_column($next['items'], 'version'));
        self::assertSame(13, $f->service->history($f->student, $f->assignment)['through_version']);
        foreach (['student_id', 'person_id', 'assignment_id'] as $key) {
            self::assertSame($page[$key], $next[$key]);
        }
        self::assertSame($later, $f->sis->sql->rows('sis_history_events', [], 100));
    }

    public function testRequirementsAndChoiceFactsShareTheBoundCuratedTimeline(): void
    {
        $f = new StudentSpecializationRequirementsFixture();
        $f->assign();
        $before = $f->r->sis->sql->rows('sis_history_events', [], 100);
        $page = $f->service->history($f->student, $f->assignment);
        self::assertSame($f->student->value, $page['student_id']);
        self::assertSame($f->assignment->value, $page['assignment_id']);
        self::assertSame(2, $page['version']);
        self::assertSame(['choices', 'requirements'], array_column($page['items'], 'kind'));
        self::assertStringNotContainsString('protected assignment reason', json_encode($page, JSON_THROW_ON_ERROR));
        self::assertSame($before, $f->r->sis->sql->rows('sis_history_events', [], 100));
    }

    public function testSpecializationAndRequirementsProofsRemainExactAfterAudit(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifyAuditedDecisions(new StudentSpecializationRequirementsFixture(
                new ReusableGroupFixture($workflow->sis),
                selectInitial: false,
            ));
        } finally {
            $workflow->close();
        }
    }

    private function verifyAuditedDecisions(StudentSpecializationRequirementsFixture $f): void
    {
        $student = $f->student;
        $pursuit = $f->assignment;
        $choice = new EntityId($f->choices['DATA']['id']);
        $originalView = $f->service->view($student, $pursuit);
        $selection = $f->service->review(
            $student,
            $pursuit,
            $originalView['revision'],
            [$choice->value],
            'Fictional specialization selection.'
        );
        $reference = new EntityId($selection['operation_id']);
        $audit = $this->damageReceipt($f, $reference, 'student.specializations_selected');
        try {
            $f->service($audit)->commit($student, $pursuit, $selection['review_token']);
            self::fail('A damaged specialization selection was accepted.');
        } catch (CorruptHistoryException) {
            self::assertSame($originalView, $f->service->view($student, $pursuit));
            self::assertNull($f->service->receipt($student, $pursuit, $reference));
        }
        $f->service->commit($student, $pursuit, $selection['review_token']);
        $review = $f->review();
        $reference = new EntityId($review['operation_id']);
        $audit = $this->damageReceipt($f, $reference, 'student.specialization_requirements_assigned');
        try {
            $f->service($audit)->assignRequirements($student, $pursuit, $choice, $review['review_token']);
            self::fail('A damaged specialization requirements assignment was accepted.');
        } catch (CorruptHistoryException) {
            self::assertSame(1, $f->service->view($student, $pursuit)['version']);
            self::assertNull($f->service->receipt($student, $pursuit, $reference));
        }
        $accepted = $f->service->assignRequirements($student, $pursuit, $choice, $review['review_token']);
        $f->select([]);
        $audit = $this->damageReceipt($f, $reference, 'student.specialization_receipt');
        try {
            $f->service($audit)->receipt($student, $pursuit, $reference);
            self::fail('A damaged original requirements receipt was displayed.');
        } catch (CorruptHistoryException) {
            $saved = $f->service->receipt($student, $pursuit, $reference);
            self::assertSame($accepted['event_ids'], $saved['event_ids']);
            self::assertSame($choice->value, $saved['specialization_id']);
            self::assertSame([], $f->service->view($student, $pursuit)['selection']['specializations']);
        }
    }

    private function damageReceipt(
        StudentSpecializationRequirementsFixture $f,
        EntityId $reference,
        string $action,
    ): AuditTrail {
        $sis = $f->r->sis;
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with($sis->access->actor, $action, $f->assignment)
            ->willReturnCallback(static function () use ($sis, $reference): void {
                $sis->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid specialization receipt'],
                    ['id' => $reference->value]
                );
            });
        return $audit;
    }
}
