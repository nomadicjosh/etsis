<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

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
}
