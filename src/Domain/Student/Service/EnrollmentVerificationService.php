<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Domain\Workspace\ValueObject\EnrollmentVerificationNote;

use function Codefy\Framework\Helpers\trans;

/**
 * A student's own enrollment verification letter for one term: the registered credits and load band from the same
 * working review as **Enrollment load** (all still-active registrations in the term, under the current primary program's
 * policy), with the recorded name, institutional ID, program and the moment it was checked. It is a read, not a
 * decision: nothing is appended to the journal, and issuing records one audit entry. It states no date of birth,
 * Social Security number, grades, balances or course list. The institution turns it on or off and may add one note.
 */
final readonly class EnrollmentVerificationService
{
    public function __construct(
        private EnrollmentLoadService $loads,
        private AdmissionsRepository $admissions,
        private StudentPrimaryProgramLedger $primary,
        private InstitutionProfileRepository $profiles,
        private InstitutionIdentity $institution,
        private StudentAccess $access,
        private AuditTrail $audit,
    ) {
    }

    /** @return array{enabled: bool, note: ?string} */
    public function settings(): array
    {
        $this->access->authenticatedUserId();
        $row = $this->profiles->profile();
        return [
            'enabled' => $row['enrollment_verification_enabled'],
            'note' => EnrollmentVerificationNote::stored($row['enrollment_verification_note']),
        ];
    }

    /** Terms to choose from, newest first, exactly as the owner's enrollment load review lists them. */
    public function terms(EntityId $student, string $search = '', ?EntityId $after = null): array
    {
        $pursuit = $this->prepare($student);
        return $this->loads->terms($student, $pursuit, 'owner', $search, $after);
    }

    /** @return array<string, mixed> */
    public function letter(EntityId $student, EntityId $term): array
    {
        $actor = $this->owner($student);
        $pursuit = $this->prepare($student);
        $review = $this->loads->review($student, $pursuit, $term, 'owner');
        if (($review['status'] ?? null) === 'not_registered') {
            throw self::refused(trans(
                'You have no active registrations in this term, so no enrollment verification can be printed for it.'
            ));
        }
        if (($review['status'] ?? null) !== 'ready' || !is_int($review['credits_milli'] ?? null)) {
            throw self::refused(trans(
                'Your registrations for this term need a check by the registrar before a verification can be printed. '
                . 'Contact the registrar.'
            ));
        }
        if ($review['student_id'] !== $student->value || $review['pursuit_id'] !== $pursuit->value) {
            throw new AccessDeniedException();
        }
        $person = $this->admissions->person($this->admissions->student($student)->personId);
        $settings = $this->settings();
        $classification = is_array($review['classification'] ?? null)
        ? ['code' => $review['classification']['code'], 'label' => $review['classification']['label']]
        : null;
        $this->audit->record($actor, 'student.enrollment_verification_issued', $student);
        if ($this->owner($student)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            'student_id' => $student->value,
            'institution' => $this->institution->name(),
            'name' => $person->givenName . ' ' . $person->familyName,
            'institutional_id' => $person->institutionalId->value,
            'program' => ['code' => $review['program']['code'], 'title' => $review['program']['title']],
            'term' => [
                'id' => $review['term']['id'],
                'code' => $review['term']['code'],
                'starts_on' => $review['term']['starts_on'],
                'ends_on' => $review['term']['ends_on'],
            ],
            'term_timing' => $review['term_timing'],
            'credits_milli' => $review['credits_milli'],
            'enrollment_count' => $review['enrollment_count'],
            'classification' => $classification,
            'checked_at' => $review['reviewed_at'],
            'note' => $settings['note'],
        ];
    }

    /** The signed-in owner of the student record, with the letters turned on; returns the current primary pursuit. */
    private function prepare(EntityId $student): EntityId
    {
        $this->owner($student);
        if (!$this->settings()['enabled']) {
            throw self::refused(trans(
                'Enrollment verification letters are not offered online. Contact the registrar for a verification.'
            ));
        }
        $context = $this->primary->documentContext($this->admissions->student($student), new HistoryReadBudget());
        $assignment = $context['assignment_id'] ?? null;
        if (!is_string($assignment) || $assignment === '') {
            throw self::refused(trans(
                'You need a current program before a verification can be printed. Contact the registrar.'
            ));
        }
        return new EntityId($assignment);
    }

    private function owner(EntityId $student): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->admissions->person($this->admissions->student($student)->personId);
        if ($person->ownerUserId?->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private static function refused(string $message): ValidationException
    {
        return new ValidationException([['field' => 'enrollment_verification', 'message' => $message]]);
    }
}
