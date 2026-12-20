<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StudentRequirementsFixture;

final class StudentRequirementsConfirmationTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRequirementsFixture.php';
    }

    public static function refusedTimes(): array
    {
        return [['+20 minutes'], ['+21 minutes'], ['-1 second']];
    }

    #[DataProvider('refusedTimes')]
    public function testUnacceptedExpiredOrFutureReviewsWriteNothing(string $change): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        $before = $this->snapshot($f);
        $f->f->sis->clock->time = $f->f->sis->clock->time->modify($change);
        try {
            $f->service->assign($f->student, $f->assignment, $review['review_token']);
            self::fail('Expired review accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testBoundaryBeforeExpiryAndOriginalRetryAfterLaterDecisionAndExpiry(): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        $s = $f->f->sis;
        $before = $this->snapshot($f);
        $view = $f->service->view($f->student, $f->assignment);
        self::assertSame($before, $this->snapshot($f));
        self::assertSame($view['person_id'], $review['person_id']);
        self::assertSame($view['student_id'], $review['student_id']);
        self::assertSame($view['assignment_id'], $review['assignment_id']);
        self::assertSame(0, $review['version']);
        $s->clock->time = $s->clock->time->modify('+1199 seconds');
        $receipt = $f->service->assign($f->student, $f->assignment, $review['review_token']);
        self::assertSame($review['operation_id'], $receipt['operation_id']);
        $laterReview = $f->review('2026-02-01');
        $f->service->assign($f->student, $f->assignment, $laterReview['review_token']);
        $s->clock->time = $s->clock->time->modify('+1 day');
        $later = $this->snapshot($f);
        self::assertSame($receipt, $f->service->assign($f->student, $f->assignment, $review['review_token']));
        self::assertSame(
            '2026-02-01',
            $f->service->view($f->student, $f->assignment)['selection']['pursuit_started_on']
        );
        self::assertSame($later, $this->snapshot($f));
    }

    public function testReceiptKeepsTheOriginalAssignmentAndChecksCurrentReviewerAuthority(): void
    {
        $f = new StudentRequirementsFixture();
        $first = $f->review();
        $id = new EntityId($first['operation_id']);
        $lookup = fn () => $f->service->receipt($f->student, $f->assignment, $id);
        self::assertNull($lookup());
        $f->service->assign($f->student, $f->assignment, $first['review_token']);
        $original = $lookup();
        self::assertSame(1, $original['version']);
        ksort($first['selection']);
        self::assertSame($first['selection'], $original['selection']);
        self::assertSame($first['requirements']['version_id'], $original['requirements']['version_id']);
        self::assertArrayNotHasKey('reason', $original);
        self::assertArrayNotHasKey('actor_id', $original);
        self::assertArrayNotHasKey('review_token', $original);
        $later = $f->review('2026-02-01');
        $f->service->assign($f->student, $f->assignment, $later['review_token']);
        $sis = $f->f->sis;
        $sis->clock->time = $sis->clock->time->modify('+1 day');
        self::assertSame($original, $lookup());
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $sis->access->actor,
            'degree.assignment_receipt',
            $f->assignment,
        )->willReturnCallback(static function () use ($sis, $id): void {
            $sis->sql->update(
                'sis_history_operations',
                ['sealed_receipt' => 'fictional invalid requirement assignment receipt'],
                ['id' => $id->value],
            );
        });
        try {
            $f->service($audit)->receipt($f->student, $f->assignment, $id);
            self::fail('Lookup returned the requirement assignment after its evidence changed.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($original, $lookup());
        }
        $sis->access->actor = $sis->user();
        self::assertNull($lookup());
        $sis->access->staff = false;
        $sis->access->grants = ['sis:student:read'];
        $this->expectException(AccessDeniedException::class);
        $lookup();
    }

    public function testAssignedReadReturnsTheConfirmedReceiptAndRecordsNothing(): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        try {
            $f->service->assigned($f->student, $f->assignment, $review['review_token']);
            self::fail('An unconfirmed review was read back as assigned.');
        } catch (RecordNotFoundException) {
        }
        $receipt = $f->service->assign($f->student, $f->assignment, $review['review_token']);
        $before = $this->snapshot($f);
        self::assertSame($receipt, $f->service->assigned($f->student, $f->assignment, $review['review_token']));
        $f->service->assign($f->student, $f->assignment, $f->review('2026-02-01')['review_token']);
        $later = $this->snapshot($f);
        self::assertNotSame($before, $later);
        self::assertSame($receipt, $f->service->assigned($f->student, $f->assignment, $review['review_token']));
        self::assertSame($later, $this->snapshot($f));
        $sis = $f->f->sis;
        $sis->access->actor = $sis->user();
        try {
            $f->service->assigned($f->student, $f->assignment, $review['review_token']);
            self::fail('Another staff member read the assignment receipt.');
        } catch (AccessDeniedException) {
            self::assertSame($later, $this->snapshot($f));
        }
    }

    public static function lateChanges(): array
    {
        return [['expiry'], ['write'], ['read'], ['actor'], ['receipt']];
    }

    #[DataProvider('lateChanges')]
    public function testCompletionTimeChangesRollbackEveryWrite(string $change): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        $before = $this->snapshot($f);
        $s = $f->f->sis;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($s, $change, $review): void {
            if ($change === 'expiry') {
                $s->clock->time = $s->clock->time->modify('+20 minutes');
            } elseif ($change === 'actor') {
                $s->access->actor = $s->user();
            } elseif ($change === 'receipt') {
                $s->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid requirement assignment receipt'],
                    ['id' => $review['operation_id']],
                );
            } else {
                $s->access->staff = false;
                $s->access->grants = [$change === 'read' ? 'sis:degree-audit:assign' : 'sis:student:read'];
            }
        });
        try {
            $f->service($audit)->assign($f->student, $f->assignment, $review['review_token']);
            self::fail('Late change accepted.');
        } catch (AccessDeniedException | ConcurrentModificationException | \Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testUnacceptedProofWithoutExpiryIsRefusedAndEarlierAcceptedReceiptIsPreserved(): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        $cipher = $f->f->catalog->fixture->cipher;
        $payload = json_decode($cipher->open($review['review_token']), true, flags: JSON_THROW_ON_ERROR);
        unset($payload['confirmation_proof']);
        $earlier = $cipher->seal(json_encode($payload, JSON_THROW_ON_ERROR));
        $before = $this->snapshot($f);
        try {
            $f->service->assign($f->student, $f->assignment, $earlier);
            self::fail('Unbounded earlier review accepted.');
        } catch (ValidationException) {
            self::assertSame($before, $this->snapshot($f));
        }
        $accepted = $f->service->assign($f->student, $f->assignment, $review['review_token']);
        $before = $this->snapshot($f);
        self::assertSame($accepted, $f->service->assign($f->student, $f->assignment, $earlier));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testProofCannotBeTransplantedToAnotherReviewedDateOrReason(): void
    {
        $f = new StudentRequirementsFixture();
        $review = $f->review();
        $cipher = $f->f->catalog->fixture->cipher;
        $payload = json_decode($cipher->open($review['review_token']), true, flags: JSON_THROW_ON_ERROR);
        $payload['payload']['pursuit_started_on'] = '2026-02-01';
        $before = $this->snapshot($f);
        $this->expectException(ValidationException::class);
        try {
            $f->service->assign($f->student, $f->assignment, $cipher->seal(json_encode($payload, JSON_THROW_ON_ERROR)));
        } finally {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    private function snapshot(StudentRequirementsFixture $f): array
    {
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_student_requirements',
            'sis_audit'] as $table
        ) {
            $result[$table] = $f->f->digest($table);
        }
        return $result;
    }
}
