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

    public function testRequestsCloseAfterADecisionAndOnlyTheOwnerOrAdmissionsStaffCanReadThem(): void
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
        $this->s->access->staff = true;
        $decisions = $this->s->decisionService();
        $decisions->commit($this->application, $decisions->review($this->application, true, 'Fictional decision.')['review_token']);
        $page = $this->asOwner()->listing($this->application, true);
        self::assertFalse($page['can_request']);
        self::assertSame('decided', $page['unavailable']);
        $revision = $page['application_revision'];
        try {
            $this->asStaff()->resolve($this->application, $id, 'approve', 0, $revision, 'Checked.', 'Mexico', EntityId::generate());
            self::fail('An answer changed after the decision.');
        } catch (ValidationException) {
            self::assertSame('Canada', $this->answers()['country']);
        }
        $this->asStaff()->resolve($this->application, $id, 'decline', 0, $revision, 'The decision has been recorded.');
        self::assertSame('declined', $this->asOwner()->listing($this->application, true, true)['items'][0]['status']);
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
