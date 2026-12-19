<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Audit\Repository\AuditTrail;
use Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\AdmissionChangeRequestFixture;

final class AdmissionChangeRequestTest extends TestCase
{
    private function fixture(bool $fee = false): AdmissionChangeRequestFixture
    {
        require_once dirname(__DIR__) .
        "/Support/AdmissionChangeRequestFixture.php";
        return new AdmissionChangeRequestFixture(fee: $fee);
    }

    public function testVerifiedFeeQuestionsRemainSeparateFromDecisionQuestionsAfterAnApplicationCloses(): void
    {
        foreach (['rejected', 'withdrawn', 'matriculated'] as $status) {
            $f = $this->fixture(fee: true);
            $s = $f->sis;
            $application = $f->application;
            if ($status === 'withdrawn') {
                $state = $s->reviewStateService();
                $review = $state->review($application, true, 'Fictional withdrawal.');
                $state->commit($application, $review['review_token']);
            } else {
                $decisions = $s->decisionService();
                $review = $decisions->review($application, $status === 'matriculated', 'Fictional admission decision.');
                $decisions->commit($application, $review['review_token']);
                if ($status === 'matriculated') {
                    $s->matriculate($application);
                }
            }
            $before = $f->facts();
            $owner = $f->owner();
            $page = $owner->listing($application, true);
            self::assertSame($status, $page['application_status']);
            $topics = match ($status) {
                'rejected' => ['fee', 'decision'],
                'withdrawn' => ['fee', 'withdrawal'],
                default => ['fee', 'matriculation'],
            };
            self::assertSame($topics, $page['requestable_areas']);
            $id = EntityId::generate();
            $owner->request($application, $id, 'fee', 'Fictional waiver question.', $page['application_revision']);
            self::assertSame(array_slice($topics, 1), $owner->listing($application, true)['requestable_areas']);
            $s->access->actor = $f->manager;
            $f->service()->finish($application, $id, false, 0, $page['application_revision'], 'Fictional reply.');
            self::assertSame($before, $f->facts());
            self::assertSame($topics, $f->owner()->listing($application, true)['requestable_areas']);
        }
    }

    public function testOnlyVerifiedMatriculationSupportsARegistrationHandoffQuestion(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $application = $f->application;
        $owner = $f->owner();
        $topic = 'matriculation';
        $message = 'Fictional registration handoff question.';
        $id = EntityId::generate();
        $submitted = $owner->listing($application, true);
        self::assertNotContains($topic, $submitted['areas']);
        try {
            $owner->request($application, $id, $topic, $message, $submitted['application_revision']);
            self::fail('An application without matriculation accepted a student handoff question.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $owner->listing($application, true)['items']);
        }
        $s->access->actor = $f->manager;
        $decisions = $s->decisionService();
        $review = $decisions->review($application, true, 'Fictional admission decision.');
        $decisions->commit($application, $review['review_token']);
        $s->matriculate($application);
        $before = $f->facts();
        $owner = $f->owner();
        $current = $owner->listing($application, true);
        self::assertSame([$topic], $current['requestable_areas']);
        $revision = $current['application_revision'];
        $original = $owner->request($application, $id, $topic, $message, $revision);
        self::assertSame([], $owner->listing($application, true)['requestable_areas']);
        $s->access->actor = $f->manager;
        $f->service()->finish($application, $id, false, 0, $revision, 'Fictional guidance.');
        $owner = $f->owner();
        self::assertSame($original, $owner->request($application, $id, $topic, $message, $revision));
        self::assertSame([$topic], $owner->listing($application, true)['requestable_areas']);
        self::assertSame($before, $f->facts());
    }

    public function testUnrecordedMatriculationDoesNotSupplyTheTopicOrCreateHistoricalProof(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $person = $s->admissions->application($f->application)->personId;
        $legacy = $s->legacyApplication($person, $s->program, $s->term);
        $s->legacyAdmissionDecision($legacy->id, true);
        $s->legacyStudent($legacy->id);
        $before = $f->facts();
        $owner = $f->owner();
        $page = $owner->listing($legacy->id, true);
        self::assertSame('matriculated', $page['application_status']);
        self::assertNotContains('matriculation', $page['areas']);
        try {
            $owner->request(
                $legacy->id,
                EntityId::generate(),
                'matriculation',
                'Fictional earlier student question.',
                $page['application_revision'],
            );
            self::fail('An earlier current row supplied a missing matriculation decision.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $owner->listing($legacy->id, true)['items']);
            self::assertSame($before, $f->facts());
        }
    }

    public function testWithdrawalQuestionRemainsPrivateCorrespondenceAfterReturnToReview(): void
    {
        $f = $this->fixture();
        $id = EntityId::generate();
        $application = $f->application;
        $state = $f->sis->reviewStateService();
        $review = $state->review($application, true, 'Fictional private office withdrawal reason.');
        $state->commit($application, $review['review_token']);
        $owner = $f->owner();
        $page = $owner->listing($application, true);
        self::assertSame(['withdrawal'], $page['requestable_areas']);
        $revision = $page['application_revision'];
        $message = 'Fictional question about applying again.';
        $original = $owner->request($application, $id, 'withdrawal', $message, $revision);
        self::assertSame([], $owner->listing($application, true)['requestable_areas']);
        $f->sis->access->actor = $f->manager;
        $review = $state->review($application, false, 'Fictional independent return to review.');
        $state->commit($application, $review['review_token']);
        $before = $f->facts();
        $owner = $f->owner();
        self::assertSame($original, $owner->request($application, $id, 'withdrawal', $message, $revision));
        $current = $owner->listing($application, true);
        self::assertNotContains('withdrawal', $current['areas']);
        self::assertTrue($current['items'][0]['application_changed']);
        try {
            $owner->request($application, EntityId::generate(), 'withdrawal', $message, $current['application_revision']);
            self::fail('A returned application cannot receive another withdrawal question.');
        } catch (ConcurrentModificationException) {
            self::assertCount(1, $owner->listing($application, true)['items']);
        }
        $f->sis->access->actor = $f->manager;
        $f->service()->finish($application, $id, false, 0, $current['application_revision'], 'Fictional reply.');
        $replies = $f->owner()->listing($application, true, true, repliesOnly: true);
        self::assertSame('Fictional reply.', $replies['items'][0]['resolution']);
        self::assertStringNotContainsString('private office withdrawal reason', json_encode($replies, JSON_THROW_ON_ERROR));
        self::assertSame($before, $f->facts());
    }

    public function testTheOutcomeReadReturnsOnlyTheActorsExactAcceptedSubmission(): void
    {
        $f = $this->fixture();
        $id = EntityId::generate();
        $application = $f->application;
        $state = $f->sis->reviewStateService();
        $state->commit($application, $state->review($application, true, 'Fictional office reason.')['review_token']);
        $owner = $f->owner();
        $revision = $owner->listing($application, true)['application_revision'];
        $message = 'Fictional question about applying again.';
        try {
            $owner->outcome($application, $id, true, 'request', 0, $revision, $message, 'withdrawal');
            self::fail('An unrecorded request returned an outcome.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $original = $owner->request($application, $id, 'withdrawal', $message, $revision);
        $before = $f->facts();
        self::assertSame(
            $original,
            $owner->outcome($application, $id, true, 'request', 0, $revision, $message, 'withdrawal'),
        );
        self::assertSame($before, $f->facts());
        try {
            $owner->outcome($application, $id, true, 'request', 0, $revision, 'Fictional other wording.', 'withdrawal');
            self::fail('A different submission matched the accepted request.');
        } catch (ConcurrentModificationException) {
        }
        try {
            $owner->outcome($application, $id, true, 'request', 0, $revision, $message, 'fee');
            self::fail('A different area matched the accepted request.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        try {
            $owner->outcome($application, $id, true, 'close', 0, $revision, $message);
            self::fail('The applicant channel read a staff closure.');
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
        }
        $f->sis->access->actor = $f->manager;
        $closed = $f->service()->finish($application, $id, false, 0, $revision, 'Fictional reply.');
        self::assertSame(
            $closed,
            $f->service()->outcome($application, $id, false, 'close', 0, $revision, 'Fictional reply.'),
        );
        try {
            $f->owner()->outcome($application, $id, true, 'cancel', 0, $revision, $message);
            self::fail('The applicant read a cancellation that was never recorded.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
    }

    public function testDecisionQuestionRequiresTheCurrentRecordedRejectionAndLeavesHistoryIntact(): void
    {
        $fixture = $this->fixture();
        $application = $fixture->application;
        $owner = $fixture->owner();
        $before = $owner->listing($application, true);
        self::assertNotContains('decision', $before['areas']);
        $id = EntityId::generate();
        $message = 'Fictional question about next steps.';
        try {
            $owner->request($application, $id, 'decision', $message, $before['application_revision']);
            self::fail('A submitted application must not allow decision questions.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $owner->listing($application, true)['items']);
        }
        $fixture->sis->access->actor = $fixture->manager;
        $decisions = $fixture->sis->decisionService();
        $review = $decisions->review($application, false, 'Fictional private reason.');
        $decisions->commit($application, $review['review_token']);
        $facts = $fixture->facts();
        $owner = $fixture->owner();
        $page = $owner->listing($application, true);
        self::assertSame(['decision'], $page['requestable_areas']);
        $revision = $page['application_revision'];
        $receipt = $owner->request($application, $id, 'decision', $message, $revision);
        self::assertSame([], $owner->listing($application, true)['requestable_areas']);
        $fixture->sis->access->actor = $fixture->manager;
        $fixture->service()->finish($application, $id, false, 0, $revision, 'Fictional admissions reply.');
        $owner = $fixture->owner();
        self::assertSame($receipt, $owner->request($application, $id, 'decision', $message, $revision));
        $answers = $owner->listing($application, true, true, repliesOnly: true);
        self::assertSame('Fictional admissions reply.', $answers['items'][0]['resolution']);
        self::assertStringNotContainsString('Fictional private reason.', json_encode($answers, JSON_THROW_ON_ERROR));
        self::assertSame($facts, $fixture->facts());
    }

    public function testCorrectedDecisionAvailabilityFollowsTheCurrentProtectedOutcome(): void
    {
        $fixture = $this->fixture();
        $application = $fixture->application;
        $decisions = $fixture->sis->decisionService();
        $review = $decisions->review($application, true, 'Fictional acceptance.');
        $decisions->commit($application, $review['review_token']);
        $corrections = $fixture->sis->correctionService();
        foreach ([false, true] as $accept) {
            $fixture->sis->access->actor = $fixture->manager;
            $review = $corrections->review($application, $accept, 'Fictional corrected decision.');
            $corrections->commit($application, $review['review_token']);
            $page = $fixture->owner()->listing($application, true);
            self::assertSame(!$accept, in_array('decision', $page['requestable_areas'], true));
        }
    }

    public function testApplicationWithoutVerifiedFeeCannotReceiveAFeeQuestion(): void
    {
        $fixture = $this->fixture();
        $owner = $fixture->owner();
        $page = $owner->listing($fixture->application, true);
        self::assertNotContains('fee', $page['areas']);
        self::assertNotContains('fee', $page['requestable_areas']);
        $this->expectException(ConcurrentModificationException::class);
        $owner->request(
            $fixture->application,
            EntityId::generate(),
            'fee',
            'Fictional assessment question.',
            $page['application_revision'],
        );
    }

    public function testChecklistAndDocumentFollowUpsAreIndependentOfEachOtherAndApplicationFacts(): void
    {
        $f = $this->fixture();
        $owner = $f->owner();
        $before = $f->facts();
        $guidance = $f->casework();
        self::assertArrayNotHasKey('correction_pending', $guidance->applicant($f->application));
        $ids = [];
        foreach (['checklist', 'documents'] as $area) {
            $page = $owner->listing($f->application, true);
            self::assertContains($area, $page['areas']);
            $id = new EntityId($page['new_id']);
            $ids[$area] = $id;
            $revision = $page['application_revision'];
            $owner->request($f->application, $id, $area, 'Fictional clarification.', $revision);
            try {
                $owner->request($f->application, EntityId::generate(), $area, 'Another question.', $revision);
                self::fail('Duplicate pending follow-up accepted.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $f->facts());
            }
        }
        $steps = $guidance->applicant($f->application);
        self::assertTrue($steps['correction_pending']);
        self::assertStringNotContainsString('Fictional clarification.', json_encode($steps, JSON_THROW_ON_ERROR));
        $f->sis->access->actor = $f->manager;
        $staff = $f->service();
        foreach ($ids as $area => $id) {
            $staff->finish($f->application, $id, false, 0, $revision, 'Fictional reply.');
            $receipt = $staff->receipts($f->application, $id, false)['items'][0];
            self::assertSame($area, $receipt['area']);
            self::assertSame('closed', $receipt['status']);
        }
        $f->owner();
        self::assertArrayNotHasKey('correction_pending', $guidance->applicant($f->application));
        self::assertCount(2, $owner->listing($f->application, true, true)['items']);
        self::assertSame($before, $f->facts());
    }

    public function testOwnerRequestStaffReplyAndOriginalRetriesPreserveAllBusinessFacts(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $before = $f->facts();
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        $id = new EntityId($page["new_id"]);
        self::assertSame(['items' => []], $owner->receipts($f->application, $id, true));
        $message = "PRIVATE intended program <script>example</script>.";
        $created = $owner->request(
            $f->application,
            $id,
            "program",
            $message,
            $page["application_revision"],
        );
        self::assertSame("requested", $created["status"]);
        self::assertSame($f->application->value, $created['application_id']);
        self::assertSame($page['application_revision'], $created['application_revision']);
        self::assertSame('program', $created['area']);
        self::assertSame(
            $created,
            $owner->request(
                $f->application,
                $id,
                "program",
                $message,
                $page["application_revision"],
            ),
        );
        $s->access->actor = $f->manager;
        $staff = $f->service();
        $pending = $staff->listing($f->application, false);
        self::assertSame($message, $pending["items"][0]["message"]);
        $closed = $staff->finish(
            $f->application,
            $id,
            false,
            0,
            $page["application_revision"],
            "Owner-visible resolution.",
        );
        $staffReceipt = $staff->receipts($f->application, $id, false)['items'];
        self::assertSame(['closed'], array_column($staffReceipt, 'status'));
        self::assertSame(['application_id', 'request_id', 'status', 'area', 'at'], array_keys($staffReceipt[0]));
        self::assertSame("closed", $closed["status"]);
        self::assertSame($created['application_id'], $closed['application_id']);
        self::assertSame($page['application_revision'], $closed['application_revision']);
        self::assertSame($created['area'], $closed['area']);
        self::assertSame(
            $closed,
            $staff->finish(
                $f->application,
                $id,
                false,
                0,
                $page["application_revision"],
                "Owner-visible resolution.",
            ),
        );
        self::assertSame([], $staff->listing($f->application, false)["items"]);
        $f->owner();
        $expected = [
            'action' => 'request',
            'area' => 'program',
            'application_revision' => $page['application_revision'],
            'message' => $message,
        ];
        $receipt = $owner->receipts($f->application, $id, true);
        self::assertSame(['requested'], array_column($receipt['items'], 'status'));
        self::assertSame(['status' => 'closed', 'version' => 1], $receipt['current']);
        self::assertSame(['items' => $receipt['items']], $owner->receipts($f->application, $id, true, $expected));
        foreach (['area' => 'answers', 'message' => 'Different', 'application_revision' => 99] as $key => $value) {
            self::assertSame(
                ['items' => []],
                $owner->receipts($f->application, $id, true, [$key => $value] + $expected),
            );
        }
        self::assertSame(
            "Owner-visible resolution.",
            $owner->listing($f->application, true, true)["items"][0][
                "resolution"
            ],
        );
        self::assertSame(
            $created,
            $owner->request(
                $f->application,
                $id,
                "program",
                $message,
                $page["application_revision"],
            ),
        );
        self::assertSame($before, $f->facts());
        self::assertCount(1, $s->sql->rows("sis_admission_updates"));
        self::assertMatchesRegularExpression(
            '/T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z$/D',
            $s->sql->rows('sis_admission_updates')[0]['updated_at']
        );
        $stored = json_encode($s->sql->rows("sis_admission_change_requests"));
        self::assertStringNotContainsString("PRIVATE", $stored);
        self::assertStringNotContainsString("Owner-visible", $stored);
        self::assertArrayNotHasKey("receipts", $pending["items"][0]);
        self::assertArrayNotHasKey("owner_user_id", $pending["items"][0]);
    }

    public function testOwnersAndStaffRetainSeparateAuthorityAndOneActiveRequestPerArea(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        $id = new EntityId($page["new_id"]);
        $owner->request(
            $f->application,
            $id,
            "entry_term",
            "Fictional later intake.",
            $page["application_revision"],
        );
        try {
            $owner->request(
                $f->application,
                EntityId::generate(),
                "entry_term",
                "Duplicate area.",
                $page["application_revision"],
            );
            self::fail("Duplicate active area accepted.");
        } catch (ConcurrentModificationException) {
            self::assertCount(
                1,
                $s->sql->rows("sis_admission_change_requests"),
            );
        }
        $s->access->staff = false;
        $s->access->grants = [];
        try {
            $owner->listing($f->application, false);
            self::fail("Ownership granted staff request access.");
        } catch (AccessDeniedException) {
            self::assertSame(
                "requested",
                $owner->listing($f->application, true)["items"][0]["status"],
            );
        }
        $s->access->actor = $f->manager;
        $s->access->staff = true;
        try {
            $owner->listing($f->application, true);
            self::fail("Staff access bypassed owner routing.");
        } catch (AccessDeniedException) {
            self::assertCount(
                1,
                $s->sql->rows("sis_admission_change_requests"),
            );
        }
        $f->owner();
        $owner->finish(
            $f->application,
            $id,
            true,
            0,
            $page["application_revision"],
            "No longer needed.",
        );
        self::assertSame([], $owner->listing($f->application, true)["items"]);
        $owner->request(
            $f->application,
            EntityId::generate(),
            "entry_term",
            "A new follow-up.",
            $page["application_revision"],
        );
        self::assertCount(2, $s->sql->rows("sis_admission_change_requests"));
    }

    public function testAnAcceptedApplicantCanAskForALaterIntakeWithoutChangingTheDecision(): void
    {
        $f = $this->fixture();
        $decision = $f->sis->decisionService();
        $review = $decision->review($f->application, true, 'Fictional acceptance before an entry-term question.');
        $decision->commit($f->application, $review['review_token']);
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        $before = $f->facts();
        self::assertSame(['entry_term', 'offer'], $page['requestable_areas']);
        try {
            $owner->request(
                $f->application,
                EntityId::generate(),
                'program',
                'Fictional program request.',
                $page['application_revision']
            );
            self::fail('An accepted application allowed a program correction request.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $owner->listing($f->application, true)['items']);
        }
        $id = new EntityId($page['new_id']);
        $request = $owner->request(
            $f->application,
            $id,
            'entry_term',
            'Fictional later intake request.',
            $page['application_revision']
        );
        self::assertSame('requested', $request['status']);
        $remaining = $owner->listing($f->application, true);
        self::assertSame(['offer'], $remaining['requestable_areas']);
        $offerQuestion = $owner->request(
            $f->application,
            new EntityId($remaining['new_id']),
            'offer',
            'Fictional question about the response deadline.',
            $remaining['application_revision'],
        );
        self::assertSame('requested', $offerQuestion['status']);
        self::assertSame([], $owner->listing($f->application, true)['requestable_areas']);
        self::assertSame($before, $f->facts());
    }

    public function testRealProgramCorrectionRequiresFreshClosureAndOriginalReceiptsSurviveLaterDecisions(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $owner = $f->owner();
        $revision = $s->admissions->application($f->application)->version;
        $id = EntityId::generate();
        $created = $owner->request(
            $f->application,
            $id,
            "program",
            "Please review the fictional arts program.",
            $revision,
        );
        $s->access->actor = $f->manager;
        $target = EntityId::generate();
        $s->sql->insert("sis_programs", [
            "id" => $target->value,
            "code" => "ARTS-REQUEST",
            "title" => "Fictional Arts",
        ]);
        $editor = $f->programCorrections();
        $editor->commit(
            $f->application,
            $editor->review(
                $f->application,
                $target,
                "Reviewed fictional request.",
            )["review_token"],
        );
        $history = $f->facts();
        try {
            $f->service()->finish(
                $f->application,
                $id,
                false,
                0,
                $revision,
                "The program was corrected.",
            );
            self::fail("An old application revision closed a follow-up.");
        } catch (ConcurrentModificationException) {
            self::assertSame(
                "requested",
                $f->service()->listing($f->application, false)["items"][0][
                    "status"
                ],
            );
        }
        $page = $f->service()->listing($f->application, false);
        self::assertTrue($page["items"][0]["application_changed"]);
        $closed = $f
            ->service()
            ->finish(
                $f->application,
                $id,
                false,
                0,
                $page["application_revision"],
                "The program was corrected.",
            );
        self::assertSame($history, $f->facts());
        $decision = $s->decisionService();
        $decision->commit(
            $f->application,
            $decision->review($f->application, true, "Fictional acceptance.")[
                "review_token"
            ],
        );
        $matriculation = $s->matriculationService();
        $matriculation->commit(
            $f->application,
            $matriculation->review($f->application, "Fictional matriculation.")[
                "review_token"
            ],
        );
        $later = $f->facts();
        self::assertSame(
            $closed,
            $f
                ->service()
                ->finish(
                    $f->application,
                    $id,
                    false,
                    0,
                    $page["application_revision"],
                    "The program was corrected.",
                ),
        );
        self::assertSame(
            $created,
            $f
                ->owner()
                ->request(
                    $f->application,
                    $id,
                    "program",
                    "Please review the fictional arts program.",
                    $revision,
                ),
        );
        try {
            $owner->request(
                $f->application,
                EntityId::generate(),
                "entry_term",
                "A new request after matriculation.",
                $revision,
            );
            self::fail("A decided application accepted a new target request.");
        } catch (ConcurrentModificationException) {
            self::assertSame($later, $f->facts());
        }
    }

    public function testFollowUpQueueIncludesUnstartedAndFinishedCasesWithoutChangingFormalReadiness(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $queue = new SqlAdmissionCaseworkRepository($s->sql, $s->dropCipher);
        self::assertSame(
            [],
            $queue->queue(null, false, false, "2026-11-24", null),
        );
        $id = EntityId::generate();
        $f->owner()->request(
            $f->application,
            $id,
            "entry_term",
            "Fictional entry correction.",
            0,
        );
        $rows = $queue->queue(null, false, false, "2026-11-24", null);
        self::assertCount(1, $rows);
        self::assertSame(1, (int) $rows[0]["requests_pending"]);
        self::assertSame(1, (int) $rows[0]["casework_missing"]);
        self::assertSame([], $s->sql->rows("sis_admission_cases"));
        self::assertSame(
            [],
            $queue->queue(null, false, true, "2026-11-24", null),
        );
        self::assertSame(
            [],
            $queue->queue($f->manager, false, false, "2026-11-24", null),
        );
        self::assertCount(
            1,
            $queue->queue(null, true, false, "2026-11-24", null),
        );
        $s->access->actor = $f->manager;
        $f->casework()->save($f->application, ['work_status' => 'done', 'items' => []], 0, 'keep');
        $completedCase = $s->sql->rows('sis_admission_cases');
        $queued = $f->casework()->queue();
        self::assertSame('done', $queued['items'][0]['work_status']);
        self::assertSame(1, $queued['items'][0]['requests_pending']);
        self::assertFalse($queued['items'][0]['casework_missing']);
        $state = $s->reviewStateService();
        $state->commit(
            $f->application,
            $state->review($f->application, true, "Fictional withdrawal.")[
                "review_token"
            ],
        );
        self::assertCount(
            1,
            $queue->queue(null, false, false, "2026-11-24", null),
        );
        $page = $f->service()->listing($f->application, false);
        $f->service()->finish(
            $f->application,
            $id,
            false,
            0,
            $page["application_revision"],
            "Contact admissions to reopen review.",
        );
        self::assertSame(
            [],
            $queue->queue(null, false, false, "2026-11-24", null),
        );
        self::assertSame(
            "withdrawn",
            $s->admissions->application($f->application)->status->value,
        );
        self::assertSame($completedCase, $s->sql->rows('sis_admission_cases'));
    }

    public function testRequiredAuditFailureAndPostAuditApplicationDriftRollBackPrivateWorkingWrites(): void
    {
        foreach (["failure", "drift", "access", "request"] as $scenario) {
            $f = $this->fixture();
            $s = $f->sis;
            $f->owner();
            $before = $f->facts();
            $audit = new class ($s, $f->application, $scenario) implements
                AuditTrail
            {
                public function __construct(
                    private \SisFixture $sis,
                    private EntityId $application,
                    private string $scenario,
                ) {
                }
                public function forSubject(
                    EntityId $subject,
                    int $limit = 100,
                ): array {
                    return [];
                }
                public function record(
                    EntityId $actor,
                    string $action,
                    EntityId $subject,
                ): void {
                    if ($this->scenario === "failure") {
                        throw new \RuntimeException("Fictional audit failure.");
                    }
                    if ($this->scenario === "drift") {
                        $this->sis->sql->update(
                            "sis_applications",
                            ["version" => 99],
                            ["id" => $this->application->value],
                        );
                    }
                    if ($this->scenario === "access") {
                        $this->sis->access->actor = EntityId::generate();
                    }
                    if ($this->scenario === "request") {
                        $this->sis->sql->update(
                            "sis_admission_change_requests",
                            ["status" => "closed"],
                            ["id" => $subject->value],
                        );
                    }
                }
            };
            try {
                $f->service($audit)->request(
                    $f->application,
                    EntityId::generate(),
                    "program",
                    "Fictional private request.",
                    0,
                );
                self::fail(
                    "Audit failure or boundary drift accepted a request.",
                );
            } catch (\RuntimeException $error) {
                self::assertNotInstanceOf(
                    \PHPUnit\Framework\AssertionFailedError::class,
                    $error,
                );
                self::assertSame(
                    [],
                    $s->sql->rows("sis_admission_change_requests"),
                );
                self::assertSame($before, $f->facts());
            }
        }
    }

    public function testEncryptedEnvelopeTamperingAndDifferentOriginalRetriesAreRejected(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $service = $f->owner();
        $id = EntityId::generate();
        $service->request(
            $f->application,
            $id,
            "program",
            "Fictional original message.",
            0,
        );
        try {
            $service->request(
                $f->application,
                $id,
                "program",
                "Different fictional message.",
                0,
            );
            self::fail("A different request reused an accepted reference.");
        } catch (ConcurrentModificationException) {
            self::assertCount(
                1,
                $s->sql->rows("sis_admission_change_requests"),
            );
        }
        $s->sql->update(
            "sis_admission_change_requests",
            ["area" => "entry_term"],
            ["id" => $id->value],
        );
        $this->expectException(CorruptHistoryException::class);
        $service->listing($f->application, true);
    }

    public function testRelinkedOwnerDoesNotReceiveOriginalRequestAndClosureCreatesNoUpdateForDifferentOwner(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $service = $f->owner();
        $id = EntityId::generate();
        $service->request(
            $f->application,
            $id,
            "program",
            "Original account private request.",
            0,
        );
        $nextOwner = $s->user();
        $a = $s->admissions->application($f->application);
        $s->sql->update(
            "sis_persons",
            ["owner_user_id" => $nextOwner->value],
            ["id" => $a->personId->value],
        );
        try {
            $service->listing($f->application, true);
            self::fail("An old owner retained application access.");
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $s->access->actor = $nextOwner;
        self::assertSame([], $service->listing($f->application, true)["items"]);
        self::assertArrayNotHasKey('correction_pending', $f->casework()->applicant($f->application));
        $s->access->actor = $f->manager;
        self::assertTrue(
            $service->listing($f->application, false)["items"][0][
                "owner_changed"
            ],
        );
        $service->finish(
            $f->application,
            $id,
            false,
            0,
            0,
            "Resolved without messaging the new account.",
        );
        self::assertSame([], $s->sql->rows("sis_admission_updates"));
    }

    public function testApplicantRepliesExcludeCancellationsBeforePagingAndNeverExposeMessagesInGuidance(): void
    {
        $f = $this->fixture();
        $owner = $f->owner();
        $ids = [];
        for ($i = 0; $i < 23; ++$i) {
            $id = EntityId::generate();
            $owner->request($f->application, $id, 'checklist', 'Fictional private question.', 0);
            if ($i % 2 === 0) {
                $owner->finish($f->application, $id, true, 0, 0, 'Fictional cancellation.');
                if ($i === 0) {
                    self::assertArrayNotHasKey('correction_replied', $f->casework()->applicant($f->application));
                }
                continue;
            }
            $ids[] = $id->value;
            $f->sis->access->actor = $f->manager;
            $f->service()->finish($f->application, $id, false, 0, 0, 'Fictional private reply.');
            $f->owner();
        }
        $steps = $f->casework()->applicant($f->application);
        self::assertTrue($steps['correction_replied']);
        self::assertStringNotContainsString('Fictional private', json_encode($steps, JSON_THROW_ON_ERROR));
        $first = $owner->listing($f->application, true, true, repliesOnly: true);
        self::assertTrue($first['replies_only']);
        self::assertCount(10, $first['items']);
        $next = $owner->listing($f->application, true, true, new EntityId($first['next_after']), true);
        self::assertNull($next['next_after']);
        rsort($ids);
        self::assertSame($ids, array_column([...$first['items'], ...$next['items']], 'id'));
        $reference = new EntityId($next['items'][0]['id']);
        self::assertSame($next['items'][0], $owner->thread($f->application, $reference, true)['item']);
        $person = $f->sis->admissions->application($f->application)->personId;
        $nextOwner = $f->sis->user();
        $f->sis->sql->update('sis_persons', ['owner_user_id' => $nextOwner->value], ['id' => $person->value]);
        $f->sis->access->actor = $nextOwner;
        self::assertArrayNotHasKey('correction_replied', $f->casework()->applicant($f->application));
        self::assertSame([], $owner->listing($f->application, true, true, repliesOnly: true)['items']);
        $this->expectException(AccessDeniedException::class);
        $owner->thread($f->application, $reference, true);
    }

    public function testFinishedPagesAndLifetimeLimitAreBoundedWhileExactOriginalRetriesRemainAvailable(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $repository = new \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository(
            $s->sql,
            $s->dropCipher,
        );
        $a = $s->admissions->application($f->application);
        $ids = [];
        for ($i = 0; $i < 99; $i++) {
            $id = EntityId::generate();
            $ids[] = $id->value;
            $record = \Domain\Admissions\AdmissionChangeRequest::create(
                $id,
                $a->id,
                $a->personId,
                $f->owner,
                0,
                "program",
                "Fictional completed follow-up.",
                "2026-08-10T17:00:00Z",
            );
            $record->finish(
                "cancel",
                $f->owner,
                0,
                0,
                "Fictional cancellation.",
                "2026-08-10T17:00:01Z",
            );
            $repository->save($record, null);
        }
        rsort($ids);
        $owner = $f->owner();
        $first = $owner->listing($a->id, true, true);
        self::assertSame(
            array_slice($ids, 0, 10),
            array_column($first["items"], "id"),
        );
        $second = $owner->listing(
            $a->id,
            true,
            true,
            new EntityId($first["next_after"]),
        );
        self::assertSame(
            array_slice($ids, 10, 10),
            array_column($second["items"], "id"),
        );
        $id = EntityId::generate();
        $accepted = $owner->request(
            $a->id,
            $id,
            "entry_term",
            "Fictional hundredth request.",
            0,
        );
        try {
            $owner->request(
                $a->id,
                EntityId::generate(),
                "program",
                "Fictional excess request.",
                0,
            );
            self::fail("The lifetime request limit was bypassed.");
        } catch (ConcurrentModificationException) {
            self::assertSame(100, $repository->count($a->id));
        }
        self::assertSame(
            $accepted,
            $owner->request(
                $a->id,
                $id,
                "entry_term",
                "Fictional hundredth request.",
                0,
            ),
        );
    }

    public function testClosureAuditFailureRollsBackReplyAndOwnerUpdateAndReadAuditFailureReturnsNoDetails(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $id = EntityId::generate();
        $f->owner()->request(
            $f->application,
            $id,
            "program",
            "Fictional request.",
            0,
        );
        $s->access->actor = $f->manager;
        $before = $s->sql->rows("sis_admission_change_requests");
        $audit = new class implements AuditTrail {
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                throw new \RuntimeException(
                    "Fictional required audit failure.",
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        foreach (["finish", "read"] as $operation) {
            try {
                if ($operation === "finish") {
                    $f->service($audit)->finish(
                        $f->application,
                        $id,
                        false,
                        0,
                        0,
                        "Fictional reply.",
                    );
                } else {
                    $f->service($audit)->listing($f->application, false);
                }
                self::fail(
                    "Required audit failure returned private follow-up data.",
                );
            } catch (\RuntimeException $error) {
                self::assertSame(
                    "Fictional required audit failure.",
                    $error->getMessage(),
                );
            }
            self::assertSame(
                $before,
                $s->sql->rows("sis_admission_change_requests"),
            );
            self::assertSame([], $s->sql->rows("sis_admission_updates"));
        }
    }

    public function testSuperAccountProtectionAppliesToTheOriginalOwnerAfterAccountRelinking(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $id = EntityId::generate();
        $f->owner()->request(
            $f->application,
            $id,
            "program",
            "Fictional original owner request.",
            0,
        );
        $a = $s->admissions->application($f->application);
        $replacement = $s->user();
        $s->sql->update(
            "sis_persons",
            ["owner_user_id" => $replacement->value],
            ["id" => $a->personId->value],
        );
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository(
            $s->sql,
        );
        $roles->assign(
            \Domain\Access\Enum\GrantKind::UserRole,
            $f->owner,
            $roles->roleNamed("super")->id,
            true,
        );
        $s->access->actor = $f->manager;
        $s->access->staff = false;
        $s->access->grants = ["sis:admissions:manage"];
        $this->expectException(AccessDeniedException::class);
        $f->service()->listing($f->application, false);
    }
}
