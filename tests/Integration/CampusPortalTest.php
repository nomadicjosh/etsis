<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use DomainException;
use InvalidArgumentException;
use Tests\Support\StudentRegistrationJourneySetup;
use Domain\Finance\ValueObject\AccountId;
use Domain\Gradebook\GradeDefinition;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class CampusPortalTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    public function testTermSearchIncludesOnlyMatchingPublicChoicesAcrossBoundedPages(): void
    {
        $campus = new CampusFixture();
        for ($year = 2000; $year < 2021; ++$year) {
            $campus->sis->sql->insert('sis_terms', [
                'id' => EntityId::generate()->value,
                'code' => $year . '_SP',
                'starts_on' => $year . '-01-01',
                'ends_on' => $year . '-05-30',
                'add_drop_ends_on' => $year . '-01-15',
            ]);
        }
        $first = $campus->service->searchTerms(' sp ');
        self::assertCount(20, $first['items']);
        self::assertSame(['id', 'code'], array_keys($first['items'][0]));
        self::assertSame($first['items'][19]['id'], $first['next_after']);
        $last = $campus->service->searchTerms('SP', new EntityId($first['next_after']));
        self::assertCount(1, $last['items']);
        self::assertNull($last['next_after']);
        self::assertNotContains($last['items'][0]['id'], array_column($first['items'], 'id'));
        self::assertSame([], $campus->service->searchTerms('%')['items']);
        self::assertSame([], $campus->service->searchTerms('_FA')['items']);
        $this->expectException(InvalidArgumentException::class);
        $campus->service->searchTerms(' ');
    }

    public function testProgramsAndPublishedNewsCanBeReadBeyondTheirFirstBoundedPage(): void
    {
        $c = new CampusFixture();
        for ($index = 0; $index < 104; $index++) {
            $c->sis->sql->insert('sis_programs', ['id' => EntityId::generate()->value,
                'code' => 'P.' . $index, 'title' => 'Fictional program ' . $index]);
        }
        $first = $c->service->programs();
        self::assertCount(100, $first['items']);
        $second = $c->service->programs('', new EntityId($first['next_after']));
        self::assertCount(5, $second['items']);
        self::assertCount(1, $c->service->programs('P.103')['items']);
        self::assertCount(1, $c->service->programs($second['items'][0]['id'])['items']);
        self::assertSame([], $c->service->programs('%')['items']);
        for ($index = 0; $index < 25; $index++) {
            $id = $c->content->save(null, 'news', 'fixture-' . $index, 'News ' . $index, 'Fictional content', 'public', null);
            $c->publish($id, true, 0);
        }
        $news = $c->service->news();
        self::assertCount(24, $news);
        self::assertCount(1, $c->service->news(false, new EntityId($news[23]['id'])));
    }

    public function testCampusUpdatesAreSummariesAndOpeningOneRechecksCurrentPublicationAndOwner(): void
    {
        $campus = new CampusFixture();
        $student = $campus->sis->student();
        $body = str_repeat('Fictional notice. ', 20) . 'Only in the current detail.';
        $id = $campus->content->save(null, 'news', 'owner-news', 'Campus update', $body, 'campus', null);
        $campus->publish($id, true, 0);
        $page = $campus->service->campusNews();
        self::assertSame($student->personId->value, $page['person_id']);
        self::assertSame(['id', 'code', 'title', 'excerpt'], array_keys($page['items'][0]));
        self::assertStringNotContainsString('Only in the current detail.', json_encode($page));
        $opened = $campus->service->campusArticle('owner-news', $student->personId);
        self::assertSame($id->value, $opened['id']);
        self::assertSame($body, $opened['content']);
        self::assertArrayNotHasKey('content_html', $opened);
        foreach (['campusNews', 'campusArticle'] as $method) {
            try {
                $campus->service->$method($method === 'campusNews' ? null : 'owner-news', EntityId::generate());
                self::fail('A stale campus update reader switched owners.');
            } catch (AccessDeniedException) {
                self::assertSame($page, $campus->service->campusNews());
            }
        }
        $campus->publish($id, false, 1);
        self::assertSame([], $campus->service->campusNews()['items']);
        $this->expectException(RecordNotFoundException::class);
        $campus->service->campusArticle('owner-news', $student->personId);
    }

    public function testPublicNewsRequiresExplicitAudienceAndPublicationAndEditsReturnToDraft(): void
    {
        $c = new CampusFixture();
        $public = $c->content->save(null, 'news', 'public-news', 'Welcome', 'Fictional public update', 'public', null);
        $campus = $c->content->save(null, 'news', 'campus-news', 'Campus', 'Fictional campus update', 'campus', null);
        $old = $c->posts->create('news', 'legacy-news', 'Existing content', 'Campus content stays private.');
        self::assertSame([], $c->service->publicData()['news']);
        foreach ([$public, $campus, $old->id] as $id) {
            $c->publish($id, true, 0);
        }
        self::assertSame(['public-news'], array_column($c->service->publicData()['news'], 'code'));
        self::assertCount(3, $c->repository->news($c->sis->access->actor));
        self::assertSame('Welcome', $c->service->article('public-news')['title']);
        try {
            $c->service->article('campus-news');
            self::fail('Private article escaped its audience.');
        } catch (RecordNotFoundException) {
            self::assertTrue(true);
        }
        $c->content->save($public, 'news', 'public-news', 'Updated title', 'An edited draft', 'public', 1);
        self::assertSame([], $c->service->publicData()['news']);
        self::assertSame(2, $c->content->get($public)['version']);
        $c->publish($public, true, 2);
        self::assertSame('Updated title', $c->service->article('public-news')['title']);
        $this->expectException(ConcurrentModificationException::class);
        $c->content->save($public, 'news', 'public-news', 'Stale edit', 'Old draft', 'campus', 1);
    }

    public function testContentOwnershipAndPublicationPermissionAreEnforced(): void
    {
        $c = new CampusFixture();
        $id = $c->content->save(null, 'news', 'owned-news', 'A title', 'A story', 'campus', null);
        $c->sis->access->actor = $c->sis->user();
        $c->sis->access->staff = false;
        $c->sis->access->grants = ['sis:portal:manage'];
        $this->expectException(AccessDeniedException::class);
        $c->content->get($id);
    }

    public function testPublicCatalogPreservesPunctuationAndDoesNotExposeStudentOrFacultyIdentity(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $section = $f->section();
        $f->sql->update('sis_courses', ['code' => 'MATH.101', 'title' => 'Algebra'], ['id' => $section->courseId->value]);
        $f->sql->update('sis_terms', ['code' => '26/FA'], ['id' => $f->term->value]);
        $f->service->register($f->student()->id, $section->id);
        $items = $c->service->catalog($f->term, 'math.101')['items'];
        self::assertCount(1, $items);
        self::assertSame('26/FA', $items[0]['term_code']);
        self::assertSame(1, $items[0]['enrolled']);
        foreach (['faculty_user_id', 'student_id', 'person_id', 'owner_user_id'] as $field) {
            self::assertArrayNotHasKey($field, $items[0]);
        }
        self::assertSame([], $c->service->catalog(null, '%')['items']);
        self::assertSame([], $c->service->catalog(null, "' OR 1=1 --")['items']);
    }

    public function testContactDetailsAreEncryptedVersionedAndOwnedEvenWhenAnActorHasStaffAccess(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $c->service->saveContact('Alex', '+1 555 0100', 'Fictional campus address', 0);
        $stored = $f->sql->one('sis_portal_contacts', ['person_id' => $student->personId->value]);
        self::assertStringNotContainsString('Fictional campus address', $stored['encrypted_contact']);
        $me = $c->service->me();
        self::assertSame(['person', 'students', 'contact'], array_keys($me));
        self::assertSame([['id' => $student->id->value]], $me['students']);
        self::assertSame(['preferred_name' => 'Alex'], $me['contact']);
        $profile = $c->service->profileContext($student->personId);
        self::assertSame(['person', 'students', 'contact'], array_keys($profile));
        self::assertSame($me['person'], $profile['person']);
        self::assertSame('Fictional campus address', $profile['contact']['address']);
        self::assertSame([['id' => $student->id->value]], $profile['students']);
        try {
            $c->service->profileContext(EntityId::generate());
            self::fail('A stale profile could load another person’s contact details.');
        } catch (AccessDeniedException) {
            self::assertSame($profile, $c->service->profileContext());
        }
        self::assertSame(1, $profile['contact']['version']);
        self::assertArrayNotHasKey('password', $me['person']);
        try {
            $c->service->saveContact('Stale', '', '', 0);
            self::fail('Stale profile update was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame('Alex', $c->service->profileContext()['contact']['preferred_name']);
        }
        $f->access->actor = $f->user();
        $f->student();
        self::assertSame('', $c->service->profileContext()['contact']['address']);
        $this->expectException(AccessDeniedException::class);
        $c->service->transcript($student->id);
    }

    public function testCourseworkPagesRequireOwnershipAndActiveEnrollmentBoundaries(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRegistrationJourneySetup.php';
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $other = $f->student($f->user());
        $foreign = $f->service->register($other->id, $f->section(20, 0)->id, true)->id;
        $first = StudentRegistrationJourneySetup::pagedRegistrations(
            $f,
            $student->id,
            $f->section(20, 0)->id,
            active: true,
        );
        $owner = $student->personId;
        $latest = $c->service->gradeContext($owner)['students'][0];
        self::assertCount(100, $latest['enrollments']);
        self::assertSame($latest['enrollments'], $c->service->courseworkChoices($owner, $student->id)['enrollments']);
        $after = new EntityId($latest['next_after']);
        self::assertSame($latest['enrollments'][99]['id'], $after->value);
        $older = $c->service->courseworkChoices($owner, $student->id, $after);
        self::assertSame([$first->value], array_column($older['enrollments'], 'id'));
        self::assertNull($older['next_after']);
        foreach ([[$owner, $other->id], [$other->personId, $student->id]] as [$person, $id]) {
            try {
                $c->service->courseworkChoices($person, $id);
                self::fail('Coursework choices were available outside the signed-in student.');
            } catch (AccessDeniedException) {
                self::assertSame($older, $c->service->courseworkChoices($owner, $student->id, $after));
            }
        }
        $f->sql->update('sis_enrollments', ['status' => 'W'], ['id' => $after->value]);
        foreach ([$after, $foreign] as $invalid) {
            try {
                $c->service->courseworkChoices($owner, $student->id, $invalid);
                self::fail('An unrelated or withdrawn enrollment was accepted as a boundary.');
            } catch (ConcurrentModificationException) {
                self::assertNull($c->service->courseworkChoices($owner, $student->id)['next_after']);
            }
        }
    }

    public function testRegisteredPagesAndExactLinksRemainBoundToTheStudentAndOwner(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentRegistrationJourneySetup.php';
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $other = $f->student($f->user());
        $foreign = $f->service->register($other->id, $f->section(20, 0)->id, true)->id;
        $first = StudentRegistrationJourneySetup::pagedRegistrations(
            $f,
            $student->id,
            $f->section(20, 0)->id,
        );
        $owner = $student->personId;
        $before = $f->sql->rows('sis_history_events');
        $latest = $c->service->registrationContext($owner)['students'][0];
        self::assertCount(100, $latest['enrollments']);
        self::assertSame($latest['enrollments'][99]['id'], $latest['next_after']);
        $after = new EntityId($latest['next_after']);
        $older = $c->service->registeredSections($owner, $student->id, $after);
        self::assertSame($after->value, $older['after']);
        self::assertNull($older['next_after']);
        self::assertSame([$first->value], array_column($older['enrollments'], 'id'));
        $selected = $c->service->registeredSections($owner, enrollment: $first);
        self::assertSame($older['enrollments'], $selected['enrollments']);
        self::assertSame($student->id->value, $selected['student_id']);
        self::assertArrayNotHasKey('title', $selected['enrollments'][0]);
        foreach ([$foreign, EntityId::generate()] as $unknown) {
            $miss = $c->service->registeredSections($owner, enrollment: $unknown);
            self::assertSame([], $miss['enrollments']);
            self::assertNull($miss['student_id']);
            try {
                $c->service->registeredSections($owner, $student->id, $unknown);
                self::fail('An unrelated boundary returned registration records.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $f->sql->rows('sis_history_events'));
            }
        }
        foreach ([[$owner, $other->id], [$other->personId, $student->id]] as [$person, $id]) {
            try {
                $c->service->registeredSections($person, $id);
                self::fail('A staff permission bypassed ownership of a registration page.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $f->sql->rows('sis_history_events'));
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $c->service->registeredSections($owner, after: $after, enrollment: $first);
    }

    public function testPortalNeverUsesStaffOverridesToRegisterOrReadOtherStudents(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student($f->user());
        $f->student();
        $section = $f->section();
        foreach (['reviewRegistration', 'drop', 'scores'] as $operation) {
            try {
                $c->service->$operation($student->id, $section->id);
                self::fail('Another student was accessible.');
            } catch (AccessDeniedException) {
                self::assertSame([], $f->sql->rows('sis_enrollments'));
            }
        }
        $own = $f->admissions->student(new EntityId($c->service->me()['students'][0]['id']));
        self::assertSame(['students' => [['id' => $own->id->value]]], $c->service->studentLinks());
        $f->access->staff = false;
        $review = $c->service->reviewRegistration($own->id, $section->id);
        $c->service->register(
            $own->id,
            $section->id,
            new EntityId($review["operation_id"]),
            $review["revision"],
            $review["review_token"],
        );
        self::assertCount(1, $c->service->transcript($own->id));
        self::assertCount(1, $c->service->registrationContext()['students'][0]['enrollments']);
        $registration = $c->service->registrationContext($own->personId);
        self::assertSame(['person', 'students'], array_keys($registration));
        self::assertSame(['id' => $own->personId->value], $registration['person']);
        self::assertSame([$own->id->value], array_column($registration['students'], 'id'));
        self::assertSame(
            ['id', 'primary_program_id', 'enrollments', 'next_after'],
            array_keys($registration['students'][0])
        );
        $attempt = $registration['students'][0]['enrollments'][0];
        self::assertSame($section->id->value, $attempt['section_id']);
        self::assertArrayNotHasKey('credits_milli', $attempt);
        try {
            $c->service->registrationContext($student->personId);
            self::fail('A changed owner could read the earlier registration workspace.');
        } catch (AccessDeniedException) {
            self::assertSame($registration, $c->service->registrationContext());
        }
        $context = $c->service->gradeContext($own->personId);
        self::assertSame(['person_id', 'students', 'restrictions'], array_keys($context));
        self::assertSame([$own->id->value], array_column($context['students'], 'id'));
        self::assertSame(
            ['id', 'primary_program_id', 'entry_term_id', 'active', 'enrollments', 'next_after'],
            array_keys($context['students'][0]),
        );
        $choices = $context['students'][0]['enrollments'];
        self::assertCount(1, $choices);
        self::assertSame(['id', 'section_id', 'status', 'section_code', 'course_code'], array_keys($choices[0]));
        self::assertSame($section->id->value, $choices[0]['section_id']);
        try {
            $c->service->gradeContext($student->personId);
            self::fail('Grades were refreshed for a different owner.');
        } catch (AccessDeniedException) {
            self::assertSame($context, $c->service->gradeContext());
        }
        $c->service->drop($own->id, $section->id);
        self::assertSame([], $c->service->registrationContext()['students'][0]['enrollments']);
        self::assertSame([], $c->service->gradeContext()['students'][0]['enrollments']);
        self::assertSame([], $f->sql->rows('sis_academic_credits'));
    }

    public function testGradesAndAccountStatementsUseCanonicalOwnedRecords(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $section = $f->section();
        $f->service->register($student->id, $section->id);
        $grade = new GradeDefinition(EntityId::generate(), 'A', 4000, true, true);
        $f->legacyGrade($grade);
        $c->gradebook->finalGrade($student->id, $section->id, $grade->id, 0);
        $account = new AccountId($c->service->accountOverview()['accounts'][0]['id']);
        $f->access->staff = false;
        self::assertSame('A', $c->service->transcript($student->id)[0]['grade_code']);
        self::assertSame(3000, $c->service->transcript($student->id)[0]['completed_milli']);
        self::assertSame(10000, $c->service->statement($account)['balance_minor']);
        $f->access->actor = $f->user();
        $f->access->staff = true;
        $f->student();
        $this->expectException(AccessDeniedException::class);
        $c->service->statement($account);
    }

    public function testOfficialTranscriptRequestsAreEncryptedIdempotentAndHaveControlledTransitions(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $owner = $f->access->actor;
        $id = EntityId::generate();
        $f->access->staff = false;
        $address = json_encode([
            'name' => 'Fictional Records Reader', 'line1' => '1 Fictional Way', 'city' => 'Exampleton',
            'country' => 'Fictionland',
        ], JSON_THROW_ON_ERROR);
        $c->service->requestTranscript($id, $student->id, 'mail', $address);
        $c->service->requestTranscript($id, $student->id, 'mail', $address);
        self::assertCount(1, $f->sql->rows('sis_transcript_requests'));
        self::assertStringNotContainsString('1 Fictional Way', $f->sql->one('sis_transcript_requests', ['id' => $id->value])['encrypted_recipient']);
        self::assertSame('1 Fictional Way', $c->service->transcriptRequest($id)['mailing_address']['line1']);
        self::assertArrayNotHasKey('encrypted_recipient', $c->service->transcriptContext()['transcript_requests'][0]);
        $f->access->actor = $f->user();
        try {
            $c->service->transcriptRequest($id);
            self::fail('A request leaked to another user.');
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $f->access->grants = ['sis:transcript:manage'];
        self::assertCount(1, $c->service->transcriptQueue());
        foreach (['ready', 'fulfilled'] as $status) {
            try {
                $c->service->transitionTranscript($id, $status, 0);
                self::fail('A transcript bypassed document preparation or evidence.');
            } catch (DomainException) {
                self::assertSame('pending', $c->service->transcriptRequest($id)['status']);
            }
        }
        $f->access->actor = $owner;
        $f->access->grants = [];
        self::assertSame('pending', $c->service->transcriptRequest($id)['status']);
    }

    public function testOriginalAccountCannotSeeOrCancelARequestWhenStudentOwnershipNoLongerMatches(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $owner = $f->access->actor;
        $id = EntityId::generate();
        $c->service->requestTranscript($id, $student->id, 'pickup', '');
        $f->access->actor = $f->user();
        $other = $f->student();
        $f->access->actor = $owner;
        $f->access->staff = false;
        $f->sql->update('sis_transcript_requests', ['student_id' => $other->id->value], ['id' => $id->value]);
        self::assertSame([], $c->service->transcriptContext()['transcript_requests']);
        self::assertNull($c->service->transcriptReceipt($id, $student->id, 'pickup', ''));
        $actions = [
            fn () => $c->service->transcriptRequest($id),
            fn () => $c->service->transitionTranscript($id, 'cancelled', 0),
        ];
        foreach ($actions as $action) {
            try {
                $action();
                self::fail('The former student context was accepted.');
            } catch (AccessDeniedException) {
                self::assertSame('pending', $f->sql->one('sis_transcript_requests', ['id' => $id->value])['status']);
            }
        }
    }

    public function testOnlyTheOwnerCanCancelAPendingTranscriptRequest(): void
    {
        $c = new CampusFixture();
        $student = $c->sis->student();
        $owner = $c->sis->access->actor;
        $id = EntityId::generate();
        $c->service->requestTranscript($id, $student->id, 'pickup', '');
        $c->sis->access->actor = $c->sis->user();
        try {
            $c->service->transitionTranscript($id, 'cancelled', 0);
            self::fail('Staff cancelled another owner request.');
        } catch (AccessDeniedException) {
            self::assertTrue(true);
        }
        $c->sis->access->actor = $owner;
        $c->sis->access->staff = false;
        $c->service->transitionTranscript($id, 'cancelled', 0);
        self::assertSame('cancelled', $c->service->transcriptRequest($id)['status']);
    }

    public function testOwnerTranscriptCancellationRollsBackIfItsOriginalRecipientChangesDuringAudit(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $student = $f->student();
        $id = EntityId::generate();
        $recipient = json_encode([
            'name' => 'Fictional Records Reader', 'line1' => '1 Fictional Way', 'city' => 'Exampleton',
            'country' => 'Fictionland',
        ], JSON_THROW_ON_ERROR);
        $c->service->requestTranscript($id, $student->id, 'mail', $recipient);
        $before = $c->repository->transcriptRequest($id);
        $f->connection->pdo->exec(
            "CREATE TRIGGER transcript_cancel_changes_recipient AFTER INSERT ON sis_audit "
                . "WHEN NEW.action='transcript.cancelled' BEGIN "
                . "UPDATE sis_transcript_requests SET encrypted_recipient='Fictional changed evidence' "
                . "WHERE status='cancelled'; END"
        );
        try {
            $c->service->transitionTranscript($id, 'cancelled', 0);
            self::fail('Cancellation succeeded after the original recipient changed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $c->repository->transcriptRequest($id));
        }
        $f->connection->pdo->exec('DROP TRIGGER transcript_cancel_changes_recipient');
        $c->service->transitionTranscript($id, 'cancelled', 0);
        self::assertSame('cancelled', $c->service->transcriptRequest($id)['status']);
        self::assertSame([
            'request_id' => $id->value, 'student_id' => $student->id->value, 'delivery' => 'mail',
        ], $c->service->transcriptReceipt($id, $student->id, 'mail', $recipient));
    }
    public function testPortalDropReceiptAlwaysRequiresOwnershipEvenWithRegistrarPermission(): void
    {
        $c = new CampusFixture();
        $f = $c->sis;
        $f->student(); // Registrar also has a person record; ownership still cannot be bypassed.
        $student = $f->student($f->user());
        $section = $f->section();
        $f->service->register($student->id, $section->id, true);
        $r = $f->drops->review($student->id, $section->id);
        $op = new EntityId($r['operation_id']);
        $receipt = $f->drops->commit($student->id, $section->id, new EntityId($r['enrollment_id']), $r['version'], $op, $r['revision'], $r['effective_on']);
        self::assertSame($receipt, $f->drops->receipt($op));
        $this->expectException(AccessDeniedException::class);
        $c->service->dropReceipt($op);
    }
}
