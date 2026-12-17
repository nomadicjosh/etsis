<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptCalculationLedger;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;
use Domain\Transcript\Service\TranscriptCalculationSource;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use PHPUnit\Framework\TestCase;
use TranscriptFixture;

final class TranscriptCalculationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
    }

    private function publisher(TranscriptFixture $fixture): TranscriptCalculationPolicyService
    {
        $s = $fixture->sis;
        return new TranscriptCalculationPolicyService(
            new TranscriptCalculationLedger(EventStoreFixture::history($s->connection->queryBuilder())),
            $s->access,
            new SqlAccessRepository($s->sql),
            new SqlClassificationRepository($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    private function publish(TranscriptFixture $fixture, array $profiles): array
    {
        $publisher = $this->publisher($fixture);
        $review = $publisher->review($publisher->current()['version'], $profiles, 'Fictional transcript rules.');
        return $publisher->confirm(
            new EntityId($review['operation_id']),
            $review['version'],
            $review['definition'],
            $review['reason'],
            $review['revision'],
            $review['review_token']
        );
    }

    private function profile(array $changes = []): array
    {
        return array_replace([
            'id' => EntityId::generate()->value, 'code' => 'FICT', 'label' => 'Fictional repeat policy',
            'active' => true, 'levels' => [], 'repeat_credit' => 'highest_earned',
            'repeat_gpa' => 'highest_grade', 'transfer_gpa' => 'exclude', 'attempt_order' => 'academic_period',
        ], $changes);
    }

    private function fixture(): array
    {
        $t = new TranscriptFixture();
        $s = $t->sis;
        $s->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'TR', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
        ]);
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $first = $s->registration->section(new EntityId($s->sql->rows('sis_enrollments')[0]['section_id']));
        $second = new Section(
            EntityId::generate(),
            $first->courseId,
            $first->termId,
            null,
            'FICTIONAL.REPEAT',
            20,
            true,
            true,
            new Money(0, 'USD')
        );
        $s->registration->addSection($second);
        $s->service->register($student, $second->id);
        foreach ([[$first, 'A'], [$second, 'B']] as [$section, $code]) {
            $enrollment = $s->registration->enrollment($student, $section->id);
            $ledger = $s->academicCredits();
            $choices = array_column($ledger->choices($student, $section->id, $enrollment->id)['items'], 'id', 'code');
            $review = $ledger->review($student, $section->id, $enrollment->id, new EntityId($choices[$code]), 0);
            $ledger->commit($student, $section->id, $review['review_token']);
        }
        return [$t, $request, $student, $first, $second];
    }

    public function testExplicitHighestRulesPreserveRecordedQuantitiesAndExplainTheCalculatedTotals(): void
    {
        [$t, $request] = $this->fixture();
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $events = $t->sis->sql->rows('sis_history_events');
        $credits = $t->sis->sql->rows('sis_academic_credits');
        $service = $t->service();
        $posted = $service->review($request);
        self::assertSame(3500, $posted['snapshot']['totals']['gpa_milli']);
        self::assertArrayNotHasKey('calculation_policy', $posted['snapshot']);
        self::assertSame($profile['id'], $posted['calculation_profiles'][0]['id']);
        $review = $service->review($request, calculationProfile: new EntityId($profile['id']));
        $snapshot = $review['snapshot'];
        self::assertSame(
            ['attempted_milli' => 6000, 'completed_milli' => 6000, 'gpa_milli' => 4000],
            $snapshot['totals']
        );
        self::assertSame(3000, $snapshot['calculation_review']['earned_milli']);
        self::assertSame([], $snapshot['calculation_review']['issues']);
        self::assertSame(['included', 'repeat_not_selected'], array_column(
            array_column($snapshot['credits'], 'calculation_treatment'),
            'gpa'
        ));
        self::assertSame($events, $t->sis->sql->rows('sis_history_events'));
        self::assertSame($credits, $t->sis->sql->rows('sis_academic_credits'));
        $html = $service->preview(
            $request,
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['review_token'],
            calculationProfile: new EntityId($profile['id'])
        );
        self::assertStringContainsString('Earned credit under this profile', $html);
        self::assertStringContainsString('Fictional repeat policy', $html);
        self::assertStringContainsString('Repeat not selected', $html);
    }

    public function testLatestRequiresActualChronologyInsteadOfUlidOrPostingOrder(): void
    {
        [$t, $request, $student, $first, $second] = $this->fixture();
        $profile = $this->profile(['repeat_gpa' => 'latest_eligible', 'attempt_order' => 'completion_date']);
        $this->publish($t, [$profile]);
        $service = $t->service();
        $snapshot = $service->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame('undetermined', $snapshot['gpa_review']['status']);
        self::assertContains('gpa:chronology_unknown', $snapshot['calculation_review']['issues']);
        foreach ([[$first, '2026-08-04'], [$second, '2026-08-08']] as [$section, $date]) {
            $enrollment = $t->sis->registration->enrollment($student, $section->id);
            $dates = $t->sis->academicDates();
            $review = $dates->review($student, $section->id, $enrollment->id, $date, 1, 'Fictional actual completion.');
            $dates->commit($student, $section->id, $review['review_token']);
        }
        $snapshot = $service->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertSame(3000, $snapshot['totals']['gpa_milli']);
        self::assertSame(3000, $snapshot['calculation_review']['earned_milli']);
        self::assertSame([], $snapshot['calculation_review']['issues']);
    }

    public function testNewPublicationInvalidatesUnacceptedPreparationButNotOriginalDocumentsOrRetries(): void
    {
        [$t, $request] = $this->fixture();
        $profile = $this->profile();
        $publication = $this->publish($t, [$profile]);
        $id = new EntityId($profile['id']);
        $service = $t->service();
        $review = $service->review($request, calculationProfile: $id);
        $document = new EntityId($review['operation_id']);
        $receipt = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            calculationProfile: $id
        );
        $pdf = $service->pdf($request, $document);
        $html = $service->html($request, $document);
        $pending = $service->review($request, calculationProfile: $id);
        $profile['repeat_gpa'] = 'all_eligible';
        $profile['repeat_credit'] = 'all_eligible';
        $this->publish($t, [$profile]);
        try {
            $service->prepare(
                $request,
                new EntityId($pending['operation_id']),
                $pending['revision'],
                true,
                $pending['review_token'],
                calculationProfile: $id
            );
            self::fail('A newer publication must require another preparation review.');
        } catch (ConcurrentModificationException) {
            self::assertNull($t->repository->document(new EntityId($pending['operation_id'])));
        }
        $original = $service->view($request, $document);
        self::assertFalse($original['academic_changed']);
        self::assertSame($publication['publication_id'], $original['snapshot']['calculation_policy']['publication_id']);
        self::assertSame(4000, $original['snapshot']['totals']['gpa_milli']);
        self::assertSame($receipt, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            calculationProfile: $id
        ));
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($html, $service->html($request, $document));
        $fresh = $service->review($request, calculationProfile: $id)['snapshot'];
        self::assertSame(3500, $fresh['totals']['gpa_milli']);
        self::assertSame(6000, $fresh['calculation_review']['earned_milli']);
        $delivery = $service->reviewDelivery(
            $request,
            $document,
            $original['prepared_version'],
            $t->sis->clock->now(),
            'Fictional authorized pickup.'
        );
        self::assertNotEmpty($delivery['review_token']);
    }

    public function testRetiredAndRestrictedProfilesCannotBeChosenButTheirRetainedChoiceStillVerifies(): void
    {
        [$t, $request] = $this->fixture();
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $id = new EntityId($profile['id']);
        $selection = $t->service()->review($request, calculationProfile: $id)['snapshot']['calculation_policy'];
        $profile['active'] = false;
        $this->publish($t, [$profile]);
        $source = new TranscriptCalculationSource(new TranscriptCalculationLedger(
            EventStoreFixture::history($t->sis->connection->queryBuilder())
        ));
        self::assertSame($selection, $source->retained($selection, new HistoryReadBudget()));
        self::assertSame([], $t->service()->review($request)['calculation_profiles']);
        $this->expectException(ValidationException::class);
        $t->service()->review($request, calculationProfile: $id);
    }

    public function testCeusRejectAcademicProfilesAndUnofficialSelectionCreatesNoIssuance(): void
    {
        [$t, $request, $student] = $this->fixture();
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $id = new EntityId($profile['id']);
        $before = $t->sis->sql->rows('sis_history_events');
        $html = $t->service()->unofficial($student, staff: true, ceu: false, calculationProfile: $id);
        self::assertStringContainsString('Fictional repeat policy', $html);
        self::assertStringContainsString('Unofficial copy', $html);
        self::assertSame($before, $t->sis->sql->rows('sis_history_events'));
        self::assertNull($t->repository->latest($request));
        $this->expectException(ValidationException::class);
        $t->service()->review($request, 'ceu-letter', $id);
    }

    public function testTransferGpaChoiceIsSeparateFromRepeatCreditsAndPreservesTheAward(): void
    {
        [$t, $request, $student] = $this->fixture();
        $transfer = new \TransferAwardFixture($t->sis, $t->campus->cipher, student: $student);
        $change = new \Domain\Transfer\ValueObject\AwardChange('amend', 3000, 'B', 'Fictional transfer grade.');
        $review = $transfer->service()->preview($student, $transfer->award, $change);
        $transfer->service()->confirm(
            $student,
            $transfer->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        );
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $credits = $t->sis->sql->rows('sis_academic_credits');
        $excluded = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertSame(4000, $excluded['totals']['gpa_milli']);
        self::assertSame(6000, $excluded['calculation_review']['earned_milli']);
        $row = array_values(array_filter($excluded['credits'], static fn(array $row): bool =>
            $row['id'] === $transfer->credit->value))[0];
        self::assertSame('transfer_excluded', $row['calculation_treatment']['gpa']);
        $profile['transfer_gpa'] = 'include_eligible';
        $this->publish($t, [$profile]);
        $included = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertSame(3500, $included['totals']['gpa_milli']);
        self::assertSame(6000, $included['calculation_review']['earned_milli']);
        self::assertSame($credits, $t->sis->sql->rows('sis_academic_credits'));
    }

    public function testDifferentGradingContextsStaySeparateUnderAnExplicitProfile(): void
    {
        [$t, $request, $student] = $this->fixture();
        $s = $t->sis;
        $s->gradeScale([['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
            'points_milli' => 5000, 'passes' => true, 'counts_gpa' => true]]);
        $section = $s->section(20, 0);
        $enrollment = $s->service->register($student, $section->id);
        $ledger = $s->academicCredits();
        $grade = $ledger->choices($student, $section->id, $enrollment->id)['items'][0]['id'];
        $review = $ledger->review($student, $section->id, $enrollment->id, new EntityId($grade), 0);
        $ledger->commit($student, $section->id, $review['review_token']);
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $snapshot = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertNull($snapshot['totals']['gpa_milli']);
        self::assertSame([4000, 5000], array_column($snapshot['gpa_review']['groups'], 'gpa_milli'));
        self::assertSame(6000, $snapshot['calculation_review']['earned_milli']);
    }

    public function testUnknownPrimaryLevelCannotUseAScopedProfile(): void
    {
        [$t, $request] = $this->fixture();
        $level = new \Domain\Catalog\ValueObject\ClassificationSnapshot(
            EntityId::generate(),
            'FICT',
            'Fictional academic level'
        );
        new SqlClassificationRepository($t->sis->sql)->save(
            \Domain\Catalog\Enum\ClassificationKind::AcademicLevel,
            $level,
            true,
            true
        );
        $profile = $this->profile(['levels' => [$level->id->value]]);
        $this->publish($t, [$profile]);
        self::assertSame([], $t->service()->review($request)['calculation_profiles']);
        $this->expectException(ValidationException::class);
        $t->service()->review($request, calculationProfile: new EntityId($profile['id']));
    }

    public function testOrderingChoiceUsesRetainedAcademicDatesRatherThanCompletionOrRecordingOrder(): void
    {
        [$t, $request, $student, $first, $second] = $this->fixture();
        foreach ([[$first, '2026-08-01', '2026-08-08'], [$second, '2026-08-02', '2026-08-04']] as $dates) {
            [$section, $academic, $completed] = $dates;
            $enrollment = $t->sis->registration->enrollment($student, $section->id);
            $details = $t->sis->academicDates();
            $review = $details->reviewChronology(
                $student,
                $section->id,
                $enrollment->id,
                $academic,
                $completed,
                1,
                'Fictional verified chronology.'
            );
            $details->commitChronology($student, $section->id, $review['review_token']);
        }
        $profile = $this->profile(['repeat_gpa' => 'latest_eligible']);
        $this->publish($t, [$profile]);
        $snapshot = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertSame(3000, $snapshot['totals']['gpa_milli']);
        $profile['attempt_order'] = 'completion_date';
        $this->publish($t, [$profile]);
        $snapshot = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
        self::assertSame(4000, $snapshot['totals']['gpa_milli']);
    }

    public function testUnknownGradingRemainsUnknownAndARealZeroIsStillDetermined(): void
    {
        foreach ([false, true] as $zero) {
            $t = new TranscriptFixture();
            if ($zero) {
                $t->sis->gradeScale([['code' => 'F', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                    'points_milli' => 0, 'passes' => false, 'counts_gpa' => true]]);
            }
            $request = $t->request();
            if ($zero) {
                $student = new EntityId($t->repository->request($request)['student_id']);
                $row = $t->sis->sql->rows('sis_enrollments')[0];
                $section = new EntityId($row['section_id']);
                $enrollment = new EntityId($row['id']);
                $ledger = $t->sis->academicCredits();
                $grade = new EntityId($ledger->choices($student, $section, $enrollment)['items'][0]['id']);
                $review = $ledger->review($student, $section, $enrollment, $grade, 0);
                $ledger->commit($student, $section, $review['review_token']);
            } else {
                $t->postGrade($request);
            }
            $profile = $this->profile();
            $this->publish($t, [$profile]);
            $snapshot = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))['snapshot'];
            self::assertSame($zero ? 0 : null, $snapshot['totals']['gpa_milli']);
            self::assertSame($zero ? 'determined' : 'undetermined', $snapshot['gpa_review']['status']);
            self::assertSame($zero ? 0 : 1, $snapshot['gpa_review']['unknown_records']);
        }
    }

    public function testChangedPolicyAtEachFinalAuditRefusesCompletionAndRollsBackCoupledWrites(): void
    {
        foreach (['review', 'preview', 'prepare'] as $stage) {
            [$t, $request] = $this->fixture();
            $profile = $this->profile();
            $this->publish($t, [$profile]);
            $id = new EntityId($profile['id']);
            $review = $t->service()->review($request, calculationProfile: $id);
            $events = $t->sis->sql->rows('sis_history_events');
            $changed = false;
            $target = ['review' => 'transcript.preparation_reviewed', 'preview' => 'transcript.preparation_previewed',
                'prepare' => 'transcript.document_prepared'][$stage];
            $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
            $audit->method('record')->willReturnCallback(function (
                $actor,
                string $action
            ) use (
                $t,
                $profile,
                $target,
                &$changed
            ): void {
                if ($action === $target && !$changed) {
                    $changed = true;
                    $this->publish($t, [array_replace($profile, ['repeat_gpa' => 'all_eligible'])]);
                }
            });
            $service = $t->service(audit: $audit);
            try {
                match ($stage) {
                    'review' => $service->review($request, calculationProfile: $id),
                    'preview' => $service->preview($request, new EntityId($review['operation_id']),
                        $review['revision'], $review['review_token'], calculationProfile: $id),
                    'prepare' => $service->prepare(
                        $request,
                        new EntityId($review['operation_id']),
                        $review['revision'],
                        true,
                        $review['review_token'],
                        calculationProfile: $id
                    ),
                };
                self::fail('A changed publication completed a stale transcript stage.');
            } catch (ConcurrentModificationException) {
                self::assertTrue($changed);
                self::assertSame($events, $t->sis->sql->rows('sis_history_events'));
                self::assertSame(1, $this->publisher($t)->current()['version']);
                self::assertNull($t->repository->latest($request));
                self::assertSame('pending', $t->repository->request($request)['status']);
            }
        }
    }

    public function testSelectionDoesNotGrantOwnershipOrTranscriptAuthorityAndExposesNoPublicationReason(): void
    {
        [$t, $request, $student] = $this->fixture();
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $id = new EntityId($profile['id']);
        $review = $t->service()->review($request, calculationProfile: $id);
        $events = $t->sis->sql->rows('sis_history_events');
        $t->sis->access->staff = false;
        $t->sis->access->grants = ['sis:transcript:manage', 'sis:transcript:policy'];
        try {
            $t->service()->prepare(
                $request,
                new EntityId($review['operation_id']),
                $review['revision'],
                true,
                $review['review_token'],
                calculationProfile: $id
            );
            self::fail('A profile selection replaced student-read authority.');
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
            self::assertNull($t->repository->latest($request));
            self::assertSame($events, $t->sis->sql->rows('sis_history_events'));
        }
        $t->sis->access->grants = [];
        $person = $t->sis->admissions->student($student)->personId;
        $t->sis->access->actor = $t->sis->admissions->person($person)->ownerUserId;
        $choices = $t->service()->unofficialChoices($student, staff: false);
        self::assertEqualsCanonicalizing(['id', 'code', 'label'], array_keys($choices['calculation_profiles'][0]));
        $html = $t->service()->unofficial($student, staff: false, ceu: false, calculationProfile: $id);
        self::assertStringNotContainsString('Fictional transcript rules.', $html);
        $t->sis->access->actor = $t->sis->user();
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $t->service()->unofficial($student, staff: false, ceu: false, calculationProfile: $id);
    }

    public function testRetainedSettingsMustMatchTheirPublicationAndStayWithinTheSharedReadBudget(): void
    {
        [$t, $request] = $this->fixture();
        $profile = $this->profile();
        $this->publish($t, [$profile]);
        $selection = $t->service()->review($request, calculationProfile: new EntityId($profile['id']))
        ['snapshot']['calculation_policy'];
        $source = new TranscriptCalculationSource(new TranscriptCalculationLedger(
            EventStoreFixture::history($t->sis->connection->queryBuilder())
        ));
        $forged = $selection;
        $forged['profile']['repeat_gpa'] = 'all_eligible';
        try {
            $source->retained($forged, new HistoryReadBudget());
            self::fail('A retained selection was trusted without its original published settings.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($selection, $source->retained($selection, new HistoryReadBudget()));
        }
        $this->publish($t, [$profile]);
        $this->expectException(\Domain\Shared\EventSourcing\HistoryReadLimitException::class);
        $source->retained($selection, new HistoryReadBudget(maximumEvents: 1));
    }
}
