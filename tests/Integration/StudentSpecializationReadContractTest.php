<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use StudentSpecializationFixture;
use StudentSpecializationRequirementsFixture;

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
        self::assertNotNull($page['next_cursor']);
        $f->select([$f->choices[1]['id']]);
        $later = $f->sis->sql->rows('sis_history_events', [], 100);
        $next = $f->service->history($f->student, $f->assignment, $page['next_cursor']);
        self::assertCount(2, $next['items']);
        self::assertSame(13, $next['version']);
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
}
