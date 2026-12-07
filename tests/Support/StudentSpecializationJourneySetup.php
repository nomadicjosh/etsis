<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Catalog\Service\ProgramSpecializationService;
use Domain\Catalog\Service\SpecializationPolicyService;
use Domain\Catalog\ValueObject\CurriculumComponentKind;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use Infrastructure\Persistence\Repository\SqlProgramSpecializationRepository;
use Infrastructure\Persistence\Repository\SqlSpecializationPolicyRepository;
use ProgramPublicationFixture;
use SisFixture;

/** Published reference data and one independent duty; the native journey records all student selections. */
final class StudentSpecializationJourneySetup
{
    public static function create(SisFixture $sis): array
    {
        require_once __DIR__ . '/ProgramPublicationFixture.php';
        $p = new ProgramPublicationFixture($sis);
        $references = new SqlCatalogRevisionRepository($sis->sql);
        $repository = new SqlProgramSpecializationRepository($sis->sql);
        $choices = new ProgramSpecializationService(
            $repository,
            $references,
            $sis->access,
            $sis->transactions,
            $sis->audit,
            new SqlClassificationRepository($sis->sql)
        );
        $result = [];
        foreach (['specialization_a' => 'ART', 'specialization_b' => 'DATA'] as $key => $code) {
            $result[$key] = $choices->save(
                $sis->program,
                null,
                null,
                $code,
                'Fictional ' . $code,
                null,
                true,
                kind: CurriculumComponentKind::Specialization
            )['id'];
        }
        $policies = new SpecializationPolicyService(
            new SqlSpecializationPolicyRepository($sis->sql),
            $repository,
            $references,
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
        $policies->saveInstitution(0, 3, 1);
        $policies->saveProgram($sis->program, 0, 0, 2);
        $year = $p->calendar->year(2031);
        $review = $p->service->review($sis->program, new EntityId($year['id']), 'Fictional component publication.');
        $published = $p->service->publish($sis->program, $review['review_token']);
        $result['specialization_catalog'] = $published['operation_id'];
        $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:degree-audit:assign'], 1)[0];
        new SqlAccessRepository($sis->sql)->assign(
            GrantKind::UserPermission,
            $sis->access->actor,
            new EntityId($permission['id']),
            true
        );
        return $result;
    }
}
