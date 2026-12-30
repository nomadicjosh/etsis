<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Import\Event\ImportedStudentRecordWasCorrected;
use Domain\Import\Event\ImportedStudentRecordWasRejected;
use Domain\Import\Event\ImportedStudentRecordWasVerified;
use Domain\Import\Event\StudentRecordWasImported;
use Domain\Import\ImportedStudentRecord;
use Domain\Import\Service\StudentImportService;
use Domain\Import\ValueObject\ImportedStudentRecordId;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Tests\Support\MessyLegacyExport;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class StudentImportTest extends TestCase
{
    private const string REASON = 'Fictional move from the older student system';

    private function fixture(): SisFixture
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/MessyLegacyExport.php';
        $f = new SisFixture();
        return $f;
    }

    private function request(string $csv, string $mode = 'add', array $choices = [], string $delimiter = ','): array
    {
        return ['source' => 'Legacy-SIS', 'csv' => $csv, 'mapping' => MessyLegacyExport::STUDENT_MAPPING,
            'delimiter' => $delimiter, 'reason' => self::REASON, 'mode' => $mode, 'choices' => $choices];
    }

    /** Reviews and confirms one batch directly, the way a worker batch does. */
    private function confirm(StudentImportService $service, array $request, ?EntityId $job = null): array
    {
        $preview = $service->preview($request);
        self::assertTrue($preview['ready'], json_encode($preview['plan']));
        return $service->commit($request + ['job_id' => ($job ?? EntityId::generate())->value], $preview['review_token']);
    }

    private function clean(array $labels): string
    {
        return MessyLegacyExport::students(',', true, $labels);
    }

    private function events(SisFixture $f, string $record): array
    {
        $page = $f->historyStore()->page(new StreamReference(
            new ImportedStudentRecordId($record),
            ImportedStudentRecord::STREAM,
        ));
        return $page->events;
    }

    public function testReviewRecordsNothingAndConfirmationCreatesPersonAndUnverifiedRecordWithHonestProvenance(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        $events = $f->sql->rows('sis_history_events');
        $preview = $service->preview($this->request($this->clean(['clean active, trailing spaces, lower-case codes'])));
        self::assertTrue($preview['ready']);
        self::assertSame('create', $preview['plan'][0]['action']);
        self::assertSame('avery.quill@example.test', $preview['plan'][0]['values']['email']);
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([], $f->sql->rows('sis_persons'));
        self::assertStringNotContainsString('example.test', $preview['review_token']);
        $f->clock->time = $f->clock->now()->modify('+1 minute');
        $job = EntityId::generate();
        $result = $service->commit($this->request($this->clean([
            'clean active, trailing spaces, lower-case codes',
        ])) + ['job_id' => $job->value], $preview['review_token']);
        self::assertSame(['imported' => 1, 'linked' => 0, 'skipped' => 0, 'omitted' => 0], $result);
        $record = $f->sql->rows('sis_student_imports')[0];
        self::assertSame(['unverified', 'legacy-sis', 'L-1001', 'l-1001', $job->value, 'active', 1], [
            $record['state'], $record['source'], $record['external_id'], $record['external_key'], $record['job_id'],
            $record['status'], (int) $record['version'],
        ]);
        self::assertSame($f->program->value, $record['program_id']);
        self::assertSame($f->term->value, $record['start_term_id']);
        // The person exists, with a linked account awaiting private setup; no student exists yet.
        $person = $f->sql->one('sis_persons', ['id' => $record['person_id']]);
        self::assertSame(['Avery', 'Quill'], [$person['given_name'], $person['family_name']]);
        self::assertNotNull($person['owner_user_id']);
        self::assertCount(1, $f->sql->rows('sis_account_setup'));
        self::assertSame([], $f->sql->rows('sis_students'));
        self::assertSame([], $f->sql->rows('sis_student_programs'));
        // One honest import fact: who confirmed it, when (now, never backdated), why, and from where.
        $stored = $this->events($f, $record['id']);
        self::assertCount(1, $stored);
        self::assertInstanceOf(StudentRecordWasImported::class, $stored[0]->event);
        $payload = $stored[0]->event->payload();
        self::assertSame(['legacy-sis', 'L-1001', $job->value, $record['person_id'], true], [
            $payload['source'], $payload['source_record'], $payload['job_id'], $payload['person_id'],
            $payload['person_created'],
        ]);
        self::assertSame(['program_id' => $f->program->value, 'start_term_id' => $f->term->value,
            'status' => 'active', 'end_term_id' => null], ImportedStudentRecord::ordered($payload['facts']));
        self::assertSame($f->access->actor->value, $stored[0]->context->actor?->value);
        self::assertSame(self::REASON, $stored[0]->context->reason);
        self::assertSame($f->clock->now()->getTimestamp(), $stored[0]->context->effectiveAt?->getTimestamp());
        $types = array_column($f->sql->rows('sis_history_events'), 'event_type');
        foreach ($types as $type) {
            self::assertStringNotContainsString('Matriculat', $type);
            self::assertStringNotContainsString('Admission', $type);
        }
        // The same reviewed source cannot be added twice.
        $again = $service->preview($this->request($this->clean(['clean active, trailing spaces, lower-case codes'])));
        self::assertFalse($again['ready']);
        self::assertSame('conflict', $again['plan'][0]['action']);
    }

    public function testExistingEmailIsAConflictUntilStaffExplicitlyLinkThatPersonAndNoSecondPersonIsCreated(): void
    {
        $f = $this->fixture();
        $existing = $f->registrationService()->staff(
            EntityId::generate(),
            'Existing',
            'Person',
            'existing.person@example.test',
        )->id;
        $service = $f->studentImports();
        $csv = $this->clean(['person who already exists']);
        $preview = $service->preview($this->request($csv));
        self::assertFalse($preview['ready']);
        self::assertSame('conflict', $preview['plan'][0]['action']);
        self::assertSame($existing->value, $preview['plan'][0]['match']['person_id']);
        // A link naming some other person is refused.
        $wrong = $service->preview($this->request($csv, 'add', [
            ['external_id' => 'L-1009', 'action' => 'link', 'person_id' => EntityId::generate()->value],
        ]));
        self::assertFalse($wrong['ready']);
        $persons = count($f->sql->rows('sis_persons'));
        $result = $this->confirm($service, $this->request($csv, 'add', [
            ['external_id' => 'L-1009', 'action' => 'link', 'person_id' => $existing->value],
        ]));
        self::assertSame(1, $result['linked']);
        self::assertCount($persons, $f->sql->rows('sis_persons'));
        $record = $f->sql->rows('sis_student_imports')[0];
        self::assertSame([$existing->value, 0], [$record['person_id'], (int) $record['person_created']]);
        self::assertFalse($this->events($f, $record['id'])[0]->event->payload()['person_created']);
        // Leaving a row out is also an explicit choice.
        $left = $service->preview($this->request($this->clean(['inactive']), 'add', [
            ['external_id' => 'L-1014', 'action' => 'skip'],
        ]));
        self::assertSame('omitted', $left['plan'][0]['action']);
        self::assertFalse($left['ready']);
    }

    public function testAnExistingStudentCannotBeLinkedAndUnresolvedCodesAndDuplicatesAreConflicts(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        // A person who became a student (here through a verified import) cannot be linked again.
        $this->confirm($service, $this->request($this->clean(['inactive'])));
        $first = $f->sql->rows('sis_student_imports')[0];
        $f->importedStudentReview()->verify(new EntityId($first['id']), 1, 'Fictional check');
        $csv = "stuID,fname,lname,email,acadProgCode,startTerm,endTerm,currStatus\n" .
        "OTHER-9,Logan,Mbeki,logan.mbeki@example.test,BSCS,2026FA,,A\n";
        $plan = $service->preview(['source' => 'other-system'] + $this->request($csv))['plan'][0];
        self::assertSame('conflict', $plan['action']);
        self::assertStringContainsString('already a student', $plan['message']);
        $preview = $service->preview($this->request(MessyLegacyExport::students()));
        $byLabel = [];
        foreach (MessyLegacyExport::studentRows() as $index => $row) {
            $byLabel[$row[0]] = $preview['plan'][$index];
        }
        self::assertFalse($preview['ready']);
        self::assertSame('create', $byLabel['clean active, trailing spaces, lower-case codes']['action']);
        self::assertSame('create', $byLabel['withdrawn with end term']['action']);
        self::assertSame('graduated', $byLabel['graduated, mixed-case codes and status word']['values']['status']);
        foreach (
            [
                'duplicate source ID differing only by case (1)', 'duplicate source ID differing only by case (2)',
                'unknown program code', 'unknown term code', 'invalid date where a term belongs',
                'one person with two programs (1)', 'one person with two programs (2)',
            ] as $label
        ) {
            self::assertSame('conflict', $byLabel[$label]['action'], $label);
        }
        $invalid = ['blank required email', 'very long name', 'spreadsheet formula', 'unknown status',
            'active with end term'];
        foreach ($invalid as $label) {
            self::assertSame('invalid', $byLabel[$label]['action'], $label);
        }
        self::assertSame('conflict', $byLabel['inactive']['action']);
        self::assertCount(1, $f->sql->rows('sis_student_imports'));
    }

    public function testUnverifiedRecordsAreExcludedFromStudentCalculationsUntilVerifiedThenTheProgramIsCurrent(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        $students = count($f->sql->rows('sis_students'));
        $this->confirm($service, $this->request($this->clean([
            'clean active, trailing spaces, lower-case codes', 'withdrawn with end term',
        ])));
        // No student row means no registration eligibility, load, standing, degree progress, census, 1098-T or
        // reporting count can include an unverified record.
        self::assertCount($students, $f->sql->rows('sis_students'));
        $review = $f->importedStudentReview();
        $page = $review->page();
        self::assertCount(2, $page['items']);
        self::assertTrue($page['can_decide']);
        $first = $page['items'][0];
        $review->verify(new EntityId($first['id']), $first['version'], 'Fictional registrar check of the source');
        $record = $f->sql->one('sis_student_imports', ['id' => $first['id']]);
        self::assertSame(['verified', 2], [$record['state'], (int) $record['version']]);
        $student = $f->sql->one('sis_students', ['id' => $record['student_id']]);
        self::assertSame([$record['person_id'], $f->program->value, $f->term->value], [
            $student['person_id'], $student['primary_program_id'], $student['entry_term_id'],
        ]);
        $assignment = $f->sql->one('sis_student_programs', ['id' => $record['assignment_id']]);
        self::assertSame($first['status'] === 'active' ? 'active' : 'closed', $assignment['status']);
        self::assertSame($first['status'] === 'active' ? 1 : 0, (int) $student['active']);
        $stored = $this->events($f, $first['id']);
        self::assertInstanceOf(ImportedStudentRecordWasVerified::class, $stored[1]->event);
        self::assertSame('Fictional registrar check of the source', $stored[1]->context->reason);
        self::assertSame($stored[0]->event->payload()['decision_id'], $stored[1]->event->payload()['previous_decision_id']);
        // A repeated reply is harmless; a stale version is refused.
        $review->verify(new EntityId($first['id']), $first['version'], 'Fictional registrar check of the source');
        self::assertCount(2, $this->events($f, $first['id']));
        $second = $page['items'][1];
        $f->sql->update('sis_student_imports', ['version' => 9], ['id' => $second['id']]);
        try {
            $review->verify(new EntityId($second['id']), $second['version'], 'Fictional check');
            self::fail('A stale version was verified.');
        } catch (ConcurrentModificationException) {
        }
        $stale = $f->sql->one('sis_student_imports', ['id' => $second['id']]);
        self::assertSame('unverified', $stale['state']);
        self::assertSame([], $f->sql->rows('sis_students', ['person_id' => $stale['person_id']]));
    }

    public function testBulkVerificationNeedsTheReviewedCountAndRejectionKeepsTheRecord(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        $job = EntityId::generate();
        $this->confirm($service, $this->request($this->clean([
            'clean active, trailing spaces, lower-case codes', 'withdrawn with end term',
            'graduated, mixed-case codes and status word', 'inactive',
        ])), $job);
        $review = $f->importedStudentReview();
        $page = $review->page('unverified', $job);
        self::assertSame(4, $page['job_unverified']);
        $reject = array_values(array_filter($page['items'], static fn(array $item): bool => $item['external_id'] === 'L-1014'))[0];
        $review->reject(new EntityId($reject['id']), $reject['version'], 'Fictional duplicate in the source system');
        $rejected = $f->sql->one('sis_student_imports', ['id' => $reject['id']]);
        self::assertSame('rejected', $rejected['state']);
        self::assertInstanceOf(ImportedStudentRecordWasRejected::class, $this->events($f, $reject['id'])[1]->event);
        self::assertNotNull($f->sql->rows('sis_persons', ['id' => $rejected['person_id']], 1)[0] ?? null);
        try {
            $review->verifyJob($job, 4, 'Fictional bulk check');
            self::fail('A changed job count was verified.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame([], $f->sql->rows('sis_students', ['person_id' => $rejected['person_id']]));
        $result = $review->verifyJob($job, 3, 'Fictional bulk check');
        self::assertSame(['verified' => 3, 'remaining' => 0], $result);
        self::assertCount(3, $f->sql->rows('sis_student_imports', ['state' => 'verified']));
        $closed = array_column($f->sql->rows('sis_student_programs'), 'status');
        sort($closed);
        self::assertSame(['active', 'closed', 'closed'], $closed);
        // Rejected and verified records are final.
        try {
            $review->verify(new EntityId($reject['id']), 2, 'Fictional late check');
            self::fail('A rejected record was verified.');
        } catch (ConcurrentModificationException) {
        }
        self::assertCount(3, $review->page('verified')['items']);
        self::assertCount(1, $review->page('rejected')['items']);
    }

    public function testUpdateModeCorrectsOnlyUnverifiedRecordsFromThisSourceAndListsTheRest(): void
    {
        $f = $this->fixture();
        $spring = EntityId::generate();
        $f->sql->insert('sis_terms', ['id' => $spring->value, 'code' => '2027SP', 'starts_on' => '2027-01-10',
            'ends_on' => '2027-05-10', 'add_drop_ends_on' => '2027-01-20']);
        $service = $f->studentImports();
        $this->confirm($service, $this->request($this->clean([
            'clean active, trailing spaces, lower-case codes', 'withdrawn with end term',
        ])));
        $verified = $f->sql->one('sis_student_imports', ['external_id' => 'L-1002']);
        $f->importedStudentReview()->verify(new EntityId($verified['id']), 1, 'Fictional check');
        $csv = "stuID,fname,lname,email,acadProgCode,startTerm,endTerm,currStatus\n" .
        "L-1001,Avery,Quill-Lane,avery.quill@example.test,BSCS,2027SP,,A\n" .
        "L-1002,Blair,Okafor,blair.okafor@example.test,BSCS,2027SP,2027SP,W\n" .
        "L-7777,New,Person,new.person@example.test,BSCS,2026FA,,A\n";
        $preview = $service->preview($this->request($csv, 'update'));
        [$update, $refused, $unmatched] = $preview['plan'];
        self::assertSame('update', $update['action']);
        self::assertSame([['field' => 'start_term_id', 'before' => '2026FA', 'after' => '2027SP']], $update['changes']);
        self::assertSame(['before' => ['Avery', 'Quill'], 'after' => ['Avery', 'Quill-Lane']], $update['name']);
        self::assertSame('conflict', $refused['action']);
        self::assertStringContainsString('verified', $refused['message']);
        self::assertSame('omitted', $unmatched['action']);
        self::assertFalse($preview['ready']);
        $csv = implode("\n", array_slice(explode("\n", $csv), 0, 2)) . "\n" .
        "L-7777,New,Person,new.person@example.test,BSCS,2026FA,,A\n";
        $persons = count($f->sql->rows('sis_persons'));
        $this->confirm($service, $this->request($csv, 'update'));
        self::assertCount($persons, $f->sql->rows('sis_persons'));
        $record = $f->sql->one('sis_student_imports', ['external_id' => 'L-1001']);
        self::assertSame([$spring->value, 2], [$record['start_term_id'], (int) $record['version']]);
        $stored = $this->events($f, $record['id']);
        self::assertInstanceOf(ImportedStudentRecordWasCorrected::class, $stored[1]->event);
        $payload = $stored[1]->event->payload();
        self::assertSame($f->term->value, $payload['before']['start_term_id']);
        self::assertSame($spring->value, $payload['after']['start_term_id']);
        // The original import fact is retained unchanged.
        self::assertSame($f->term->value, $stored[0]->event->payload()['facts']['start_term_id']);
        self::assertSame('Quill-Lane', $f->sql->one('sis_persons', ['id' => $record['person_id']])['family_name']);
        // An email change is a conflict; update mode never changes sign-in addresses.
        $email = "stuID,fname,lname,email,acadProgCode,startTerm,endTerm,currStatus\n" .
        "L-1001,Avery,Quill-Lane,avery.new@example.test,BSCS,2027SP,,A\n";
        $plan = $service->preview($this->request($email, 'update'))['plan'][0];
        self::assertSame('conflict', $plan['action']);
        self::assertStringContainsString('Email', $plan['message']);
        // Resubmitting the same file changes nothing.
        $same = $service->preview($this->request($csv, 'update'));
        self::assertSame(['skip', 'omitted'], array_column($same['plan'], 'action'));
    }

    public function testPermissionsAreCheckedForImportListingAndDecisions(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        $this->confirm($service, $this->request($this->clean(['inactive'])));
        $f->access->staff = false;
        $f->access->grants = ['sis:import:manage', 'sis:person:manage'];
        try {
            $service->preview($this->request($this->clean(['withdrawn with end term'])));
            self::fail('Import without the registration duty.');
        } catch (AccessDeniedException) {
        }
        $review = $f->importedStudentReview();
        try {
            $review->page();
            self::fail('Listing without student read access.');
        } catch (AccessDeniedException) {
        }
        $f->access->grants = ['sis:student:read'];
        $page = $review->page();
        self::assertFalse($page['can_decide']);
        try {
            $review->verify(new EntityId($page['items'][0]['id']), 1, 'Fictional check');
            self::fail('Verification without the decision duty.');
        } catch (AccessDeniedException) {
        }
        self::assertSame([], $f->sql->rows('sis_students'));
        self::assertNotEmpty(array_filter(
            $f->sql->rows('sis_audit'),
            static fn(array $row): bool => $row['action'] === 'student_import.review_opened',
        ));
    }

    public function testMessyExportIsHandledInEveryDelimiterAndWindows1252IsRejected(): void
    {
        $f = $this->fixture();
        $service = $f->studentImports();
        $plans = [];
        foreach ([',', ';', "\t"] as $delimiter) {
            $preview = $service->preview($this->request(MessyLegacyExport::students($delimiter), 'add', [], $delimiter));
            $plans[] = array_column($preview['plan'], 'action');
        }
        self::assertSame($plans[0], $plans[1]);
        self::assertSame($plans[0], $plans[2]);
        try {
            $service->preview($this->request(MessyLegacyExport::windows1252Students()));
            self::fail('Windows-1252 text was accepted.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('UTF-8', $error->getMessage());
        }
        // Leave out every row that cannot be imported; the rest import cleanly.
        $preview = $service->preview($this->request(MessyLegacyExport::students()));
        $choices = [];
        foreach ($preview['plan'] as $item) {
            if (in_array($item['action'], ['conflict', 'invalid'], true) && $item['external_id'] !== '') {
                $choices[] = ['external_id' => $item['external_id'], 'action' => 'skip'];
            }
        }
        $choices = array_values(array_unique($choices, SORT_REGULAR));
        $preview = $service->preview($this->request(MessyLegacyExport::students(), 'add', $choices));
        self::assertTrue($preview['ready'], json_encode(array_column($preview['plan'], 'action')));
        self::assertSame(5, $preview['summary']['create']);
    }

    public function testQueuedImportRunsInServerBatchesAndAnAcceptedResubmissionChangesNothing(): void
    {
        $f = $this->fixture();
        $f->registrationService();
        $f->sql->update('users', ['token' => 'fictional-command-token', 'password' => 'fictional-disabled-test-hash'], [
            'user_id' => $f->access->actor->value,
        ]);
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql);
        foreach (['sis:import:manage', 'sis:person:manage', 'sis:registration:manage'] as $name) {
            $permission = $f->sql->one('sis_access_permissions', ['name' => $name]);
            $roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $f->access->actor,
                new EntityId($permission['id']),
                true,
            );
        }
        $repo = new \Infrastructure\Persistence\Repository\SqlImportQueueRepository($f->sql);
        $queue = new \Domain\Import\Service\ImportQueueService(
            $repo,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->dropCipher,
            $f->clock,
        );
        require_once dirname(__DIR__) . '/Support/PhotoFixture.php';
        require_once dirname(__DIR__) . '/Support/NoRemoteImports.php';
        $worker = new \Domain\Import\Service\ImportWorker(
            $repo,
            new \Infrastructure\Import\ReviewedImportBatchProcessor(
                $f->imports(),
                new \Domain\Import\Service\PersonImportService(
                    new \Infrastructure\Import\LeaguePersonCsvMapper(),
                    new \Infrastructure\Persistence\Repository\SqlPersonImportRepository($f->sql, $f->admissions),
                    $f->registrationService(),
                    $f->access,
                    $f->transactions,
                    $f->audit,
                    $f->dropCipher,
                    $f->clock,
                ),
                $roles,
                new \Infrastructure\Security\SqlLoginAccountStateReader($f->sql),
                \Tests\Support\PhotoFixture::imports($f),
                $f->studentImports(),
                $f->courseHistoryImports(),
                $f->openingBalanceImports(),
            ),
            $roles,
            $f->transactions,
            $f->audit,
            $f->dropCipher,
            $f->clock,
            new \Tests\Support\NoRemoteImports(),
        );
        $csv = MessyLegacyExport::BOM . "stuID;fname;lname;email;acadProgCode;startTerm;endTerm;currStatus\r\n";
        for ($i = 1; $i <= 12; $i++) {
            $csv .= "Q-$i;Fictional$i;Queued;queued$i@example.test;bscs;2026fa;;A\r\n";
        }
        $request = \Domain\Import\Service\StudentImportService::request($this->request($csv, 'add', [], ';'));
        $request['choices'] = [];
        $service = $f->studentImports();
        $review = $queue->stage('students', $request, $service->preview($request));
        self::assertSame([], $f->sql->rows('sis_student_imports'));
        $submitted = $queue->submit($review['review_token']);
        self::assertSame('queued', $submitted['state']);
        self::assertStringNotContainsString('example.test', json_encode($f->sql->rows('sis_import_artifacts')));
        self::assertSame('processed', $worker->runOne());
        self::assertCount(10, $f->sql->rows('sis_student_imports'));
        self::assertSame('completed', $worker->runOne());
        self::assertCount(12, $f->sql->rows('sis_student_imports'));
        self::assertSame([], $f->sql->rows('sis_students'));
        self::assertSame(12, $queue->status(new EntityId($review['job_id']))['imported']);
        // Confirming the same review again returns the finished job and writes nothing.
        $events = count($f->sql->rows('sis_history_events'));
        self::assertSame('completed', $queue->submit($review['review_token'])['state']);
        self::assertSame('idle', $worker->runOne());
        self::assertCount($events, $f->sql->rows('sis_history_events'));
        $jobs = array_unique(array_column($f->sql->rows('sis_student_imports'), 'job_id'));
        self::assertSame([$review['job_id']], array_values($jobs));
        // A second review of the same file finds every row already imported.
        self::assertFalse($service->preview($request)['ready']);
    }
}
