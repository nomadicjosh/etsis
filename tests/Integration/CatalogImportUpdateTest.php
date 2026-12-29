<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Import\Enum\CatalogImportTarget;
use Domain\Import\Service\PersonImportService;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Import\LeaguePersonCsvMapper;
use Infrastructure\Persistence\Repository\SqlPersonImportRepository;
use Tests\Support\MessyLegacyExport;
use PHPUnit\Framework\TestCase;
use SisFixture;

/** "Update records from this source" for catalog destinations, and the messy legacy export for people and catalog. */
final class CatalogImportUpdateTest extends TestCase
{
    private const array CORE = ['external_id' => 0, 'code' => 1, 'title' => 2];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/MessyLegacyExport.php';
    }

    private function apply(SisFixture $f, CatalogImportTarget $target, string $csv, string $mode = 'add', array $mapping = self::CORE): array
    {
        $review = $f->imports()->preview('legacy', $csv, $mapping, target: $target, mode: $mode);
        self::assertTrue($review['ready'], json_encode($review['plan'] ?? $review['errors'] ?? []));
        return $f->imports()->commit('legacy', $csv, $mapping, $review['review_token'], target: $target, mode: $mode);
    }

    public function testReferencesAreRenamedOnlyForRowsThisSourceImportedAndCodesStayFixed(): void
    {
        $f = new SisFixture();
        $this->apply($f, CatalogImportTarget::Department, "ID,Code,Name\nD-1,HIST,History\nD-2,ARTS,Arts\n");
        $events = $f->sql->rows('sis_history_events');
        $csv = "ID,Code,Name\nD-1,HIST,History and Archives\nD-2,ARTS,Arts\nD-9,NEW,New department\n";
        $review = $f->imports()->preview('legacy', $csv, self::CORE, target: CatalogImportTarget::Department, mode: 'update');
        self::assertSame(['update', 'skip', 'omitted'], array_column($review['plan'], 'action'));
        self::assertSame([['field' => 'title', 'before' => 'History', 'after' => 'History and Archives']], $review['plan'][0]['changes']);
        self::assertTrue($review['ready']);
        $result = $f->imports()->commit('legacy', $csv, self::CORE, $review['review_token'], target: CatalogImportTarget::Department, mode: 'update');
        self::assertSame([0, 1, 1, 1], [$result['imported'], $result['linked'], $result['skipped'], $result['omitted']]);
        $rows = $f->sql->rows('sis_catalog_classifications', ['kind' => 'department']);
        self::assertSame(['ARTS' => 'Arts', 'HIST' => 'History and Archives'], array_column($rows, 'title', 'code') + []);
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([], $f->sql->rows('sis_catalog_classifications', ['code' => 'NEW']));
        // A code change is a conflict; the review is not ready.
        $renamed = $f->imports()->preview('legacy', "ID,Code,Name\nD-1,HISTORY,History and Archives\n", self::CORE, target: CatalogImportTarget::Department, mode: 'update');
        self::assertSame('conflict', $renamed['plan'][0]['action']);
        self::assertFalse($renamed['ready']);
        // Resubmitting the applied file changes nothing.
        $again = $f->imports()->preview('legacy', $csv, self::CORE, target: CatalogImportTarget::Department, mode: 'update');
        self::assertSame(['skip', 'skip', 'omitted'], array_column($again['plan'], 'action'));
    }

    public function testCoursesAndProgramsUpdateOnlyWorkingDefinitionsAndPublishedOnesAreConflicts(): void
    {
        $f = new SisFixture();
        $mapping = ['external_id' => 0, 'code' => 1, 'title' => 2, 'credits' => 3];
        $this->apply($f, CatalogImportTarget::Course, "ID,Code,Title,Credits\nC-1,HIST101,World History,3\nC-2,ARTS101,Drawing,3\n", 'add', $mapping);
        $active = $f->sql->one('sis_courses', ['code' => 'ARTS101']);
        $f->sql->update('sis_courses', ['active' => 1], ['id' => $active['id']]);
        $csv = "ID,Code,Title,Credits\nC-1,HIST101,World History I,4\nC-2,ARTS101,Drawing I,3\n";
        $review = $f->imports()->preview('legacy', $csv, $mapping, target: CatalogImportTarget::Course, mode: 'update');
        self::assertSame(['update', 'conflict'], array_column($review['plan'], 'action'));
        self::assertSame(['title', 'credits_milli'], array_column($review['plan'][0]['changes'], 'field'));
        self::assertStringContainsString('published or active', $review['plan'][1]['message']);
        $csv = "ID,Code,Title,Credits\nC-1,HIST101,World History I,4\n";
        $this->apply($f, CatalogImportTarget::Course, $csv, 'update', $mapping);
        $course = $f->sql->one('sis_courses', ['code' => 'HIST101']);
        self::assertSame(['World History I', 4000, 0], [$course['title'], (int) $course['credits_milli'], (int) $course['active']]);
        self::assertSame('Drawing', $f->sql->one('sis_courses', ['code' => 'ARTS101'])['title']);

        $this->apply($f, CatalogImportTarget::Program, "ID,Code,Title\nP-1,HIST,History\n");
        $program = $f->sql->one('sis_programs', ['code' => 'HIST']);
        $update = "ID,Code,Title\nP-1,HIST,History (BA)\n";
        $this->apply($f, CatalogImportTarget::Program, $update, 'update');
        self::assertSame('History (BA)', $f->sql->one('sis_programs', ['id' => $program['id']])['title']);
        // Once a program has an academic-year publication, the import refuses to change it.
        $f->sql->execute('PRAGMA foreign_keys = OFF');
        $f->sql->insert('sis_program_catalog_details', ['id' => EntityId::generate()->value,
            'program_id' => $program['id'], 'academic_year_code' => '2026-2027', 'stream_version' => 1]);
        $published = $f->imports()->preview('legacy', "ID,Code,Title\nP-1,HIST,History (Hons)\n", self::CORE, target: CatalogImportTarget::Program, mode: 'update');
        self::assertSame('conflict', $published['plan'][0]['action']);
    }

    public function testMessyPeopleExportFlagsEveryProblemRowAndRejectsWindows1252(): void
    {
        $f = new SisFixture();
        $people = new PersonImportService(
            new LeaguePersonCsvMapper(),
            new SqlPersonImportRepository($f->sql, $f->admissions),
            $f->registrationService(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->dropCipher,
            $f->clock,
        );
        $mapping = ['given_name' => 0, 'family_name' => 1, 'email' => 2];
        foreach ([',', ';', "\t"] as $delimiter) {
            $review = $people->analyze(MessyLegacyExport::people($delimiter), $mapping, $delimiter, 'Fictional intake');
            self::assertSame(['fname', 'lname', 'email'], $review['headers']);
            $flagged = array_map(static fn(array $row): bool => $row['issues'] !== [], $review['rows']);
            // Clean, existing-in-another-case, two duplicates, blank, too long, formula, bad email.
            self::assertSame([false, false, true, true, true, true, true, true], $flagged, json_encode($delimiter));
            self::assertFalse($review['ready']);
            self::assertSame('Avery', $review['rows'][0]['given_name']);
        }
        try {
            $people->analyze(MessyLegacyExport::windows1252Students(), [], ',', 'Fictional intake');
            self::fail('Windows-1252 text was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('UTF-8', $error->getMessage());
        }
        self::assertSame([], $f->sql->rows('sis_persons'));
    }

    public function testMessyProgramExportFlagsBadRowsAndDuplicateCodesAcrossLetterCase(): void
    {
        $f = new SisFixture();
        $mapping = ['external_id' => 0, 'code' => 1, 'title' => 2];
        $review = $f->imports()->preview('legacy', MessyLegacyExport::programs(), $mapping, target: CatalogImportTarget::Program);
        self::assertFalse($review['ready']);
        self::assertSame(['row_4', 'row_5', 'row_6', 'row_7'], array_column($review['errors'], 'field'));
        $clean = "progID;acadProgCode;acadProgTitle\nP-1 ;hist ;History \nP-2;HIST;History duplicate\nP-7;ARTS;Fine Arts\n";
        $review = $f->imports()->preview('legacy', $clean, $mapping, ';', target: CatalogImportTarget::Program);
        self::assertSame(['create', 'conflict', 'create'], array_column($review['plan'], 'action'));
        self::assertSame('HIST', $review['plan'][0]['code']);
        self::assertSame('History', $review['plan'][0]['title']);
    }
}
