<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\AdmissionChangeRequestFixture;

final class AdmissionAnswerFollowUpTest extends TestCase
{
    private function fixture(bool $form = true): AdmissionChangeRequestFixture
    {
        require_once dirname(__DIR__) . '/Support/AdmissionChangeRequestFixture.php';
        return new AdmissionChangeRequestFixture($form);
    }

    public function testFollowUpAndClosureDoNotOpenAnswersOrChangeFormalFacts(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        self::assertSame(['program', 'entry_term', 'checklist', 'documents', 'answers'], $page['areas']);
        $before = $f->facts();
        $id = new EntityId($page['new_id']);
        $receipt = $owner->request($f->application, $id, 'answers', 'Please clarify my statement.', 0);
        self::assertSame($before, $f->facts());
        self::assertSame([], $s->sql->rows('sis_application_revisions'));
        self::assertFalse($s->applicationRevisionService()->current($f->application, true)['can_revise']);
        self::assertSame('answers', $owner->listing($f->application, true)['items'][0]['area']);
        $s->access->actor = $f->manager;
        $f->service()->finish($f->application, $id, false, 0, 0, 'Please contact admissions to discuss.');
        self::assertSame($before, $f->facts());
        self::assertSame([], $s->sql->rows('sis_application_revisions'));
        $f->owner();
        self::assertSame($receipt, $owner->request($f->application, $id, 'answers', 'Please clarify my statement.', 0));
        self::assertSame(
            'Please contact admissions to discuss.',
            $owner->listing($f->application, true, true)['items'][0]['resolution'],
        );
        self::assertStringNotContainsString(
            'Please clarify',
            json_encode($s->sql->rows('sis_admission_change_requests')),
        );
    }

    public function testReviewedResubmissionRetainsOriginalAnswersAndDoesNotCloseTheFollowUp(): void
    {
        $f = $this->fixture();
        $s = $f->sis;
        $owner = $f->owner();
        $id = EntityId::generate();
        $receipt = $owner->request($f->application, $id, 'answers', 'Please reopen my statement.', 0);
        $original = $s->sql->rows('sis_form_submissions');
        $s->access->actor = $f->manager;
        $revision = $s->applicationRevisionService();
        $revision->commit($f->application, $revision->review($f->application, 'request', [
            'instructions' => 'Please clarify the statement.',
        ], false)['review_token'], false);
        $f->owner();
        self::assertTrue($revision->current($f->application, true)['can_revise']);
        $revision->commit($f->application, $revision->review($f->application, 'submit', [
            'answers' => ['statement' => 'Revised fictional statement.'],
            'reason' => 'Correcting my earlier statement.',
        ], true)['review_token'], true);
        self::assertSame($original, $s->sql->rows('sis_form_submissions'));
        self::assertSame(
            'Original fictional statement.',
            $revision->current($f->application, true, original: true)['answers']['statement'],
        );
        self::assertSame(
            'Revised fictional statement.',
            $revision->current($f->application, true)['answers']['statement'],
        );
        $pending = $owner->listing($f->application, true);
        self::assertSame('requested', $pending['items'][0]['status']);
        self::assertTrue($pending['items'][0]['application_changed']);
        self::assertSame($receipt, $owner->request($f->application, $id, 'answers', 'Please reopen my statement.', 0));
        $s->access->actor = $f->manager;
        try {
            $f->service()->finish($f->application, $id, false, 0, 0, 'Reviewed revised answers.');
            self::fail('An old application revision must not close the follow-up.');
        } catch (ConcurrentModificationException) {
            self::assertSame('requested', $f->service()->listing($f->application, false)['items'][0]['status']);
        }
        $beforeClosure = $f->facts();
        $f->service()->finish(
            $f->application,
            $id,
            false,
            0,
            $pending['application_revision'],
            'Reviewed revised answers.',
        );
        self::assertSame($beforeClosure, $f->facts());
    }

    public function testDirectApplicationsCannotCreateAnswerFollowUps(): void
    {
        $f = $this->fixture(false);
        $owner = $f->owner();
        self::assertSame(
            ['program', 'entry_term', 'checklist', 'documents'],
            $owner->listing($f->application, true)['areas'],
        );
        $before = $f->facts();
        try {
            $owner->request($f->application, EntityId::generate(), 'answers', 'No form exists.', 0);
            self::fail('Direct applications do not have submitted form answers.');
        } catch (ValidationException) {
            self::assertSame([], $f->sis->sql->rows('sis_admission_change_requests'));
            self::assertSame($before, $f->facts());
        }
    }

    public function testAnUnresolvedAnswerFollowUpDoesNotPauseDecisionsAndOriginalRetriesSurviveAcceptance(): void
    {
        $f = $this->fixture();
        $owner = $f->owner();
        $id = EntityId::generate();
        $receipt = $owner->request($f->application, $id, 'answers', 'Please review my statement.', 0);
        $s = $f->sis;
        $s->access->actor = $f->manager;
        $decision = $s->decisionService();
        $decision->commit($f->application, $decision->review(
            $f->application,
            true,
            'Reviewed the retained application.',
        )['review_token']);
        $f->owner();
        self::assertSame('accepted', $owner->listing($f->application, true)['application_status']);
        self::assertSame('requested', $owner->listing($f->application, true)['items'][0]['status']);
        self::assertSame($receipt, $owner->request($f->application, $id, 'answers', 'Please review my statement.', 0));
        $this->expectException(ConcurrentModificationException::class);
        $owner->request($f->application, EntityId::generate(), 'answers', 'Another request.', 1);
    }

    public function testOnlyOneOpenAnswerFollowUpIsAllowedAndCancellationRetainsItsReceipt(): void
    {
        $f = $this->fixture();
        $owner = $f->owner();
        $id = EntityId::generate();
        $receipt = $owner->request($f->application, $id, 'answers', 'Please review my statement.', 0);
        try {
            $owner->request($f->application, EntityId::generate(), 'answers', 'A duplicate request.', 0);
            self::fail('Only one open follow-up per area is allowed.');
        } catch (ConcurrentModificationException) {
            self::assertCount(1, $owner->listing($f->application, true)['items']);
        }
        $before = $f->facts();
        self::assertSame('cancelled', $owner->finish($f->application, $id, true, 0, 0, 'No longer needed.')['status']);
        self::assertSame($before, $f->facts());
        self::assertSame($receipt, $owner->request($f->application, $id, 'answers', 'Please review my statement.', 0));
        $owner->request($f->application, EntityId::generate(), 'answers', 'A later request.', 0);
        self::assertCount(1, $owner->listing($f->application, true)['items']);
    }

    public function testAnAnswerFollowUpDoesNotGrantStaffPermissionToReopenAnswers(): void
    {
        $f = $this->fixture();
        $f->owner()->request($f->application, EntityId::generate(), 'answers', 'Please review my answers.', 0);
        $s = $f->sis;
        $s->access->actor = $f->manager;
        $s->access->staff = false;
        $s->access->grants = ['sis:admissions:manage'];
        self::assertSame('answers', $f->service()->listing($f->application, false)['items'][0]['area']);
        $this->expectException(AccessDeniedException::class);
        $s->applicationRevisionService()->review($f->application, 'request', ['instructions' => 'Reopen.'], false);
    }
}
