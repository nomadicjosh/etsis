<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class TranscriptGpaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
    }

    private function scale(\SisFixture $s, int $points): array
    {
        return $s->gradeScale([['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
            'points_milli' => $points, 'passes' => true, 'counts_gpa' => true]]);
    }

    private function grade(\TranscriptFixture $t, EntityId $student, EntityId $section, string $code = 'A'): void
    {
        $enrollment = $t->sis->registration->enrollment($student, $section);
        $choices = $t->sis->academicCredits()->choices($student, $section, $enrollment->id);
        $grade = array_column($choices['items'], 'id', 'code')[$code];
        $t->campus->gradebook->finalGrade($student, $section, new EntityId($grade), 0);
    }

    private function twoPolicies(int $secondPoints): array
    {
        $t = new \TranscriptFixture();
        $s = $t->sis;
        $this->scale($s, 4000);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $first = new EntityId($s->sql->rows('sis_enrollments', ['student_id' => $student->value])[0]['section_id']);
        $this->grade($t, $student, $first);
        $this->scale($s, $secondPoints);
        $second = $s->section(20, 0)->id;
        $s->service->register($student, $second);
        $this->grade($t, $student, $second);
        return [$t, $request, $student];
    }

    public function testDifferentRetainedGradingPoliciesHaveSeparateGpasAndNoInventedCombinedValue(): void
    {
        [$t, $request] = $this->twoPolicies(5000);
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame('undetermined', $snapshot['gpa_review']['status']);
        self::assertSame([4000, 5000], array_column($snapshot['gpa_review']['groups'], 'gpa_milli'));
        self::assertSame(6000, $snapshot['totals']['completed_milli']);
    }

    public function testIdenticalRepublicationsOfOneScaleShareOneVerifiedGpa(): void
    {
        [$t, $request] = $this->twoPolicies(4000);
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertSame(4000, $snapshot['totals']['gpa_milli']);
        self::assertSame('determined', $snapshot['gpa_review']['status']);
        self::assertCount(1, $snapshot['gpa_review']['groups']);
        self::assertCount(2, $snapshot['gpa_review']['groups'][0]['publications']);
    }

    public function testUnknownGradingHistoryStaysUndeterminedWhileTheOriginalGradeRemainsVisible(): void
    {
        $t = new \TranscriptFixture();
        $request = $t->request();
        $t->postGrade($request);
        $events = $t->sis->sql->rows('sis_history_events');
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertSame('A', $snapshot['credits'][0]['grade_code']);
        self::assertSame(3000, $snapshot['totals']['completed_milli']);
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame('undetermined', $snapshot['gpa_review']['status']);
        self::assertSame(1, $snapshot['gpa_review']['unknown_records']);
        self::assertSame([], $snapshot['gpa_review']['groups']);
        self::assertSame($events, $t->sis->sql->rows('sis_history_events'));
        $html = new \Infrastructure\Documents\ProtectedTranscriptRenderer()->html(
            $snapshot + [
                'document_id' => EntityId::generate()->value,
                'issued_at' => $t->sis->clock->now()->format(DATE_ATOM),
                'preview' => false,
            ]
        );
        self::assertStringContainsString('Undetermined', $html);
        self::assertStringContainsString('Grading history not recorded', $html);
    }

    public function testUnpostedWorkHasNoGpaAndAValidZeroGpaIsNotMissing(): void
    {
        $t = new \TranscriptFixture();
        $s = $t->sis;
        $s->gradeScale([['code' => 'F', 'min_score_milli' => 0, 'max_score_milli' => 100000,
            'points_milli' => 0, 'passes' => false, 'counts_gpa' => true]]);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $section = new EntityId($s->sql->rows('sis_enrollments', ['student_id' => $student->value])[0]['section_id']);
        self::assertSame('not_applicable', $t->service()->review($request)['snapshot']['gpa_review']['status']);
        $this->grade($t, $student, $section, 'F');
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertSame('determined', $snapshot['gpa_review']['status']);
        self::assertSame(0, $snapshot['totals']['gpa_milli']);
        self::assertSame(0, $snapshot['gpa_review']['groups'][0]['gpa_milli']);
    }

    public function testPublishingAnotherCurrentPolicyCannotRecalculateEarlierPostedGpaGroups(): void
    {
        [$t, $request] = $this->twoPolicies(5000);
        $service = $t->service();
        $review = $service->review($request);
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $pdf = $service->pdf($request, $document);
        $original = $t->repository->document($document);
        $this->scale($t->sis, 6000);
        self::assertSame($review['snapshot']['gpa_review'], $service->review($request)['snapshot']['gpa_review']);
        self::assertFalse($service->view($request, $document)['academic_changed']);
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token']
        ));
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($original, $t->repository->document($document));
        self::assertStringContainsString('Grading context 1', $service->html($request, $document));
        self::assertStringContainsString('Grading context 2', $service->html($request, $document));
        self::assertStringContainsString('4.000', $service->html($request, $document));
        self::assertStringContainsString('5.000', $service->html($request, $document));
        self::assertStringNotContainsString('4.500', $service->html($request, $document));
    }

    public function testAddingLaterGradedWorkInvalidatesDeliveryAndPreservesTheOriginalDocument(): void
    {
        [$t, $request, $student] = $this->twoPolicies(5000);
        $service = $t->service();
        $review = $service->review($request);
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $pdf = $service->pdf($request, $document);
        $delivery = $service->reviewDelivery(
            $request,
            $document,
            1,
            $t->sis->clock->now(),
            'Fictional pickup evidence.'
        );
        $section = $t->sis->section(20, 0)->id;
        $t->sis->service->register($student, $section);
        $this->grade($t, $student, $section);
        self::assertTrue($service->view($request, $document)['academic_changed']);
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token']
        ));
        try {
            $service->deliver(
                $request,
                $document,
                new EntityId($delivery['operation_id']),
                1,
                $t->sis->clock->now(),
                'Fictional pickup evidence.',
                $delivery['review_token']
            );
            self::fail('A stale grading review authorized delivery.');
        } catch (ConcurrentModificationException | ValidationException) {
            self::assertSame([], $t->sis->sql->rows('sis_transcript_deliveries'));
        }
    }

    public function testGradingHistoryLimitsCannotReturnAPartialCombinedGpa(): void
    {
        [$t, , $student] = $this->twoPolicies(4000);
        $inputs = $t->sis->inputVerifier()->verify($student, new \Domain\Shared\EventSourcing\HistoryReadBudget());
        $gpa = new \Domain\Transcript\Service\TranscriptGpaService(new \Domain\Gradebook\Service\RetainedGradingReader(
            \EventStoreFixture::history($t->sis->connection->queryBuilder())
        ));
        $this->expectException(\Domain\Shared\EventSourcing\HistoryReadLimitException::class);
        $gpa->summarize($inputs->items, new \Domain\Shared\EventSourcing\HistoryReadBudget(
            maximumPages: 1,
            maximumEvents: 1
        ));
    }

    public function testTransferAmendmentVoidAndReinstatementKeepTheirOriginalGradingContext(): void
    {
        $t = new \TranscriptFixture();
        $s = $t->sis;
        $this->scale($s, 4000);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $section = new EntityId($s->sql->rows('sis_enrollments', ['student_id' => $student->value])[0]['section_id']);
        $this->grade($t, $student, $section);
        $policy = static fn(int $a, int $b): array => [
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => $a, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 0, 'max_score_milli' => 89999,
                'points_milli' => $b, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'TR', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
        ];
        $s->gradeScale($policy(5000, 3000));
        $transfer = new \TransferAwardFixture($s, $t->campus->cipher, student: $student);
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertSame(4000, $snapshot['totals']['gpa_milli']);
        self::assertSame(0, $snapshot['gpa_review']['unknown_records']);
        self::assertSame(6000, $snapshot['totals']['completed_milli']);
        $confirm = static fn(array $r, \Domain\Transfer\ValueObject\AwardChange $change): array =>
            $transfer->service()->confirm(
                $student,
                $transfer->award,
                new EntityId($r['operation_id']),
                $change,
                $r['revision'],
                $r['review_token']
            );
        $amend = new \Domain\Transfer\ValueObject\AwardChange(
            'amend',
            3000,
            'B',
            'Fictional received grade correction.'
        );
        $review = $transfer->service()->preview($student, $transfer->award, $amend);
        $receipt = $confirm($review, $amend);
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame([4000, 3000], array_column($snapshot['gpa_review']['groups'], 'gpa_milli'));
        $void = new \Domain\Transfer\ValueObject\AwardChange('void', null, null, 'Fictional award void.');
        $confirm($transfer->service()->preview($student, $transfer->award, $void), $void);
        self::assertSame(4000, $t->service()->review($request)['snapshot']['totals']['gpa_milli']);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($receipt, $confirm($review, $amend));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $s->gradeScale($policy(6000, 3500));
        $restore = new \Domain\Transfer\ValueObject\AwardChange('reinstate', 3000, 'B', 'Fictional award restoration.');
        $confirm($transfer->service()->preview($student, $transfer->award, $restore), $restore);
        $snapshot = $t->service()->review($request)['snapshot'];
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame([4000, 3000], array_column($snapshot['gpa_review']['groups'], 'gpa_milli'));
    }

    public function testInstitutionDesignedDocumentsShowBothGradingContexts(): void
    {
        [$t, $request] = $this->twoPolicies(5000);
        $snapshot = $t->service()->review($request)['snapshot'];
        $definition = array_replace(\Domain\Transcript\ValueObject\TranscriptDesign::defaults(), [
            'code' => 'institution-gpa', 'label' => 'Fictional grading transcript',
        ]);
        $layout = \Infrastructure\Documents\RegisteredTranscriptLayouts::designed([
            'id' => EntityId::generate()->value, 'event_id' => EntityId::generate()->value,
            'version' => 1, 'definition' => $definition,
        ]);
        $document = $snapshot + ['presentation' => $layout->describe(), 'preview' => true, 'design_preview' => true,
            'document_id' => EntityId::generate()->value, 'issued_at' => $t->sis->clock->now()->format(DATE_ATOM)];
        $renderer = new \Infrastructure\Documents\ProtectedTranscriptRenderer();
        $html = $renderer->html($document);
        self::assertStringContainsString('Undetermined', $html);
        self::assertStringContainsString('Grading context 1', $html);
        self::assertStringContainsString('Grading context 2', $html);
        self::assertStringContainsString('4.000', $html);
        self::assertStringContainsString('5.000', $html);
        self::assertStringNotContainsString('4.500', $html);
        self::assertStringStartsWith('%PDF-', $renderer->pdf($document));
    }

    public function testOwnerUnofficialCopiesExplainContextsWithoutIssuanceOrPolicyIdentityDisclosure(): void
    {
        [$t, $request, $student] = $this->twoPolicies(5000);
        $s = $t->sis;
        $snapshot = $t->service()->review($request)['snapshot'];
        $s->access->actor = $s->admissions->person($s->admissions->student($student)->personId)->ownerUserId;
        $s->access->staff = false;
        $events = $s->sql->rows('sis_history_events');
        $html = $t->service()->unofficial($student, staff: false, ceu: false);
        self::assertStringContainsString('Undetermined', $html);
        self::assertStringContainsString('Grading context 1', $html);
        self::assertStringContainsString('Grading context 2', $html);
        foreach ($snapshot['gpa_review']['groups'] as $group) {
            foreach ($group['publications'] as $publication) {
                self::assertStringNotContainsString($publication['version_id'], $html);
            }
        }
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame([], $s->sql->rows('sis_transcript_documents'));
        self::assertSame([], $s->sql->rows('sis_transcript_deliveries'));
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $t->service()->unofficial($student, staff: false, ceu: false);
    }
}
