<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\EnrollmentLoadPolicyService;
use Domain\Student\Service\EnrollmentVerificationService;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Domain\Workspace\Service\InstitutionProfileService;
use Infrastructure\Persistence\Repository\SqlInstitutionIdentity;
use Infrastructure\Persistence\Repository\SqlInstitutionProfileRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

/** Students' own enrollment verification letters and the institution's switch for them; fictional records only. */
final class EnrollmentVerificationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public function testTheLetterStatesRegisteredCreditsAndTheBandAndIsAuditedWithoutJournalEvents(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id);
        $this->bands($s);
        $before = $s->sql->rows('sis_history_events');
        $letter = $this->service($s)->letter($student->id, $s->term);
        $person = $s->admissions->person($student->personId);
        self::assertSame($student->id->value, $letter['student_id']);
        self::assertSame($person->givenName . ' ' . $person->familyName, $letter['name']);
        self::assertSame($person->institutionalId->value, $letter['institutional_id']);
        self::assertSame($s->term->value, $letter['term']['id']);
        self::assertSame(3000, $letter['credits_milli']);
        self::assertSame(1, $letter['enrollment_count']);
        self::assertSame(['code' => 'FULL', 'label' => 'Full time'], $letter['classification']);
        self::assertSame('current', $letter['term_timing']);
        self::assertNull($letter['institution']);
        self::assertNull($letter['note']);
        // No date of birth, Social Security number, grades, balances or course list.
        self::assertSame(
            ['student_id', 'institution', 'name', 'institutional_id', 'program', 'term', 'term_timing',
                'credits_milli', 'enrollment_count', 'classification', 'checked_at', 'note'],
            array_keys($letter),
        );
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertContains(
            'student.enrollment_verification_issued',
            array_column($s->audit->forSubject($student->id), 'action'),
        );
    }

    public function testTheInstitutionNameAndNoteAppearOnTheLetter(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id);
        $profiles = $this->profiles($s);
        $profiles->save(0, 'Fictional Harbor College');
        $profiles->saveEnrollmentVerification(1, true, 'Call the fictional   registrar at 555-0100.');
        $letter = $this->service($s)->letter($student->id, $s->term);
        self::assertSame('Fictional Harbor College', $letter['institution']);
        self::assertSame('Call the fictional registrar at 555-0100.', $letter['note']);
        self::assertNull($letter['classification']);
    }

    public function testATermWithoutActiveRegistrationsIsRefusedWithAnExplanation(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        try {
            $this->service($s)->letter($student->id, $s->term);
            self::fail('A term without registrations must not produce a letter.');
        } catch (ValidationException $refused) {
            self::assertStringContainsString('no active registrations', $refused->errors[0]['message']);
        }
        self::assertNotContains(
            'student.enrollment_verification_issued',
            array_column($s->audit->forSubject($student->id), 'action'),
        );
    }

    public function testIncompleteHistoryIsReferredToTheRegistrar(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $first = $s->service->register($student->id, $s->section()->id);
        $s->service->register($student->id, $s->section()->id);
        $s->sql->execute('DELETE FROM sis_enrollments WHERE id = ?', [$first->id->value]);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Please correct the highlighted fields.');
        $this->service($s)->letter($student->id, $s->term);
    }

    public function testLettersTurnedOffAreRefusedForTermsAndLetters(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id);
        $this->profiles($s)->saveEnrollmentVerification(0, false, '');
        $service = $this->service($s);
        self::assertSame(['enabled' => false, 'note' => null], $service->settings());
        foreach ([fn() => $service->terms($student->id), fn() => $service->letter($student->id, $s->term)] as $call) {
            try {
                $call();
                self::fail('Letters turned off must be refused.');
            } catch (ValidationException $refused) {
                self::assertStringContainsString('Contact the registrar', $refused->errors[0]['message']);
            }
        }
    }

    public function testTermsAreListedForTheOwnerNewestFirst(): void
    {
        $s = new SisFixture();
        $student = $s->student();
        $terms = $this->service($s)->terms($student->id);
        self::assertContains($s->term->value, array_column($terms['items'], 'id'));
        self::assertSame(['id', 'code', 'starts_on', 'ends_on'], array_keys($terms['items'][0]));
    }

    public function testAnotherPersonsStudentRecordIsRefused(): void
    {
        $s = new SisFixture();
        $student = $s->student($s->user());
        $service = $this->service($s);
        $refused = 0;
        foreach ([fn() => $service->terms($student->id), fn() => $service->letter($student->id, $s->term)] as $call) {
            try {
                $call();
                self::fail('Another person\'s record must be refused.');
            } catch (AccessDeniedException) {
                $refused++;
            }
        }
        self::assertSame(2, $refused);
    }

    public function testTheSettingIsOnByDefaultSavedAuditedVersionedAndValidated(): void
    {
        $s = new SisFixture();
        $profiles = $this->profiles($s);
        self::assertTrue($profiles->view()['enrollment_verification_enabled']);
        $profiles->saveEnrollmentVerification(0, false, '  Contact   the fictional registrar. ');
        $view = $profiles->view();
        self::assertSame([false, 'Contact the fictional registrar.', 1], [$view['enrollment_verification_enabled'],
            $view['enrollment_verification_note'], $view['version']]);
        try {
            $profiles->saveEnrollmentVerification(0, true, '');
            self::fail('A stale version must be refused.');
        } catch (ConcurrentModificationException) {
        }
        foreach ([str_repeat('n', 501), "Tab\tinside"] as $invalid) {
            try {
                $profiles->saveEnrollmentVerification(1, true, $invalid);
                self::fail('An invalid note must be refused.');
            } catch (ValidationException) {
            }
        }
        $profiles->saveEnrollmentVerification(1, true, '');
        self::assertSame(['', true], [$profiles->view()['enrollment_verification_note'],
            $profiles->view()['enrollment_verification_enabled']]);
        self::assertSame(
            ['institution.enrollment_verification_updated', 'institution.enrollment_verification_updated'],
            array_column($s->audit->forSubject(new EntityId(InstitutionProfileRepository::ID)), 'action'),
        );
        $s->access->staff = false;
        $s->access->grants = ['sis:person:manage', 'admin:dashboard'];
        $this->expectException(AccessDeniedException::class);
        $profiles->saveEnrollmentVerification(2, false, '');
    }

    private function bands(SisFixture $s): void
    {
        $policies = $s->loadPolicies();
        $review = $policies->review(null, ['bands' => [
            ['code' => 'PART', 'label' => 'Part time', 'min_credits_milli' => 0],
            ['code' => 'FULL', 'label' => 'Full time', 'min_credits_milli' => 3000],
        ]], $policies->view()['revision'], 'Fictional institutional credit policy.');
        $policies->publish(
            null,
            new EntityId($review['operation_id']),
            $review['definition'],
            $review['revision'],
            $review['reason'],
            $review['review_token']
        );
    }

    private function profiles(SisFixture $s): InstitutionProfileService
    {
        return new InstitutionProfileService(
            new SqlInstitutionProfileRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
        );
    }

    private function service(SisFixture $s): EnrollmentVerificationService
    {
        return new EnrollmentVerificationService(
            $s->enrollmentLoad(),
            $s->admissions,
            $s->primaryProgramLedger(),
            new SqlInstitutionProfileRepository($s->sql),
            new SqlInstitutionIdentity($s->sql),
            $s->access,
            $s->audit,
        );
    }
}
