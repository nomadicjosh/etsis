<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Admissions\Service\ApplicationAnswerCorrectionService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationAnswerCorrectionRepository;
use PHPUnit\Framework\TestCase;

final class ApplicationAnswerCorrectionTest extends TestCase
{
    private \SisFixture $s;
    private EntityId $owner;
    private EntityId $manager;
    private EntityId $application;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/AcademicCalendarFixture.php';
        $this->s = $s = new \SisFixture();
        $this->manager = $s->access->actor;
        $this->owner = $s->user();
        $person = $s->legacyPerson($this->owner, 'Prospect', 'Fictional');
        $calendar = new \AcademicCalendarFixture($s);
        $calendar->type();
        $year = $calendar->year(2027);
        $term = new EntityId($s->sql->rows('sis_term_calendar', ['academic_year_id' => $year['id']], 1)[0]['id']);
        $forms = new \Domain\Admissions\Service\ApplicationFormService(
            new \Infrastructure\Persistence\Repository\SqlApplicationFormRepository($s->sql),
            $s->admissionsService(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->submissionService(),
        );
        $form = $forms->save(null, $s->program, 'Fictional application', [
            ['key' => 'statement', 'label' => 'Statement', 'type' => 'textarea', 'required' => true],
            ['key' => 'country', 'label' => 'Country', 'type' => 'select', 'options' => ['Canada', 'Mexico']],
            ['key' => 'start_date', 'label' => 'Preferred start', 'type' => 'date'],
            ['key' => 'dependents', 'label' => 'Dependents', 'type' => 'number',
                'settings' => ['min_value' => 0, 'max_value' => 12]],
            ['key' => 'transfer', 'label' => 'Transfer applicant?', 'type' => 'checkbox'],
            ['key' => 'college', 'label' => 'Previous college', 'type' => 'text', 'required' => true,
                'show_when' => ['condition' => 'AND', 'rules' => [
                    ['id' => 'transfer', 'operator' => 'equal', 'value' => true],
                ]]],
        ], null);
        $forms->publish($form->id, 0);
        $this->application = $forms->submit(EntityId::generate(), $form->id, $person->id, $term, [
            'statement' => 'Original fictional statement.',
            'country' => 'Canada',
            'start_date' => '2027-01-15',
            'dependents' => 1,
            'transfer' => false,
        ]);
    }

    private function service(): ApplicationAnswerCorrectionService
    {
        $s = $this->s;
        return new ApplicationAnswerCorrectionService(
            new SqlApplicationAnswerCorrectionRepository($s->sql, $s->dropCipher),
            $s->admissions,
            $s->decisionLedger(),
            $s->applicationRevisionService(),
            $s->access,
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlApplicationDecisionReviewRepository($s->sql, $s->dropCipher),
        );
    }

    private function asOwner(): ApplicationAnswerCorrectionService
    {
        $this->s->access->actor = $this->owner;
        return $this->service();
    }

    private function asStaff(): ApplicationAnswerCorrectionService
    {
        $this->s->access->actor = $this->manager;
        return $this->service();
    }

    private function answers(bool $original = false): array
    {
        return $this->s->applicationRevisionService()->current($this->application, false, original: $original)['answers'];
    }

    /** @param list<string> $grants */
    private function grant(array $grants): void
    {
        $this->s->access->staff = false;
        $this->s->access->grants = $grants;
    }

    public function testApplicantRequestsAnyAnswerTypeAndStaffApprovalKeepsTheOriginalInHistory(): void
    {
        $owner = $this->asOwner();
        $page = $owner->listing($this->application, true);
        self::assertTrue($page['can_request']);
        self::assertSame(
            ['statement', 'country', 'start_date', 'dependents', 'transfer'],
            array_column($page['questions'], 'key'),
        );
        $events = count($this->s->sql->rows('sis_history_events'));
        $requests = [
            'statement' => 'Corrected fictional statement.',
            'country' => 'Mexico',
            'start_date' => '2027-02-01',
            'dependents' => 2,
        ];
        $ids = [];
        foreach ($requests as $field => $value) {
            $ids[$field] = EntityId::generate();
            $receipt = $owner->request($this->application, $ids[$field], $field, $value, 'I entered it wrongly.', 0);
            self::assertSame('requested', $receipt['status']);
        }
        self::assertSame($events, count($this->s->sql->rows('sis_history_events')));
        self::assertSame('Original fictional statement.', $this->answers()['statement']);
        self::assertSame(
            array_keys($requests),
            array_reverse(array_column($owner->listing($this->application, true)['items'], 'field')),
        );
        // Same reference and wording returns the original receipt instead of a second request.
        self::assertSame(
            $receipt,
            $owner->request($this->application, $ids['dependents'], 'dependents', 2, 'I entered it wrongly.', 0),
        );

        $staff = $this->asStaff();
        $page = $staff->listing($this->application, false);
        self::assertTrue($page['can_decide']);
        $item = $page['items'][array_search('country', array_column($page['items'], 'field'), true)];
        self::assertSame(['Canada', 'Mexico'], [$item['original'], $item['proposed']]);
        $approved = $staff->resolve(
            $this->application,
            $ids['country'],
            'approve',
            0,
            0,
            'Corrected after checking the applicant\'s documents.',
            'Mexico',
            EntityId::generate(),
        );
        self::assertSame('approved', $approved['status']);
        self::assertSame('Mexico', $this->answers()['country']);
        self::assertSame('Canada', $this->answers(true)['country']);
        self::assertSame($events + 1, count($this->s->sql->rows('sis_history_events')));
        $history = $this->s->applicationRevisionService()->current($this->application, false);
        self::assertCount(1, $history['versions']);

        // Staff may record a different final value; the stale application revision is refused first.
        try {
            $staff->resolve($this->application, $ids['dependents'], 'approve', 0, 0, 'Checked.', 3, EntityId::generate());
            self::fail('A stale application revision was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame(1, $this->answers()['dependents']);
        }
        $staff->resolve($this->application, $ids['dependents'], 'approve', 0, 1, 'Checked records.', 3, EntityId::generate());
        self::assertSame(3, $this->answers()['dependents']);
        $staff->resolve($this->application, $ids['statement'], 'decline', 0, 2, 'Your original statement stands.');
        self::assertSame('Original fictional statement.', $this->answers()['statement']);

        $closed = $this->asOwner()->listing($this->application, true, true)['items'];
        $byField = array_column($closed, null, 'field');
        self::assertSame(3, $byField['dependents']['final_value']);
        self::assertSame('Checked records.', $byField['dependents']['reply']);
        self::assertSame('declined', $byField['statement']['status']);
        self::assertSame('Your original statement stands.', $byField['statement']['reply']);
        self::assertArrayNotHasKey('by', $byField['dependents']);
        self::assertSame('Original fictional statement.', $this->answers(true)['statement']);
        self::assertSame(1, $this->answers(true)['dependents']);
    }

    public function testProposedAnswersFollowTheSubmittedQuestionRules(): void
    {
        $owner = $this->asOwner();
        $cases = [
            ['country', 'Atlantis'],
            ['dependents', 40],
            ['dependents', '2'],
            ['start_date', '2027-02-30'],
            ['statement', null],
            ['country', 'Canada'],
            ['college', 'Fictional College'],
            ['transfer', true],
            ['unknown', 'x'],
        ];
        foreach ($cases as [$field, $value]) {
            try {
                $owner->request($this->application, EntityId::generate(), $field, $value, 'Fictional reason.', 0);
                self::fail("Accepted {$field}.");
            } catch (ValidationException $error) {
                self::assertNotSame([], $error->errors);
            }
        }
        self::assertSame([], $this->s->sql->rows('sis_application_answer_corrections'));
        // Clearing an optional answer is allowed.
        $owner->request($this->application, EntityId::generate(), 'start_date', '', 'No preference.', 0);
        self::assertSame(['start_date'], $owner->listing($this->application, true)['open_fields']);
    }

    public function testOneOpenRequestPerQuestionAndTheApplicantCanCancelIt(): void
    {
        $owner = $this->asOwner();
        $id = EntityId::generate();
        $owner->request($this->application, $id, 'country', 'Mexico', 'Fictional reason.', 0);
        try {
            $owner->request($this->application, EntityId::generate(), 'country', 'Mexico', 'Again.', 0);
            self::fail('A second open request for the same question was accepted.');
        } catch (ValidationException) {
            self::assertCount(1, $this->s->sql->rows('sis_application_answer_corrections'));
        }
        $owner->request($this->application, EntityId::generate(), 'dependents', 2, 'Fictional reason.', 0);
        $cancelled = $owner->resolve($this->application, $id, 'cancel', 0, 0, 'Not needed after all.');
        self::assertSame('cancelled', $cancelled['status']);
        self::assertSame($cancelled, $owner->resolve($this->application, $id, 'cancel', 0, 0, 'Not needed after all.'));
        $owner->request($this->application, EntityId::generate(), 'country', 'Mexico', 'Fictional reason.', 0);
        try {
            $this->asStaff()->resolve($this->application, $id, 'decline', 0, 0, 'Already cancelled.');
            self::fail('A closed request was declined.');
        } catch (ConcurrentModificationException) {
            self::assertSame('Canada', $this->answers()['country']);
        }
    }

    public function testOnlyTheOwnerOrAdmissionsStaffCanReadRequestsAndApprovalNeedsTheAmendmentDuty(): void
    {
        $owner = $this->asOwner();
        $id = EntityId::generate();
        $owner->request($this->application, $id, 'country', 'Mexico', 'Fictional reason.', 0);
        $stranger = $this->s->user();
        $this->s->access->actor = $stranger;
        $this->grant([]);
        foreach ([fn() => $this->service()->listing($this->application, true), fn() => $this->service()->listing($this->application, false)] as $read) {
            try {
                $read();
                self::fail('Another account read the answer correction requests.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        // Admissions readers can decline but cannot approve without the amendment duty.
        $this->s->access->actor = $this->manager;
        $this->grant(['sis:admissions:manage']);
        $page = $this->service()->listing($this->application, false);
        self::assertFalse($page['can_decide']);
        try {
            $this->service()->resolve($this->application, $id, 'approve', 0, 0, 'Checked.', 'Mexico', EntityId::generate());
            self::fail('Approval needed no amendment duty.');
        } catch (AccessDeniedException) {
            self::assertSame('Canada', $this->answers()['country']);
        }
        $this->asStaff()->resolve($this->application, $id, 'decline', 0, 0, 'Fictional reply.');
        self::assertSame('declined', $this->asOwner()->listing($this->application, true, true)['items'][0]['status']);
    }

    private function decide(bool $accept): void
    {
        $this->s->access->actor = $this->manager;
        $this->s->access->staff = true;
        $decisions = $this->s->decisionService();
        $decisions->commit(
            $this->application,
            $decisions->review($this->application, $accept, 'Fictional decision.')['review_token'],
        );
    }

    /** @return array{status: string, version: int, decision_id: ?string} */
    private function outcome(): array
    {
        $a = $this->s->admissions->application($this->application);
        return ['status' => $a->status->value, 'version' => $a->version,
            'decision_id' => $this->s->decisionLedger()->current($a)['decision_id']];
    }

    /** Applicant asks, staff approve; returns the staff listing afterwards. */
    private function correctAfterDecision(string $field, mixed $value): array
    {
        $id = EntityId::generate();
        $revision = $this->asOwner()->listing($this->application, true)['application_revision'];
        $this->asOwner()->request($this->application, $id, $field, $value, 'Fictional reason.', $revision);
        $this->asStaff()->resolve(
            $this->application,
            $id,
            'approve',
            0,
            $revision,
            'Checked against fictional records.',
            $value,
            EntityId::generate(),
        );
        return $this->asStaff()->listing($this->application, false);
    }

    public function testApprovalAfterAdmissionOpensOneDecisionReviewAndNeverChangesTheDecision(): void
    {
        $this->decide(true);
        $before = $this->outcome();
        self::assertSame('accepted', $before['status']);
        $owner = $this->asOwner()->listing($this->application, true);
        self::assertTrue($owner['can_request']);
        self::assertArrayHasKey('decision_review', $owner);
        self::assertNull($owner['decision_review']);
        self::assertNull($this->asStaff()->listing($this->application, false)['decision_review']);

        $page = $this->correctAfterDecision('country', 'Mexico');
        self::assertSame('Mexico', $this->answers()['country']);
        self::assertSame('Canada', $this->answers(true)['country']);
        self::assertSame($before, $this->outcome());
        $review = $page['decision_review'];
        self::assertSame('accepted', $review['decision_status']);
        self::assertSame([['country', 'Canada', 'Mexico']], array_map(
            static fn(array $item): array => [$item['field'], $item['at_decision'], $item['corrected']],
            $review['items'],
        ));
        self::assertSame('Country', $review['items'][0]['label']);
        // The applicant never sees the office flag.
        self::assertNull($this->asOwner()->listing($this->application, true)['decision_review']);

        // A second correction joins the same open flag; a repeated question keeps its answer at the decision.
        $page = $this->correctAfterDecision('dependents', 3);
        $page = $this->correctAfterDecision('country', 'Canada');
        self::assertSame($review['id'], $page['decision_review']['id']);
        self::assertSame(2, $page['decision_review']['version']);
        self::assertSame(
            [['country', 'Canada', 'Mexico'], ['dependents', 1, 3], ['country', 'Canada', 'Canada']],
            array_map(
                static fn(array $item): array => [$item['field'], $item['at_decision'], $item['corrected']],
                $page['decision_review']['items'],
            ),
        );
        self::assertCount(1, $this->s->sql->rows('sis_application_decision_reviews'));
        self::assertSame($before, $this->outcome());

        $queue = new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository(
            $this->s->sql,
            $this->s->dropCipher,
        );
        $rows = $queue->queue(null, false, false, '2027-01-01', null);
        self::assertSame($this->application->value, $rows[0]['application_id']);
        self::assertSame(1, (int) $rows[0]['requests_pending']);

        $staff = $this->asStaff();
        try {
            $staff->keepDecision($this->application, new EntityId($review['id']), 2, '   ');
            self::fail('A decision was kept without a reason.');
        } catch (ValidationException) {
            self::assertSame('open', $this->s->sql->rows('sis_application_decision_reviews')[0]['status']);
        }
        try {
            $staff->keepDecision($this->application, new EntityId($review['id']), 1, 'Fictional reason.');
            self::fail('A stale review was kept.');
        } catch (ConcurrentModificationException) {
            self::assertSame('open', $this->s->sql->rows('sis_application_decision_reviews')[0]['status']);
        }
        $this->grant(['sis:admissions:manage', 'sis:admissions:amend']);
        self::assertFalse($this->service()->listing($this->application, false)['can_keep_decision']);
        try {
            $this->service()->keepDecision($this->application, new EntityId($review['id']), 2, 'Fictional reason.');
            self::fail('A decision was kept without the decision-correction duty.');
        } catch (AccessDeniedException) {
            self::assertSame('open', $this->s->sql->rows('sis_application_decision_reviews')[0]['status']);
        }
        $this->s->access->staff = true;
        $this->s->access->grants = [];
        $kept = $staff->keepDecision($this->application, new EntityId($review['id']), 2, 'Corrections do not affect the fictional decision.');
        self::assertSame('kept', $kept['status']);
        self::assertSame($kept, $staff->keepDecision(
            $this->application,
            new EntityId($review['id']),
            2,
            'Corrections do not affect the fictional decision.',
        ));
        self::assertNull($this->asStaff()->listing($this->application, false)['decision_review']);
        self::assertSame([], $queue->queue(null, false, false, '2027-01-01', null));
        self::assertSame($before, $this->outcome());
        $stored = json_encode([
            $this->s->sql->rows('sis_application_decision_reviews'),
            $this->s->sql->rows('sis_audit'),
        ]);
        foreach (['Corrections do not affect', 'Mexico'] as $secret) {
            self::assertStringNotContainsString($secret, (string) $stored);
        }

        // A later correction after a kept review opens a new flag whose answer at the decision is unchanged.
        $page = $this->correctAfterDecision('country', 'Mexico');
        self::assertNotSame($review['id'], $page['decision_review']['id']);
        self::assertSame('Canada', $page['decision_review']['items'][0]['at_decision']);
        self::assertSame($before, $this->outcome());
    }

    public function testNoReviewOpensBeforeADecisionAndALaterDecisionClosesAnOpenReview(): void
    {
        $this->correctAfterDecision('country', 'Mexico');
        self::assertSame([], $this->s->sql->rows('sis_application_decision_reviews'));
        $this->decide(false);
        self::assertSame('rejected', $this->outcome()['status']);
        $page = $this->correctAfterDecision('dependents', 4);
        self::assertSame('rejected', $page['decision_review']['decision_status']);
        self::assertSame(1, $page['decision_review']['items'][0]['at_decision']);
        self::assertSame('rejected', $this->outcome()['status']);
        // Recording a later decision answers the review; it is never answered by changing the decision itself.
        $this->s->access->staff = true;
        $corrections = $this->s->correctionService();
        $review = $corrections->review($this->application, true, 'Fictional reconsideration.');
        $corrections->commit($this->application, $review['review_token']);
        self::assertSame('accepted', $this->outcome()['status']);
        self::assertSame('superseded', $this->s->sql->rows('sis_application_decision_reviews')[0]['status']);
        self::assertNull($this->asStaff()->listing($this->application, false)['decision_review']);
    }

    public function testCorrectionAfterMatriculationLeavesTheStudentRecordAndMatriculationIntact(): void
    {
        $this->decide(true);
        $student = $this->s->matriculate($this->application);
        $snapshot = fn(): array => [
            $this->s->sql->rows('sis_students'),
            $this->s->sql->rows('sis_student_programs'),
            $this->s->sql->rows('sis_persons'),
        ];
        $before = [$snapshot(), $this->outcome()];
        self::assertSame('matriculated', $before[1]['status']);
        $page = $this->correctAfterDecision('statement', 'Corrected fictional statement after matriculation.');
        self::assertSame('Corrected fictional statement after matriculation.', $this->answers()['statement']);
        self::assertSame('matriculated', $page['decision_review']['decision_status']);
        self::assertSame($before, [$snapshot(), $this->outcome()]);
        // The admissions history still verifies against the matriculation bound to the accepted version.
        $this->s->decisionLedger()->verify($this->s->admissions->application($this->application));
        self::assertSame($student->id->value, $this->s->sql->rows('sis_students')[0]['id']);
    }

    public function testAnAdmissionsUpdateForAReplyPointsToThatAnswerCorrection(): void
    {
        $s = $this->s;
        $casework = new \Domain\Admissions\Service\AdmissionCaseworkService(
            new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository($s->sql, $s->dropCipher),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $s->sql,
                $s->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
            ),
            $s->access,
            new \Infrastructure\Persistence\SqlActorDirectory($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository($s->sql),
            $s->admissionPolicy(),
            $s->decisionLedger(),
            $s->feeClearance(),
            $s->withdrawalRepository(),
            $s->applicationRevisions(),
            new \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository($s->sql, $s->dropCipher),
            new SqlApplicationAnswerCorrectionRepository($s->sql, $s->dropCipher),
        );
        $owner = $this->asOwner();
        $first = EntityId::generate();
        $second = EntityId::generate();
        $owner->request($this->application, $first, 'country', 'Mexico', 'Fictional reason.', 0);
        $owner->request($this->application, $second, 'dependents', 2, 'Fictional reason.', 0);
        $this->s->access->actor = $this->owner;
        self::assertArrayNotHasKey('answer_correction_replied', $casework->applicant($this->application));
        $owner->resolve($this->application, $second, 'cancel', 0, 0, 'Not needed.');
        self::assertArrayNotHasKey('answer_correction_replied', $casework->applicant($this->application));
        $this->asStaff()->resolve($this->application, $first, 'decline', 0, 0, 'Fictional reply.');
        self::assertCount(1, $s->sql->rows('sis_admission_updates'));
        $this->s->access->actor = $this->owner;
        self::assertSame($first->value, $casework->applicant($this->application)['answer_correction_replied']);
    }

    public function testOpenRequestsJoinTheFollowUpQueueAndWaitWhileStaffAskForRevisedAnswers(): void
    {
        $queue = new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository(
            $this->s->sql,
            $this->s->dropCipher,
        );
        self::assertSame([], $queue->queue(null, false, false, '2027-01-01', null));
        $this->asOwner()->request($this->application, EntityId::generate(), 'country', 'Mexico', 'Fictional.', 0);
        $rows = $queue->queue(null, false, false, '2027-01-01', null);
        self::assertSame($this->application->value, $rows[0]['application_id']);
        self::assertSame(1, (int) $rows[0]['requests_pending']);

        $this->s->access->actor = $this->manager;
        $revisions = $this->s->applicationRevisionService();
        $revisions->commit($this->application, $revisions->review($this->application, 'request', [
            'instructions' => 'Please revise your fictional statement.',
        ], false)['review_token'], false);
        $page = $this->asOwner()->listing($this->application, true);
        self::assertFalse($page['can_request']);
        self::assertSame('revision_requested', $page['unavailable']);
        self::assertFalse($this->asStaff()->listing($this->application, false)['can_decide']);
    }

    public function testPrivateWordingAndAnswersStayOutOfStorageAndAuditColumns(): void
    {
        $this->asOwner()->request(
            $this->application,
            EntityId::generate(),
            'statement',
            'Fictional private replacement statement.',
            'Fictional private reason.',
            0,
        );
        $stored = json_encode($this->s->sql->rows('sis_application_answer_corrections'));
        $audit = json_encode($this->s->sql->rows('sis_audit'));
        foreach (['Fictional private', 'Original fictional statement'] as $secret) {
            self::assertStringNotContainsString($secret, $stored);
            self::assertStringNotContainsString($secret, (string) $audit);
        }
    }
}
