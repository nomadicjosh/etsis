<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\WorkflowRecoveryFixture;

final class StudentActivityReadContractTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function review(SisFixture $fixture, EntityId $id, bool $active, string $on = '2026-08-10'): array
    {
        $student = $fixture->admissions->student($id);
        $revision = hash('sha256', json_encode([
            $id->value, $student->personId->value, $student->programId->value,
            $student->entryTermId->value, $student->active,
        ], JSON_THROW_ON_ERROR));

        return $fixture->activityService()->review(
            $id,
            $active,
            $on,
            'Fictional protected activity reason.',
            $revision
        );
    }

    private function decide(SisFixture $fixture, EntityId $id, bool $active, string $on): array
    {
        return $fixture->activityService()->commit($id, $this->review($fixture, $id, $active, $on)['review_token']);
    }

    public function testPublicReviewAndReceiptStayBoundToTheOriginalStudentPersonAndOperation(): void
    {
        $f = new SisFixture();
        $student = $f->student();
        $page = $f->activityService()->history($student->id);
        self::assertSame($student->id->value, $page['student_id']);
        self::assertSame($student->personId->value, $page['person_id']);
        self::assertSame(0, $page['version']);
        $preview = $this->review($f, $student->id, false);
        self::assertSame($student->id->value, $preview['student_id']);
        self::assertSame($student->personId->value, $preview['person_id']);
        self::assertSame([], $f->sql->rows('sis_history_events'));
        $receipt = $f->activityService()->commit($student->id, $preview['review_token']);
        self::assertSame($preview['operation_id'], $receipt['operation_id']);
        self::assertSame($student->id->value, $receipt['student_id']);
        self::assertSame($student->personId->value, $receipt['person_id']);
        $this->decide($f, $student->id, true, '2026-08-10');
        $later = $f->sql->rows('sis_history_events');
        self::assertSame($receipt, $f->activityService()->commit($student->id, $preview['review_token']));
        self::assertTrue($f->admissions->student($student->id)->active);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }

    public function testActivityHistoryRefusesAuthorityLostDuringAudit(): void
    {
        $f = new SisFixture();
        $student = $f->student();
        $this->decide($f, $student->id, false, '2026-08-10');
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->access->actor, 'student.activity_history_read', $student->id)
            ->willReturnCallback(static function () use ($f): void {
                $f->access->staff = false;
                $f->access->grants = [];
            });
        $this->expectException(AccessDeniedException::class);
        $f->activityService($audit)->history($student->id);
    }

    public function testActivityReceiptRejectsProtectedEvidenceDamagedDuringAudit(): void
    {
        $f = new SisFixture();
        $student = $f->student();
        $original = $this->decide($f, $student->id, false, '2026-08-10');
        $this->decide($f, $student->id, true, '2026-08-10');
        $reference = new EntityId($original['operation_id']);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')
            ->with($f->access->actor, 'student.activity_receipt_read', $student->id)
            ->willReturnCallback(static function () use ($f, $reference): void {
                $f->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid activity receipt'],
                    ['id' => $reference->value],
                );
            });
        try {
            $f->activityService($audit)->receipt($student->id, $reference);
            self::fail('An inconsistent activity receipt was returned after the audit.');
        } catch (CorruptHistoryException) {
            self::assertSame($original, $f->activityService()->receipt($student->id, $reference));
            self::assertTrue($f->admissions->student($student->id)->active);
        }
    }

    public function testFrozenActivityPagesKeepTheirCutoffWhileMetadataDescribesCurrentActivity(): void
    {
        $f = new SisFixture();
        $student = $f->student();
        for ($index = 0; $index < 12; $index++) {
            $this->decide($f, $student->id, $index % 2 !== 0, '2026-08-10');
        }
        $page = $f->activityService()->history($student->id);
        self::assertCount(10, $page['items']);
        self::assertNotNull($page['next_cursor']);
        $oldCount = $page['version'] - 10;
        $this->decide($f, $student->id, false, '2026-08-10');
        $later = $f->sql->rows('sis_history_events');
        $continuation = $f->activityService()->history($student->id, $page['next_cursor']);
        self::assertCount($oldCount, $continuation['items']);
        self::assertFalse($continuation['active']);
        self::assertSame($page['version'] + 1, $continuation['version']);
        self::assertSame($student->id->value, $continuation['student_id']);
        self::assertSame($student->personId->value, $continuation['person_id']);
        self::assertSame($later, $f->sql->rows('sis_history_events'));
    }

    public function testStudentActivityConfirmationRollsBackOnPostAuditAuthorityProofOrExpiryChanges(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new WorkflowRecoveryFixture();
        try {
            $this->verifyActivityConfirmation($workflow->sis);
        } finally {
            $workflow->close();
        }
    }

    private function verifyActivityConfirmation(SisFixture $f): void
    {
        $student = $f->student();
        $id = $student->id;
        $review = $this->review($f, $id, false);
        $operation = new EntityId($review['operation_id']);
        $time = $f->clock->time;
        $grants = $f->access->grants;
        $events = $f->sql->rows('sis_history_events');
        $cases = [
            AccessDeniedException::class => static function () use ($f): void {
                $f->access->staff = false;
                $f->access->grants = [];
            },
            CorruptHistoryException::class => static function () use ($f, $operation): void {
                $f->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid activity receipt'],
                    ['id' => $operation->value]
                );
            },
            ConcurrentModificationException::class => static function () use ($f, $time): void {
                $f->clock->time = $time->modify('+21 minutes');
            },
        ];
        foreach ($cases as $exception => $duringAudit) {
            $audit = $this->createMock(AuditTrail::class);
            $audit->expects(self::once())->method('record')
                ->with($f->access->actor, 'student.activity_decided', $id)
                ->willReturnCallback($duringAudit);
            try {
                $f->activityService($audit)->commit($id, $review['review_token']);
                self::fail('A stale activity confirmation produced a result.');
            } catch (AccessDeniedException | CorruptHistoryException | ConcurrentModificationException $error) {
                self::assertInstanceOf($exception, $error);
            } finally {
                $f->access->staff = true;
                $f->access->grants = $grants;
                $f->clock->time = $time;
            }
            self::assertTrue($f->admissions->student($id)->active);
            self::assertSame($events, $f->sql->rows('sis_history_events'));
            self::assertNull($f->activityService()->receipt($id, $operation));
        }
        $saved = $f->activityService()->commit($id, $review['review_token']);
        $this->decide($f, $id, true, '2026-08-10');
        self::assertSame($saved, $f->activityService()->commit($id, $review['review_token']));
        self::assertTrue($f->admissions->student($id)->active);
    }
}
