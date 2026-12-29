<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Catalog\Service\CatalogEditor;
use Domain\Catalog\Service\SectionInstructorService;
use Domain\Finance\ValueObject\Money;
use Domain\Gradebook\Assignment;
use Domain\Gradebook\Service\GradebookService;
use Domain\Registration\Section;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlGradebookRepository;
use Infrastructure\Persistence\Repository\SqlSectionInstructorRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class TeamTeachingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function instructors(SisFixture $f): SectionInstructorService
    {
        return new SectionInstructorService(
            new SqlSectionInstructorRepository($f->sql),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
        );
    }

    /** A fictional faculty member: a sign-in account, a person record and the faculty role. */
    private function faculty(SisFixture $f, string $given, string $family, bool $role = true): EntityId
    {
        $owner = $f->user();
        $f->legacyPerson($owner, $given, $family);
        if ($role) {
            $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql);
            $roles->assign(\Domain\Access\Enum\GrantKind::UserRole, $owner, $roles->roleNamed('faculty')->id, true);
        }
        return $owner;
    }

    private function gradebook(SisFixture $f): GradebookService
    {
        return new GradebookService(
            new SqlGradebookRepository($f->sql),
            $f->registration,
            $f->admissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->academicCredits(),
            $f->comparisonPolicies(),
        );
    }

    /** @param array<string,mixed> $view */
    private function names(array $view): array
    {
        return array_column($view['additional'], 'name');
    }

    public function testAdditionalInstructorsNeedAPrimaryAFacultyAccountNoRepeatsAndTheCurrentList(): void
    {
        $f = new SisFixture();
        $service = $this->instructors($f);
        $lead = $this->faculty($f, 'Fictional', 'Lead');
        $partner = $this->faculty($f, 'Fictional', 'Partner');
        $unassigned = $f->section();
        $view = $service->view($unassigned->id);
        self::assertNull($view['primary']);
        try {
            $service->add($unassigned->id, $partner, $view['revision']);
            self::fail('An additional instructor was added without a primary instructor.');
        } catch (ValidationException $error) {
            self::assertSame('user_id', $error->errors[0]['field']);
        }
        $section = $f->section(20, 0, $lead);
        $view = $service->view($section->id);
        self::assertSame(['user_id' => $lead->value, 'name' => 'Fictional Lead'], $view['primary']);
        $noRole = $this->faculty($f, 'Fictional', 'Registrar', false);
        $noPerson = $f->user();
        foreach ([$noRole, $noPerson, $lead] as $refused) {
            try {
                $service->add($section->id, $refused, $view['revision']);
                self::fail('A person who cannot be an additional instructor was added.');
            } catch (ValidationException $error) {
                self::assertSame('user_id', $error->errors[0]['field']);
            }
        }
        $added = $service->add($section->id, $partner, $view['revision']);
        self::assertSame(['Fictional Partner'], $this->names($added));
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'catalog.sections.instructor_added']));
        try {
            $service->add($section->id, $partner, $added['revision']);
            self::fail('The same person was added twice.');
        } catch (ValidationException) {
        }
        $third = $this->faculty($f, 'Fictional', 'Third');
        try {
            $service->add($section->id, $third, $view['revision']);
            self::fail('A change against an earlier list was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame(['Fictional Partner'], $this->names($service->view($section->id)));
        }
        $f->access->staff = false;
        $this->expectException(AccessDeniedException::class);
        $service->view($section->id);
    }

    public function testMakePrimarySwapsInOneStepAndRemovalEndsTheAssignmentButKeepsIt(): void
    {
        $f = new SisFixture();
        $service = $this->instructors($f);
        $lead = $this->faculty($f, 'Fictional', 'Lead');
        $partner = $this->faculty($f, 'Fictional', 'Partner');
        $section = $f->section(20, 0, $lead);
        $view = $service->add($section->id, $partner, $service->view($section->id)['revision']);
        $swapped = $service->makePrimary($section->id, $partner, $view['revision']);
        self::assertSame($partner->value, $swapped['primary']['user_id']);
        self::assertSame(['Fictional Lead'], $this->names($swapped));
        self::assertSame($partner->value, $f->registration->section($section->id)->facultyUserId?->value);
        $removed = $service->remove($section->id, $lead, $swapped['revision']);
        self::assertSame([], $removed['additional']);
        $rows = $f->sql->rows('sis_section_instructors', ['section_id' => $section->id->value]);
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertNotNull($row['removed_at']);
            self::assertSame($f->access->actor->value, $row['removed_by']);
        }
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'catalog.sections.primary_instructor_changed']));
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'catalog.sections.instructor_removed']));
        try {
            $service->remove($section->id, $lead, $removed['revision']);
            self::fail('Removing a person who no longer teaches was accepted.');
        } catch (ValidationException) {
        }
    }

    public function testTheSectionEditorKeepsAPrimaryWhileOthersTeachAndNeverDuplicatesOne(): void
    {
        $f = new SisFixture();
        $lead = $this->faculty($f, 'Fictional', 'Lead');
        $partner = $this->faculty($f, 'Fictional', 'Partner');
        $section = $f->section(20, 0, $lead);
        $service = $this->instructors($f);
        $service->add($section->id, $partner, $service->view($section->id)['revision']);
        $editor = new CatalogEditor(
            new SqlCatalogRevisionRepository($f->sql),
            $f->registration,
            $f->access,
            $f->transactions,
            $f->audit,
        );
        $edit = static fn(?EntityId $primary): Section => new Section(
            $section->id,
            $section->courseId,
            $section->termId,
            $primary,
            $section->code,
            $section->capacity,
            true,
            true,
            new Money(0, 'USD'),
        );
        foreach ([null, $partner] as $primary) {
            try {
                $editor->section($edit($primary), $editor->view('sections', $section->id)['revision']);
                self::fail('The editor left the team without a single primary instructor.');
            } catch (\DomainException) {
                self::assertSame($lead->value, $f->registration->section($section->id)->facultyUserId?->value);
            }
        }
        $other = $this->faculty($f, 'Fictional', 'Other');
        $editor->section($edit($other), $editor->view('sections', $section->id)['revision']);
        self::assertSame($other->value, $f->registration->section($section->id)->facultyUserId?->value);
        self::assertTrue($f->registration->section($section->id)->teaches($partner));
    }

    public function testEveryAssignedInstructorGradesAndARemovedInstructorLosesAccess(): void
    {
        $f = new SisFixture();
        $staff = $f->access->actor;
        $lead = $this->faculty($f, 'Fictional', 'Lead');
        $partner = $this->faculty($f, 'Fictional', 'Partner');
        $student = $f->student($f->user());
        $section = $f->section(20, 0, $lead);
        $f->service->register($student->id, $section->id, true);
        $service = $this->instructors($f);
        $view = $service->add($section->id, $partner, $service->view($section->id)['revision']);
        $gradebook = $this->gradebook($f);
        $f->access->staff = false;
        $f->access->actor = $partner;
        $assignment = new Assignment(
            EntityId::generate(),
            $section->id,
            'Fictional team quiz',
            1000,
            new DateTimeImmutable('2026-08-11'),
        );
        $gradebook->addAssignment($assignment);
        $gradebook->score($assignment->id, $student->id, 900, 0);
        self::assertSame(900, $gradebook->scorePage($student->id, $section->id)['items'][0]['earned_hundredths']);
        $f->access->staff = true;
        $f->access->actor = $staff;
        $service->remove($section->id, $partner, $view['revision']);
        $f->access->staff = false;
        $f->access->actor = $partner;
        $this->expectException(AccessDeniedException::class);
        $gradebook->assignment($assignment->id);
    }

    public function testTeachingListsAndTimetablesIncludeEveryInstructorWhileTheCatalogNamesThePrimary(): void
    {
        $f = new SisFixture();
        $lead = $this->faculty($f, 'Fictional', 'Lead');
        $partner = $this->faculty($f, 'Fictional', 'Partner');
        $section = $f->section(20, 0, $lead);
        $service = $this->instructors($f);
        $directory = new \Infrastructure\Persistence\Repository\SqlWorkspaceRepository(
            $f->sql,
            $f->gradeCatalog(),
            $f->clock,
        );
        $timetable = new \Infrastructure\Persistence\Repository\SqlAcademicTimetableRepository($f->sql);
        self::assertSame([], $directory->records('teaching', $partner, '', null)['items']);
        self::assertSame([], $timetable->sections($partner, $f->term));
        $view = $service->add($section->id, $partner, $service->view($section->id)['revision']);
        self::assertSame(
            [$section->id->value],
            array_column($directory->records('teaching', $partner, '', null)['items'], 'id'),
        );
        $classes = $timetable->sections($partner, $f->term);
        self::assertSame([$section->id->value], array_column($classes, 'id'));
        self::assertTrue($classes[0]['teaching']);
        self::assertSame('Lead', $classes[0]['instructor_family_name']);
        self::assertSame($f->term->value, $timetable->term($partner, $f->term)['id']);
        $catalog = new \Infrastructure\Persistence\Repository\SqlCampusRepository(
            $f->sql,
            $f->clock,
            new \Infrastructure\Portal\SymfonyContentMarkup(),
        );
        $item = $catalog->sections(null, '', null, null, $section->id)['items'][0];
        self::assertSame('Fictional Lead', $item['instructor']);
        self::assertStringNotContainsString('Partner', json_encode($item, JSON_THROW_ON_ERROR));
        $service->remove($section->id, $partner, $view['revision']);
        self::assertSame([], $directory->records('teaching', $partner, '', null)['items']);
        self::assertSame([], $timetable->sections($partner, $f->term));
    }

    public function testPublishedDefinitionsKeepAdditionalInstructorsOnceInOrderWithTheirPrimary(): void
    {
        $base = [
            'course_id' => EntityId::generate()->value,
            'course_version_id' => EntityId::generate()->value,
            'term_id' => EntityId::generate()->value,
            'term_code' => '2026FA',
            'term_starts_on' => '2026-08-01',
            'term_ends_on' => '2026-12-20',
            'code' => 'BIO.101.01',
            'capacity' => 30,
            'faculty_user_id' => '01J0000000000000000000000A',
            'faculty_person_id' => '01J0000000000000000000000B',
            'delivery_mode' => 'in_person',
            'fee_minor' => 0,
            'currency' => 'USD',
            'instruction_starts_on' => '2026-08-24',
            'instruction_ends_on' => '2026-12-18',
        ];
        $first = ['person_id' => '01J0000000000000000000000D', 'user_id' => '01J0000000000000000000000C'];
        $second = ['person_id' => '01J0000000000000000000000F', 'user_id' => '01J0000000000000000000000E'];
        new SectionDefinitionV1($base);
        new SectionDefinitionV1($base + ['additional_instructors' => [$first, $second]]);
        $refused = [
            $base + ['additional_instructors' => []],
            $base + ['additional_instructors' => [$second, $first]],
            $base + ['additional_instructors' => [$first, $first]],
            $base + ['additional_instructors' => [['person_id' => $base['faculty_person_id'],
                'user_id' => $base['faculty_user_id']]]],
            array_replace($base, ['faculty_user_id' => null, 'faculty_person_id' => null])
                + ['additional_instructors' => [$first]],
            $base + ['additional_instructors' => [
                ['user_id' => $first['user_id'], 'person_id' => $first['person_id']],
            ]],
        ];
        foreach ($refused as $data) {
            try {
                new SectionDefinitionV1($data);
                self::fail('An invalid team-teaching definition was accepted.');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTranscriptsNeverReadInstructors(): void
    {
        $root = dirname(__DIR__, 2);
        $paths = [];
        foreach (['src', 'resources'] as $top) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $top));
            foreach ($files as $file) {
                if ($file->isFile() && stripos($file->getPathname(), 'transcript') !== false) {
                    $paths[] = $file->getPathname();
                }
            }
        }
        self::assertGreaterThan(50, count($paths));
        foreach ($paths as $path) {
            self::assertDoesNotMatchRegularExpression(
                '/faculty_user_id|faculty_person_id|additional_instructors|sis_section_instructors|facultyUserId/',
                (string) file_get_contents($path),
                $path,
            );
        }
    }
}
