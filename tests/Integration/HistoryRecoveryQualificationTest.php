<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Http\Middleware\SisPrivacyMiddleware;
use CampusFixture;
use Codefy\Domain\Metadata;
use Defuse\Crypto\Key;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\Event\StudentAccountWasOpened;
use Domain\Finance\ValueObject\AccountId;
use Domain\Person\Person;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\StreamContainedException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\EventSourcing\HistoricalSchemaRegistry;
use Infrastructure\EventSourcing\HistoryDomains;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\EventSourcing\SqlHistoricalEventStore;
use Infrastructure\EventSourcing\SqlHistoricalIntegrityVerifier;
use Infrastructure\EventSourcing\SqlHistoryTriage;
use Infrastructure\EventSourcing\SqlStreamContainment;
use Infrastructure\Persistence\Repository\SqlAddressBookRepository;
use Infrastructure\Persistence\Repository\SqlEducationBackgroundRepository;
use Infrastructure\Persistence\Repository\SqlEmergencyContactsRepository;
use Infrastructure\Persistence\Repository\SqlPersonContactRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Projection\PersonRepairComponent;
use Infrastructure\Projection\SqlPersonProfileReconciliation;
use Infrastructure\Projection\SqlPersonProjectionVerifier;
use PHPUnit\Framework\TestCase;
use Qubus\Http\ServerRequest;
use Qubus\Routing\Handlers\CallableRequestHandler;

/**
 * Emergency recovery qualification for protected event history with fictional records: diagnose isolated and shared
 * failures without logs, restore verified read and write access, and contain an unrecoverable stream without
 * maintenance mode or a reinstall. The Person profile incident stays a dedicated regression case.
 */
final class HistoryRecoveryQualificationTest extends TestCase
{
    private CampusFixture $c;
    private SqlHistoricalEventStore $store;
    private SqlHistoricalIntegrityVerifier $verifier;
    private SqlHistoryTriage $triage;
    private SqlStreamContainment $containment;
    private EntityId $staff;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
    }

    protected function setUp(): void
    {
        $this->c = new CampusFixture();
        $s = $this->c->sis;
        $db = $s->connection->queryBuilder();
        $this->staff = $s->access->actor;
        $codec = new ProtectedEventCodec(EventStoreFixture::config($db));
        $this->store = EventStoreFixture::history($db);
        $this->verifier = new SqlHistoricalIntegrityVerifier($s->sql, $this->store, $codec, new HistoricalSchemaRegistry());
        $this->triage = new SqlHistoryTriage($s->sql, $this->verifier, $codec);
        $this->containment = new SqlStreamContainment($s->sql, $s->transactions, $s->clock, $this->verifier);
    }

    private function triage(): array
    {
        // No application log is needed or consulted.
        $logging = ini_set('log_errors', '0');
        try {
            $result = $this->triage->triage();
            self::assertTrue($result['complete']);
            self::assertFalse($result['records_changed']);
            return $result;
        } finally {
            ini_set('log_errors', (string) $logging);
        }
    }

    private function context(): EventContext
    {
        $s = $this->c->sis;
        return new EventContext($this->staff, $s->clock->now(), EntityId::generate(), reason: 'Fictional posting');
    }

    private function account(): StreamReference
    {
        $stream = new StreamReference(new AccountId(), 'student_account');
        $events = [StudentAccountWasOpened::occur($stream->aggregateId, [
            'student_id' => EntityId::generate()->value,
            'term_id' => $this->c->sis->term->value,
            'currency' => 'USD',
        ], [Metadata::AGGREGATE_TYPE => 'student_account'])->withPlayhead(1)];
        foreach ([2, 3] as $position) {
            $events[] = $this->entry($stream, $position);
        }
        $this->store->append($stream, EntityId::generate(), 0, $this->context(), $events);
        return $stream;
    }

    private function entry(StreamReference $stream, int $position): AccountEntryWasPosted
    {
        return AccountEntryWasPosted::occur($stream->aggregateId, [
            'operation_id' => EntityId::generate()->value,
            'type' => 'charge',
            'minor' => 100,
            'currency' => 'USD',
            'actor_id' => $this->staff->value,
        ], [Metadata::AGGREGATE_TYPE => 'student_account'])->withPlayhead($position);
    }

    private function post(StreamReference $stream, int $expected): void
    {
        $this->store->append($stream, EntityId::generate(), $expected, $this->context(), [
            $this->entry($stream, $expected + 1),
        ]);
    }

    private function head(StreamReference $stream): string
    {
        return (string) $this->c->sis->sql->rows('sis_history_streams', [
            'stream_type' => $stream->type,
            'aggregate_id' => (string) $stream->aggregateId,
        ], 1)[0]['id'];
    }

    private function person(): Person
    {
        $c = $this->c;
        $person = $c->sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Recovery',
            'recovery@example.invalid',
            'fictional_recovery',
            \Codefy\Framework\Support\Password::hash('fictional-recovery-password-long-enough')
        );
        $c->sis->access->actor = $person->ownerUserId;
        $c->contacts->save('Fictional preferred', '0001234', 'Fictional campus address', 0);
        return $person;
    }

    private function repair(): SqlPersonProfileReconciliation
    {
        $c = $this->c;
        $s = $c->sis;
        $down = MaintenanceState::down(300, $s->clock->now());
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn($down);
        return new SqlPersonProfileReconciliation(
            $s->sql,
            $this->store,
            $s->admissions,
            new SqlPersonProfileRepository($s->sql),
            new SqlPersonContactRepository($s->sql, $c->cipher),
            new SqlAddressBookRepository($s->sql, $c->cipher),
            new SqlEmergencyContactsRepository($s->sql, $c->cipher),
            new SqlEducationBackgroundRepository($s->sql, $c->cipher),
            $c->cipher,
            $mode,
            $s->transactions,
        );
    }

    private function profile(Person $person): array
    {
        $c = $this->c;
        return new SqlPersonProjectionVerifier(
            $c->sis->sql,
            $this->store,
            new SqlPersonContactRepository($c->sis->sql, $c->cipher),
            new SqlAddressBookRepository($c->sis->sql, $c->cipher),
            new SqlEmergencyContactsRepository($c->sis->sql, $c->cipher),
            new SqlEducationBackgroundRepository($c->sis->sql, $c->cipher),
        )->verify($person->id)->issues;
    }

    public function testPersonContactIncidentIsAProjectionProblemThatSelectedRepairFixesForReadsAndEdits(): void
    {
        $c = $this->c;
        $person = $this->person();
        $c->sis->sql->update('sis_portal_contacts', ['encrypted_contact' => 'Fictional damaged projection'], [
            'person_id' => $person->id->value,
        ]);
        try {
            $c->contacts->view($person->id);
            self::fail('A damaged contact view opened.');
        } catch (\Throwable) {
            // The original incident: the contact editor fails to open.
        }
        $triage = $this->triage();
        self::assertSame('healthy_journal', $triage['classification']);
        self::assertSame([], $triage['failing_streams']);
        self::assertStringContainsString('selected subject check', $triage['next_step']);
        self::assertSame(['contact'], $this->profile($person));

        $this->repair()->run($person->id, PersonRepairComponent::Contact, true, 500);
        self::assertSame([], $this->profile($person));
        $view = $c->contacts->view($person->id);
        self::assertSame('Fictional preferred', $view['preferred_name']);
        $c->contacts->save('Fictional edited', '0005678', 'Fictional new address', $view['version']);
        self::assertSame('Fictional edited', $c->contacts->view($person->id)['preferred_name']);
        self::assertSame('healthy_journal', $this->triage()['classification']);
    }

    public function testDamagedStreamIsContainedWhileEverythingElseKeepsWorkingAndReleasesOnlyAfterRestore(): void
    {
        $c = $this->c;
        $s = $c->sis;
        $person = $this->person();
        $s->access->actor = $this->staff;
        $damaged = $this->account();
        $healthy = $this->account();
        $reference = $this->head($damaged);
        $row = $s->sql->rows('sis_history_events', ['stream_id' => $reference, 'position' => 2], 1)[0];
        $s->sql->update('sis_history_events', ['sealed_event' => 'Fictional damaged journal'], ['id' => $row['id']]);

        $triage = $this->triage();
        self::assertSame('isolated', $triage['classification']);
        self::assertSame([['stream_reference' => $reference, 'stream_type' => 'student_account',
            'failure' => 'journal_integrity']], $triage['failing_streams']);
        self::assertSame(1, $triage['domains']['finance']['journal_integrity']);
        self::assertGreaterThan(0, $triage['domains']['identity']['verified']);
        self::assertStringNotContainsString('Fictional', json_encode($triage));
        self::assertStringNotContainsString((string) $damaged->aggregateId, json_encode($triage));

        // An interior damaged event is not noticed by an ordinary append; containment stops new writes to it.
        self::assertSame('contained', $this->containment->contain(
            new EntityId($reference),
            'Fictional incident: journal integrity',
            'fictional-operator',
        )['status']);
        self::assertSame('already_contained', $this->containment->contain(
            new EntityId($reference),
            'Fictional incident again',
            'fictional-operator',
        )['status']);
        $before = $s->sql->rows('sis_history_events', ['stream_id' => $reference]);
        try {
            $this->post($damaged, 3);
            self::fail('A contained stream accepted a new event.');
        } catch (StreamContainedException $contained) {
            self::assertStringNotContainsString($reference, $contained->getMessage());
        }
        self::assertSame($before, $s->sql->rows('sis_history_events', ['stream_id' => $reference]));
        self::assertSame(1, $this->triage()['contained_streams']);

        // Everything else keeps working without maintenance mode.
        $this->post($healthy, 3);
        $student = $s->student($s->user());
        $section = $s->section();
        $s->service->register($student->id, $section->id, true);
        $s->access->actor = $person->ownerUserId;
        $view = $c->contacts->view($person->id);
        $c->contacts->save('Fictional during incident', '0004321', 'Fictional address', $view['version']);
        $s->access->actor = $this->staff;

        // The calm message reaches the browser, not a generic server error.
        $response = new SisPrivacyMiddleware()->process(
            new ServerRequest([], [], '/sis/ui/accounts/', 'POST')->withHeader('Accept', 'application/json'),
            new CallableRequestHandler(static fn() => throw new StreamContainedException()),
        );
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('temporarily locked while it is checked', (string) $response->getBody());
        self::assertFalse($response->hasHeader('X-ETSIS-Incident'));

        self::assertSame(
            ['status' => 'still_failing', 'check' => 'failed'],
            $this->containment->release(new EntityId($reference), 'Fictional early release', 'fictional-operator'),
        );
        self::assertSame(
            'still_failing',
            $this->containment->release(new EntityId($reference), 'Fictional forced', 'fictional-operator', true)
                ['status'],
            'A failed check is never released, even after a restore.',
        );
        // An approved isolated restore returns the original verified event.
        $s->sql->update('sis_history_events', ['sealed_event' => $row['sealed_event']], ['id' => $row['id']]);
        self::assertSame('released', $this->containment->release(
            new EntityId($reference),
            'Fictional verified restore approved',
            'fictional-operator',
        )['status']);
        $this->post($damaged, 3);
        $log = $s->sql->rows('sis_history_containment_log', ['stream_id' => $reference]);
        self::assertSame(['contained', 'released'], array_column($log, 'action'));
        self::assertSame([], $this->containment->list());
        self::assertSame('healthy_journal', $this->triage()['classification']);
    }

    public function testMissingKeyIsASharedCauseNamedByKeyIdOnlyAndRestoringTheKeyringIsHealthy(): void
    {
        $s = $this->c->sis;
        $this->person();
        $s->access->actor = $this->staff;
        $this->account();
        $config = EventStoreFixture::config($s->connection->queryBuilder());
        $original = $config->getConfigKey('event_history');
        $replacement = Key::createNewRandomKey()->saveToAsciiSafeString();
        $config->setConfigKey('event_history', ['active_key_id' => 'v2', 'keys' => ['v2' => $replacement]]);
        try {
            $triage = $this->triage();
            self::assertSame('shared_key', $triage['classification']);
            self::assertSame(['v1'], $triage['missing_key_ids']);
            self::assertContains(['key_id' => 'v1', 'events' => $triage['keys'][0]['events'], 'available' => false],
                $triage['keys']);
            self::assertGreaterThan(1, count($triage['domains']));
            self::assertStringContainsString('Never generate replacement keys', $triage['next_step']);
            $text = json_encode($triage);
            self::assertStringNotContainsString($original['keys']['v1'], $text);
            self::assertStringNotContainsString($replacement, $text);
        } finally {
            $config->setConfigKey('event_history', $original);
        }
        self::assertSame('healthy_journal', $this->triage()['classification']);
    }

    public function testSeveralDamagedAreasAreSharedAndTriageResumesFromItsProtectedCursor(): void
    {
        $s = $this->c->sis;
        $person = $this->person();
        $s->access->actor = $this->staff;
        $account = $this->account();
        foreach ([$this->head($account), (string) $s->sql->rows('sis_history_streams', [
            'stream_type' => 'person_profile', 'aggregate_id' => $person->id->value,
        ], 1)[0]['id']] as $stream) {
            $row = $s->sql->rows('sis_history_events', ['stream_id' => $stream, 'position' => 1], 1)[0];
            $s->sql->update('sis_history_events', ['sealed_event' => 'Fictional damage'], ['id' => $row['id']]);
        }
        $result = $this->triage->triage(null, 1, 2000);
        $calls = 1;
        while (!$result['complete']) {
            self::assertSame(1, $result['streams_checked_this_batch']);
            self::assertStringNotContainsString((string) $result['cursor'], print_r($this->triage, true));
            $result = $this->triage->triage($result['cursor'], 1, 2000);
            self::assertLessThan(200, ++$calls);
        }
        self::assertSame('shared', $result['classification']);
        self::assertSame(count($s->sql->rows('sis_history_streams')), $result['streams_checked']);
        self::assertSame(2, count($result['failing_streams']));
        $this->expectException(\InvalidArgumentException::class);
        $this->triage->triage('fictional-private-cursor');
    }

    public function testDomainGroupingAndOperatorInputBounds(): void
    {
        foreach (
            [
            'person_profile' => 'identity', 'student_account' => 'finance', 'registration_request' => 'registration',
            'student_standing' => 'student_lifecycle', 'imported_course_history' => 'imports',
            'aid_package' => 'aid', 'academic_credit' => 'academic_records', 'application' => 'admissions',
            'fictional_unknown' => 'other',
            ] as $type => $area
        ) {
            self::assertSame($area, HistoryDomains::of($type), $type);
        }
        foreach (['', 'abc', str_repeat('x', 501)] as $reason) {
            try {
                $this->containment->contain(EntityId::generate(), $reason, 'operator');
                self::fail('A missing or oversized reason was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame([], $this->c->sis->sql->rows('sis_history_containment_log'));
            }
        }
        self::assertSame(
            'not_found',
            $this->containment->contain(EntityId::generate(), 'Fictional reason', 'operator')['status'],
        );
        self::assertSame('not_contained', $this->containment->release(
            EntityId::generate(),
            'Fictional reason',
            'operator',
        )['status']);
        $this->expectException(\InvalidArgumentException::class);
        $this->triage->triage(null, 501);
    }
}
