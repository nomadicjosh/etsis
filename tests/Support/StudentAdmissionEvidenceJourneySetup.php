<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Person\Person;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Canonical accounts and required readiness; no application, file, checklist or outcome is precreated. */
final class StudentAdmissionEvidenceJourneySetup
{
    public const string PDF = "%PDF-1.4\nFictional admissions evidence only.\n%%EOF";

    public static function owner(SisFixture $sis): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Browser Student',
            'evidence.applicant@example.invalid',
            'evidence_applicant',
            \Codefy\Framework\Support\Password::hash('Fictional evidence applicant password only.'),
        );
    }

    public static function create(SisFixture $sis, bool $readStudents = false): array
    {
        $officer = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Admissions Officer',
            'evidence.officer@example.invalid',
            'evidence_officer',
            \Codefy\Framework\Support\Password::hash('Fictional evidence officer password only.'),
        );
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:admissions:manage', 'sis:admissions:correct', 'sis:admissions:offers',
            'sis:admissions:documents:retain', 'sis:admissions:policy',
            ...($readStudents
                ? ['sis:student:read', 'sis:person:manage', 'sis:reporting:manage', 'sis:reporting:run']
                : []),
        ]);
        $policy = $sis->admissionPolicy()->checklist();
        $sis->admissionPolicyService()->save('checklist', true, $policy['revision']);
        return ['checked_authority' => true, 'admission_evidence' => true];
    }
}
