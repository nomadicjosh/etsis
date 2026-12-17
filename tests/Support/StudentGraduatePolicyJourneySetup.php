<?php

declare(strict_types=1);

namespace Tests\Support;

use Codefy\Framework\Support\Password;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\ValueObject\ClassificationSnapshot;
use Domain\Catalog\ValueObject\CourseClassifications;
use Domain\Person\Person;
use Domain\Registration\ValueObject\DropWindows;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentProgramStatusLedger;
use Infrastructure\Persistence\Repository\SqlCatalogYearRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use SisFixture;

/** Canonical fictional accounts and published level references; policy and registration outcomes use HTTP. */
final class StudentGraduatePolicyJourneySetup
{
    public static function references(
        SisFixture $sis,
        ?EntityId $year = null,
        bool $selectable = false
    ): array {
        require_once __DIR__ . '/OfferingCreditFixture.php';
        require_once __DIR__ . '/ProgramPublicationFixture.php';
        $program = new \ProgramPublicationFixture($sis);
        $year ??= new EntityId($program->calendar->year(2027)['id']);
        $undergraduate = new EntityId($program->classifications->save(
            ClassificationKind::AcademicLevel,
            null,
            'UG',
            'Fictional undergraduate level',
            true,
            null
        )['id']);
        $graduate = new EntityId($program->classifications->save(
            ClassificationKind::AcademicLevel,
            null,
            'GR',
            'Fictional graduate level',
            true,
            null
        )['id']);
        $draft = $program->service->draft($sis->program);
        $program->service->save(
            $sis->program,
            'ARTS.UG',
            'Fictional undergraduate program',
            null,
            null,
            $undergraduate,
            null,
            $draft['revision']
        );
        $review = $program->service->review($sis->program, $year, 'Fictional published undergraduate program.');
        $catalog = $program->service->publish($sis->program, $review['review_token']);
        $offering = new OfferingCreditFixture($sis, fee: 10000);
        $classifications = new SqlClassificationRepository($sis->sql);
        $row = $classifications->get($graduate);
        $classifications->assign(
            $offering->section->courseId,
            new CourseClassifications(academicLevel: new ClassificationSnapshot($graduate, $row['code'], $row['title']))
        );
        $sis->gradeScale([
            ['code' => 'P', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                'points_milli' => 0, 'passes' => true, 'counts_gpa' => false],
            ['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
                'points_milli' => 0, 'passes' => false, 'counts_gpa' => false],
        ]);
        $sis->publishDropPolicy($sis->term, -1, new DropWindows([['through' => null, 'grade_code' => 'W']]));
        if ($selectable) {
            $offering->range();
        }
        $version = $offering->bind();
        if ($selectable) {
            $offering->choose(null, true);
        }
        $offering->select($offering->publish());
        return ['section' => $offering->section->id->value, 'graduate_level' => $graduate->value,
            'undergraduate_level' => $undergraduate->value, 'graduate_course_version' => $version->value,
            'graduate_program_release' => $catalog['operation_id']];
    }

    public static function owner(SisFixture $sis): Person
    {
        return self::account($sis, 'Browser Student', 'student');
    }

    public static function create(SisFixture $sis, EntityId $student, array $references): array
    {
        $records = new SqlStudentRecordRepository($sis->sql);
        $id = new EntityId($sis->sql->rows('sis_student_programs', ['student_id' => $student->value], 1)[0]['id']);
        $assignment = $records->assignment($id);
        $context = $sis->programStatusLedger()->cohortContext($assignment);
        $release = new SqlCatalogYearRepository($sis->sql)->release(
            new EntityId($references['graduate_program_release'])
        );
        $sis->transactions->run(fn () => $sis->programStatusLedger()->changeCohort(
            $assignment,
            StudentProgramStatusLedger::catalogSnapshot($release),
            EntityId::generate(),
            $sis->access->actor,
            'Fictional published undergraduate cohort.',
            $context['stream_version'],
            $context['binding']['version'] ?? -1
        ));
        $officer = self::account($sis, 'Graduate Registrar', 'registrar');
        $sis->access->actor = $officer->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:catalog:manage', 'sis:registration:manage',
            'sis:registration:graduate-policy:publish', 'sis:history:verify', 'sis:audit:read',
        ]);
        return ['checked_authority' => true, 'pursuit' => $id->value];
    }

    private static function account(SisFixture $sis, string $surname, string $key): Person
    {
        return $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            $surname,
            'grad.' . $key . '@example.invalid',
            'grad_' . $key,
            Password::hash('Fictional graduate policy browser password only.')
        );
    }
}
