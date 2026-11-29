<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlNotificationEmailRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\NotificationEmailFixture;

final class NotificationEmailSourcesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        foreach (['NotificationEmail', 'StandingUpdates', 'AdvisingUpdates', 'Transcript'] as $fixture) {
            require_once dirname(__DIR__) . '/Support/' . $fixture . 'Fixture.php';
        }
    }

    /** Explicit current consent fixture. Genuine proof/opt-in and actual transport are qualified separately. */
    private function consent(\SisFixture $s, EntityId $person, EntityId $owner): SqlNotificationEmailRepository
    {
        $records = new SqlNotificationEmailRepository($s->sql);
        $records->savePreferences($person, 0, [
            'owner_user_id' => $owner->value, 'enabled' => 1, 'sealed_binding' => 'fictional-consent-fixture',
        ]);
        return $records;
    }

    private function source(SqlNotificationEmailRepository $records, \SisFixture $s, string $kind): array
    {
        $jobs = $s->sql->rows('sis_notification_emails', ['source_kind' => $kind]);
        self::assertCount(1, $jobs);
        self::assertSame(
            ['id' => $jobs[0]['notice_id'], 'revision' => (int) $jobs[0]['notice_revision']],
            $records->source($jobs[0])
        );
        return $jobs[0];
    }

    public function testAcceptedEnrollmentAndFinalGradeQueueInTheirOwnTransactionAndRetriesStaySilent(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $s = $f->sis;
        $s->access->staff = true;
        $section = $s->section(20, 0, $f->email->owner);
        $enrollment = $s->service->register($f->student->id, $section->id, true);
        $job = $this->source($f->records, $s, 'enrollment');
        $enrollments = new \Infrastructure\Persistence\Repository\SqlEnrollmentUpdatesRepository($s->sql);
        $enrollments->markRead($f->email->owner, new EntityId($job['notice_id']), '2026-08-10T17:00:00Z');
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        $s->gradeScale([['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
            'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true]]);
        $ledger = $s->academicCredits();
        $choices = $ledger->choices($f->student->id, $section->id, $enrollment->id);
        $review = $ledger->review(
            $f->student->id,
            $section->id,
            $enrollment->id,
            new EntityId($choices['items'][0]['id']),
            0,
            reason: 'Fictional grade publication.'
        );
        $receipt = $ledger->commit($f->student->id, $section->id, $review['review_token']);
        $job = $this->source($f->records, $s, 'grades');
        (new \Infrastructure\Persistence\Repository\SqlAcademicUpdatesRepository($s->sql))->delete(
            $f->email->owner,
            $f->email->person,
            new EntityId($job['notice_id']),
        );
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
        self::assertSame($receipt, $ledger->commit($f->student->id, $section->id, $review['review_token']));
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
    }

    public function testAdvisingResponseCancelsOpenEmailAndClosureQueuesOnlyTheNewOutcome(): void
    {
        $f = new \Tests\Support\AdvisingUpdatesFixture();
        $records = $this->consent($f->sis, $f->person, $f->owner);
        $checkin = EntityId::generate();
        $f->record($checkin);
        $this->source($records, $f->sis, 'advising');
        $f->asOwner();
        $f->checkins()->act($f->student, $f->pursuit, 'owner', $checkin, 'respond', 0, 'Fictional response.');
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        $f->asStaff();
        $f->checkins()->act($f->student, $f->pursuit, 'staff', $checkin, 'close', 1, 'Fictional closure.');
        $job = $this->source($records, $f->sis, 'advising');
        self::assertSame(2, (int) $job['notice_revision']);
        $f->repository->markRead($f->owner, new EntityId($job['notice_id']), '2026-08-10T17:00:00Z');
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
    }

    public function testStandingPublicationQueuesOneReferenceAndReadCancelsWithoutAlteringFacts(): void
    {
        $f = new \Tests\Support\StandingUpdatesFixture();
        $records = $this->consent($f->sis, $f->student->personId, $f->owner);
        $review = $f->review();
        $f->commit($review);
        $job = $this->source($records, $f->sis, 'standing');
        $facts = $f->sis->sql->rows('sis_history_events');
        (new \Infrastructure\Persistence\Repository\SqlStandingUpdatesRepository($f->sis->sql))->markRead(
            $f->owner,
            new EntityId($job['notice_id']),
            '2026-08-10T17:00:00Z',
        );
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        $f->commit($review);
        self::assertSame([], $f->sis->sql->rows('sis_notification_emails'));
        self::assertSame($facts, $f->sis->sql->rows('sis_history_events'));
    }

    public function testPreparedTranscriptQueuesOnlyAfterAcceptanceAndPersonalDeletionCancelsMail(): void
    {
        $t = new \TranscriptFixture();
        $request = $t->request();
        $source = $t->repository->request($request);
        $owner = new EntityId($source['owner_user_id']);
        $student = $t->sis->admissions->student(new EntityId($source['student_id']));
        $records = $this->consent($t->sis, $student->personId, $owner);
        $renderer = $this->createStub(\Domain\Transcript\Service\TranscriptDocumentRenderer::class);
        $renderer->method('html')->willReturn('<p>Fictional transcript.</p>');
        $renderer->method('pdf')->willReturn('%PDF-1.4 Fictional transcript.');
        $service = $t->service($renderer);
        $review = $service->review($request);
        self::assertSame([], $t->sis->sql->rows('sis_notification_emails'));
        $document = new EntityId($review['operation_id']);
        $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $job = $this->source($records, $t->sis, 'transcript');
        (new \Infrastructure\Persistence\Repository\SqlTranscriptUpdatesRepository($t->sis->sql))->delete(
            $owner,
            $student->personId,
            new EntityId($job['notice_id']),
        );
        self::assertSame([], $t->sis->sql->rows('sis_notification_emails'));
        $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        self::assertSame([], $t->sis->sql->rows('sis_notification_emails'));
    }

    public function testWaitlistRemovalQueuesItsAcceptedOutcomeAndReadCancelsDelivery(): void
    {
        $f = new NotificationEmailFixture();
        $f->enable();
        $s = $f->sis;
        $s->access->staff = true;
        $section = $s->section(1, 0);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $waitlists = $s->waitlists();
        $policy = $waitlists->reviewPolicy(
            $section->id,
            (new \Domain\Registration\Waitlist\WaitlistPolicy(true, 50))->describe(),
            0,
            'Fictional policy.'
        );
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($policy['operation_id']),
            $policy['policy'],
            $policy['version'],
            $policy['reason'],
            $policy['review_token']
        );
        foreach (['requested', 'removed'] as $action) {
            $review = $waitlists->review(
                $f->student->id,
                $section->id,
                $action,
                true,
                isset($joined) ? new EntityId($joined['entry_id']) : null,
                $action === 'removed' ? 'Fictional removal.' : null
            );
            $joined = $waitlists->confirm(
                $f->student->id,
                $section->id,
                new EntityId($review['operation_id']),
                $action,
                true,
                $review['revision'],
                $review['review_token'],
                $review['reason']
            );
        }
        $job = $this->source($f->records, $s, 'waitlist');
        (new \Infrastructure\Persistence\Repository\SqlRegistrationUpdatesRepository($s->sql))->markRead(
            $f->email->owner,
            new EntityId($job['notice_id']),
            '2026-08-10T17:00:00Z',
        );
        self::assertSame([], $s->sql->rows('sis_notification_emails'));
    }
}
