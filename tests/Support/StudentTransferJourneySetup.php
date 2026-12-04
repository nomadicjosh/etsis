<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferService;
use Domain\Transfer\TransferEquivalency;
use Infrastructure\Persistence\Repository\SqlTransferCatalogRepository;
use Infrastructure\Persistence\Repository\SqlTransferRepository;
use SisFixture;

/** Fictional reference catalog and independent registrar; the browser records every transfer award. */
final class StudentTransferJourneySetup
{
    public static function create(SisFixture $sis, array $academic): array
    {
        $section = $sis->registration->section(new EntityId($academic['section']));
        $course = $sis->registration->courseForSection($section);
        $catalog = new TransferService(
            new SqlTransferRepository($sis->sql, $sis->gradeCatalog()),
            $sis->registration,
            $sis->admissions,
            $sis->access,
            $sis->transactions,
            $sis->audit,
            new SqlTransferCatalogRepository($sis->sql, $sis->gradeCatalog()),
            $sis->transferCredits(),
        );
        $institution = $catalog->addInstitution('FICTIONAL.EXT', 'Fictional Sending College');
        $external = $catalog->addExternalCourse($institution, 'EXT.101', 'Fictional prior algebra');
        $equivalency = EntityId::generate();
        $catalog->equate(new TransferEquivalency(
            $equivalency,
            $institution,
            $external,
            $course->id,
            new DateRange(new DateTimeImmutable('2027-01-01')),
            2,
            3000,
            'B',
        ));
        $staff = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Transfer Registrar',
            'transfer.registrar@example.invalid',
            'transfer_staff',
            \Codefy\Framework\Support\Password::hash('Fictional transfer registrar password only.'),
        );
        $sis->access->actor = $staff->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:transfer:manage',
        ]);
        return ['equivalency' => $equivalency->value, 'institution' => $institution->value,
            'course_version' => $course->publicationVersionId->value, 'checked_authority' => true] + $academic;
    }
}
