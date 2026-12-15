<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\ValueObject\RegistrationBatchSelection;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\EventSourcing\HistoryVerificationStage;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use Infrastructure\Persistence\Repository\SqlAcademicCreditRepository;
use Infrastructure\Persistence\Repository\SqlEnrollmentHistoryRepository;
use Infrastructure\Projection\SqlRegistrationRecovery;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tests\Support\WorkflowRecoveryFixture;

/** Real process loss against disposable fictional storage; no application database is used. */
final class WorkflowRecoveryTest extends TestCase
{
    private WorkflowRecoveryFixture $fixture;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('The process-loss checks require POSIX signals.');
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $this->fixture = new WorkflowRecoveryFixture();
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->close();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPersonRecoveryRestoresVerifiedViewsIdentifiersAndAccountLinks(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        $s = $this->fixture->sis;
        $campus = new \CampusFixture($s);
        $person = $s->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Profile',
            'stale-view@example.invalid',
            'fictional_stale_view',
            \Codefy\Framework\Support\Password::hash('fictional-profile-password-long-enough'),
        );
        $s->access->actor = $person->ownerUserId;
        $table = 'sis_portal_contacts';
        $key = ['person_id' => $person->id->value];
        $campus->contacts->save('First', '00012345', '', 0);
        $earlier = $s->sql->one($table, $key);
        $campus->contacts->save('Latest', '00012345', '', 1);
        $latest = $s->sql->one($table, $key);
        $mode = $this->createStub(MaintenanceMode::class);
        $maintenance = MaintenanceState::down(300, $s->clock->now());
        $mode->method('status')->willReturnCallback(static function () use (&$maintenance): MaintenanceState {
            return $maintenance;
        });
        $repair = new \Infrastructure\Projection\SqlPersonProfileReconciliation(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlPersonContactRepository($s->sql, $campus->cipher),
            new \Infrastructure\Persistence\Repository\SqlAddressBookRepository($s->sql, $campus->cipher),
            new \Infrastructure\Persistence\Repository\SqlEmergencyContactsRepository($s->sql, $campus->cipher),
            new \Infrastructure\Persistence\Repository\SqlEducationBackgroundRepository($s->sql, $campus->cipher),
            $campus->cipher,
            $mode,
            $s->transactions,
        );
        $app = new \Codefy\Framework\Application(['basePath' => dirname(__DIR__, 2)]);
        $app->delegate($repair::class, static fn() => $repair);
        $command = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcilePersonProfileCommand($app),
        );
        $options = ['--person' => $person->id->value, '--component' => 'contact', '--json' => true];
        $check = static function (array $extra, string $status) use ($command, $options): void {
            $command->execute($extra + $options);
            self::assertSame(
                ['status' => $status],
                json_decode($command->getDisplay(), true, flags: JSON_THROW_ON_ERROR),
            );
        };
        $journal = static function () use ($s): array {
            $fingerprints = [];
            foreach (['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit', 'users']
                as $table
            ) {
                $rows = array_map(static fn(array $row): string => hash('sha256', serialize($row)), $s->sql->rows($table));
                sort($rows);
                $fingerprints[$table] = $rows;
            }
            return $fingerprints;
        };
        $before = $journal();
        $s->sql->update($table, ['version' => 1], $key);
        $check(['--restore-stale' => true, '--apply' => true], 'unsupported_projection');
        $s->sql->update($table, ['encrypted_contact' => $earlier['encrypted_contact']], $key);
        $check([], 'unsupported_projection');
        $check(['--restore-stale' => true], 'needs_reconciliation');
        self::assertSame($earlier, $s->sql->one($table, $key));
        $check(['--restore-stale' => true, '--apply' => true], 'applied');
        $check([], 'ready');
        $restored = $s->sql->one($table, $key);
        self::assertSame($latest['id'], $restored['id']);
        self::assertSame($latest['version'], $restored['version']);
        self::assertSame('Latest', $campus->contacts->view($person->id)['preferred_name']);
        self::assertSame($before, $journal());
        $identifier = $s->sql->one('sis_person_identifiers', $key);
        $other = $s->registrationService()->register(
            EntityId::generate(),
            'Other',
            'Fictional',
            'other-stale-view@example.invalid',
            'other_fictional',
            \Codefy\Framework\Support\Password::hash('another-fictional-password-long-enough'),
        );
        $otherKey = ['person_id' => $other->id->value];
        $otherIdentifier = $s->sql->one('sis_person_identifiers', $otherKey);
        $projection = $s->sql->one('sis_persons', ['id' => $person->id->value]);
        $before = $journal();
        $s->sql->execute('DELETE FROM sis_person_identifiers WHERE person_id = ?', [$person->id->value]);
        $identifierOptions = array_replace($options, ['--component' => 'identifier']);
        $command->execute($identifierOptions);
        self::assertSame(['status' => 'missing_projection'], json_decode($command->getDisplay(), true));
        self::assertSame([], $s->sql->rows('sis_person_identifiers', $key));
        $s->sql->update('sis_person_identifiers', ['institutional_id' => $identifier['institutional_id']], $otherKey);
        $command->execute($identifierOptions + ['--apply' => true]);
        self::assertSame('not_verified', json_decode($command->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows('sis_person_identifiers', $key));
        $s->sql->update(
            'sis_person_identifiers',
            ['institutional_id' => $otherIdentifier['institutional_id']],
            $otherKey,
        );
        $command->execute($identifierOptions + ['--apply' => true]);
        self::assertSame(['status' => 'restored'], json_decode($command->getDisplay(), true));
        $command->execute($identifierOptions + ['--apply' => true]);
        self::assertSame(['status' => 'ready'], json_decode($command->getDisplay(), true));
        self::assertEquals($person, $s->admissions->person($person->id));
        self::assertSame($projection, $s->sql->one('sis_persons', ['id' => $person->id->value]));
        self::assertSame($before, $journal());
        $restoredIdentifier = $s->sql->one('sis_person_identifiers', $key);
        $latestPerson = $s->admissionsService()->updateInstitutionalId(
            $person->id,
            null,
            $person->identityVersion,
            'Fictional ID correction.',
        );
        $before = $journal();
        $s->sql->update('sis_person_identifiers', ['version' => $person->identityVersion], $key);
        $command->execute($identifierOptions + ['--restore-stale' => true, '--apply' => true]);
        self::assertSame(['status' => 'unsupported_projection'], json_decode($command->getDisplay(), true));
        $s->sql->update('sis_person_identifiers', ['institutional_id' => $person->institutionalId->value], $key);
        $command->execute($identifierOptions + ['--apply' => true]);
        self::assertSame(['status' => 'unsupported_projection'], json_decode($command->getDisplay(), true));
        $command->execute($identifierOptions + ['--restore-stale' => true]);
        self::assertSame(['status' => 'needs_reconciliation'], json_decode($command->getDisplay(), true));
        self::assertSame($restoredIdentifier, $s->sql->one('sis_person_identifiers', $key));
        $command->execute($identifierOptions + ['--restore-stale' => true, '--apply' => true]);
        self::assertSame(['status' => 'applied'], json_decode($command->getDisplay(), true));
        self::assertEquals($latestPerson, $s->admissions->person($person->id));
        self::assertSame($restoredIdentifier['id'], $s->sql->one('sis_person_identifiers', $key)['id']);
        self::assertSame($before, $journal());
        $ownerOptions = ['--component' => 'account_link'];
        $personKey = ['id' => $person->id->value];
        $otherPersonKey = ['id' => $other->id->value];
        $ownerKey = ['user_id' => $person->ownerUserId->value];
        $account = $s->sql->one('users', $ownerKey);
        $s->sql->update('sis_persons', ['owner_user_id' => null], $personKey);
        $check($ownerOptions, 'missing_projection');
        self::assertNull($s->sql->one('sis_persons', $personKey)['owner_user_id']);

        $s->sql->update('users', ['password' => 'fictional-drifted-hash'], $ownerKey);
        $check($ownerOptions + ['--apply' => true], 'unsupported_projection');
        $s->sql->update('users', ['password' => $account['password']], $ownerKey);
        $s->sql->update('sis_persons', ['owner_user_id' => $person->ownerUserId->value], $otherPersonKey);
        $check($ownerOptions + ['--apply' => true], 'unsupported_projection');
        self::assertNull($s->sql->one('sis_persons', $personKey)['owner_user_id']);
        $s->sql->update('sis_persons', ['owner_user_id' => $other->ownerUserId->value], $otherPersonKey);
        $s->sql->update('sis_persons', ['owner_user_id' => $other->ownerUserId->value], $personKey);
        $check($ownerOptions + ['--apply' => true], 'unsupported_projection');
        $s->sql->update('sis_persons', ['owner_user_id' => null], $personKey);
        $accountStream = $s->sql->one('sis_history_streams', [
            'stream_type' => 'user', 'aggregate_id' => $person->ownerUserId->value,
        ]);
        $accountReceipt = $s->sql->one('sis_history_operations', ['stream_id' => $accountStream['id']]);
        $accountReceiptKey = ['id' => $accountReceipt['id']];
        $s->sql->update('sis_history_operations', ['sealed_receipt' => 'damaged'], $accountReceiptKey);
        $command->execute($ownerOptions + ['--apply' => true] + $options);
        self::assertSame('not_verified', json_decode($command->getDisplay(), true)['status']);
        self::assertNull($s->sql->one('sis_persons', $personKey)['owner_user_id']);
        $s->sql->update(
            'sis_history_operations',
            ['sealed_receipt' => $accountReceipt['sealed_receipt']],
            $accountReceiptKey,
        );
        $check($ownerOptions + ['--apply' => true], 'restored');
        $check($ownerOptions + ['--apply' => true], 'ready');
        self::assertEquals($latestPerson, $s->admissions->person($person->id));
        self::assertSame('Latest', $campus->contacts->view($person->id)['preferred_name']);
        self::assertSame($before, $journal());

        $combined = ['--component' => 'person'];
        $s->sql->update('sis_persons', ['owner_user_id' => null], $personKey);
        $s->sql->update('sis_person_identifiers', [
            'institutional_id' => $person->institutionalId->value,
            'version' => $person->identityVersion,
        ], $key);
        $check($combined + ['--apply' => true], 'unsupported_projection');
        self::assertNull($s->sql->one('sis_persons', $personKey)['owner_user_id']);
        $check($combined + ['--restore-stale' => true], 'missing_projection');
        $check($combined + ['--restore-stale' => true, '--apply' => true], 'restored');
        self::assertEquals($latestPerson, $s->admissions->person($person->id));
        self::assertSame($restoredIdentifier['id'], $s->sql->one('sis_person_identifiers', $key)['id']);

        $s->sql->execute('DELETE FROM sis_person_identifiers WHERE person_id = ?', [$person->id->value]);
        $check($combined, 'missing_projection');
        $s->sql->update('sis_persons', ['owner_user_id' => null], $personKey);
        $check($combined, 'missing_projection');
        $pdo = $s->connection->pdo;
        $postgres = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        if ($postgres) {
            $pdo->exec("CREATE FUNCTION refuse_identifier_insert() RETURNS trigger LANGUAGE plpgsql AS
                $$ BEGIN RAISE EXCEPTION 'fixture failure'; END; $$");
            $pdo->exec('CREATE TRIGGER refuse_identifier_insert BEFORE INSERT ON sis_person_identifiers
                FOR EACH ROW EXECUTE FUNCTION refuse_identifier_insert()');
        } else {
            $pdo->exec("CREATE TRIGGER refuse_identifier_insert BEFORE INSERT ON sis_person_identifiers
                BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        }
        try {
            $check($combined + ['--apply' => true], 'not_verified');
            self::assertNull($s->sql->one('sis_persons', $personKey)['owner_user_id']);
            self::assertSame([], $s->sql->rows('sis_person_identifiers', $key));
        } finally {
            $pdo->exec('DROP TRIGGER refuse_identifier_insert' . ($postgres ? ' ON sis_person_identifiers' : ''));
            if ($postgres) {
                $pdo->exec('DROP FUNCTION refuse_identifier_insert()');
            }
        }
        $check($combined + ['--apply' => true], 'restored');
        $check($combined + ['--apply' => true], 'ready');
        self::assertEquals($latestPerson, $s->admissions->person($person->id));
        self::assertSame('Latest', $campus->contacts->view($person->id)['preferred_name']);
        self::assertSame($before, $journal());

        $canonicalOptions = array_replace($options, ['--person' => $other->id->value, '--component' => 'person']);
        $s->sql->execute('DELETE FROM sis_person_identifiers WHERE person_id = ?', [$other->id->value]);
        $s->sql->execute('DELETE FROM sis_persons WHERE id = ?', [$other->id->value]);
        self::assertSame(3, $command->execute($canonicalOptions));
        self::assertSame(['status' => 'missing_projection'], json_decode($command->getDisplay(), true));
        self::assertSame([], $s->sql->rows('sis_persons', $otherPersonKey));
        $maintenance = MaintenanceState::up();
        self::assertSame(1, $command->execute($canonicalOptions + ['--apply' => true]));
        self::assertSame(['status' => 'maintenance_required'], json_decode($command->getDisplay(), true));
        self::assertSame([], $s->sql->rows('sis_persons', $otherPersonKey));
        self::assertSame([], $s->sql->rows('sis_person_identifiers', $otherKey));
        self::assertSame($before, $journal());
        $maintenance = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update('sis_person_identifiers', ['institutional_id' => $otherIdentifier['institutional_id']], $key);
        self::assertSame(1, $command->execute($canonicalOptions + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($command->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows('sis_persons', $otherPersonKey));
        $s->sql->update('sis_person_identifiers', ['institutional_id' => $latestPerson->institutionalId->value], $key);
        self::assertSame(0, $command->execute($canonicalOptions + ['--apply' => true]));
        self::assertSame(['status' => 'restored'], json_decode($command->getDisplay(), true));
        $restoredIdentifier = $s->sql->one('sis_person_identifiers', $otherKey);
        // The row key is generated locally. Only the link, institutional ID and version are historical facts.
        self::assertSame($otherIdentifier['person_id'], $restoredIdentifier['person_id']);
        self::assertSame($otherIdentifier['institutional_id'], $restoredIdentifier['institutional_id']);
        self::assertSame($otherIdentifier['version'], $restoredIdentifier['version']);
        self::assertEquals($other, $s->admissions->personByInstitutionalId($other->institutionalId));
        self::assertSame(0, $command->execute($canonicalOptions));
        self::assertSame(['status' => 'ready'], json_decode($command->getDisplay(), true));
        self::assertSame(0, $command->execute($canonicalOptions + ['--apply' => true]));
        self::assertSame(['status' => 'ready'], json_decode($command->getDisplay(), true));
        self::assertSame($restoredIdentifier, $s->sql->one('sis_person_identifiers', $otherKey));
        self::assertEquals($other, $s->admissions->person($other->id));
        self::assertSame($before, $journal());
    }

    private function registration(EntityId $section, EntityId ...$students): array
    {
        $selection = new RegistrationBatchSelection($section, ...$students);
        return ['section' => $section->value, 'students' => array_map(
            static fn (EntityId $id): string => $id->value,
            $selection->students
        ), 'review' => $this->fixture->sis->registrationBatches()->review($selection, true)];
    }

    private function confirmRegistration(array $command): array
    {
        return $this->fixture->sis->registrationBatches()->commit(
            new EntityId($command['review']['operation_id']),
            new RegistrationBatchSelection(
                new EntityId($command['section']),
                ...array_map(static fn (string $id): EntityId => new EntityId($id), $command['students'])
            ),
            $command['review']['revision'],
            $command['review']['review_token'],
            true
        );
    }

    private function confirmDrop(array $command): array
    {
        return $this->fixture->sis->drops->commit(
            new EntityId($command['student']),
            new EntityId($command['section']),
            new EntityId($command['review']['enrollment_id']),
            $command['review']['version'],
            new EntityId($command['review']['operation_id']),
            $command['review']['revision'],
            $command['review']['effective_on']
        );
    }

    private function account(EntityId $student): AccountId
    {
        return new AccountId($this->fixture->sis->sql->one('sis_student_accounts', [
            'student_id' => $student->value, 'term_id' => $this->fixture->sis->term->value,
        ])['id']);
    }

    private function fundedDrop(): array
    {
        $s = $this->fixture->sis;
        $student = $s->student();
        $section = $s->section(1, 1250);
        $s->service->register($student->id, $section->id, true);
        $account = $this->account($student->id);
        $payment = EntityId::generate();
        $s->finance()->post(
            $account,
            $payment,
            EntryType::Payment,
            new Money(1250, 'USD'),
            $s->accounts->get($account)->playhead(),
            'Fictional received payment.'
        );
        $this->confirmDrop(['student' => $student->id->value, 'section' => $section->id->value,
            'review' => $s->drops->review($student->id, $section->id)]);
        return [$account, $payment];
    }

    public function testInterruptedWaitlistRegistrationPreservesPriorityAndDeletedUpdatesStayDeletedAfterRetry(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $section = $s->section(1, 1250);
        $filler = $s->student($s->user());
        $student = $s->student();
        $s->service->register($filler->id, $section->id, true);
        $waitlists = $s->waitlists();
        $policy = $waitlists->reviewPolicy(
            $section->id,
            new WaitlistPolicy(true, 10)->describe(),
            0,
            'Fictional waitlist policy.'
        );
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($policy['operation_id']),
            $policy['policy'],
            $policy['version'],
            $policy['reason'],
            $policy['review_token']
        );
        $join = $waitlists->review($student->id, $section->id, 'requested', true, null);
        $waitlists->confirm(
            $student->id,
            $section->id,
            new EntityId($join['operation_id']),
            $join['action'],
            true,
            $join['revision'],
            $join['review_token'],
            $join['reason']
        );
        $this->confirmDrop(['student' => $filler->id->value, 'section' => $section->id->value,
            'review' => $s->drops->review($filler->id, $section->id)]);
        $command = $this->registration($section->id, $student->id);
        $before = $r->facts();
        $worker = $r->start('confirm_registration', $command, 'registration.batch_completed');
        $r->send($worker, 'go');
        $r->await($worker, 'staged');
        self::assertSame($before, $r->facts());
        $r->kill($worker);
        self::assertSame($before, $r->facts());
        self::assertSame(1, $waitlists->view($student->id, $section->id, true)['rank']);
        self::assertSame([], $s->sql->rows('sis_registration_updates'));
        $receipt = $this->confirmRegistration($command);
        self::assertCount(1, $s->sql->rows('sis_registration_updates'));
        $actor = $s->access->actor;
        $s->access->actor = $s->admissions->person($student->personId)->ownerUserId;
        $updates = new \Domain\Registration\Service\RegistrationUpdatesService(
            new \Infrastructure\Persistence\Repository\SqlRegistrationUpdatesRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $s->sql,
                $s->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator()
            ),
            $s->admissions,
            $s->waitlistLedger(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock
        );
        $notice = $updates->page()['items'][0];
        $updates->delete(new EntityId($notice['id']), $notice['revision']);
        self::assertSame([], $s->sql->rows('sis_registration_updates'));
        $s->access->actor = $actor;
        $afterDeletion = $r->facts();
        self::assertSame($receipt, $this->confirmRegistration($command));
        self::assertSame($afterDeletion, $r->facts());
        self::assertSame([], $s->sql->rows('sis_registration_updates'));
    }

    public function testCompetingRefundSurvivesTheOtherProcessLossWithoutSpendingThePaymentTwice(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$account, $payment] = $this->fundedDrop();
        $reviews = [];
        foreach (['first', 'second'] as $label) {
            $reviews[] = $r->refunds()->reviewRefund(
                $account,
                $payment,
                new Money(1250, 'USD'),
                $s->accounts->get($account)->playhead(),
                'Fictional ' . $label . ' refund.'
            );
        }
        $command = static fn (array $review): array => [
            'account' => (string) $account, 'payment' => $payment->value, 'token' => $review['review_token'],
        ];
        $before = $r->facts();
        $first = $r->start('refund', $command($reviews[0]), 'account.payment_refunded');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        self::assertSame($before, $r->facts());
        $second = $r->start('refund', $command($reviews[1]));
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->kill($first);
        $result = $r->result($second);
        self::assertSame('accepted', $result['state']);
        self::assertSame(0, $s->accounts->get($account)->balance()->minor);
        self::assertSame(0, $s->accounts->get($account)->paymentRefundSummary($payment)['remaining_refundable_minor']);
        $accepted = $r->facts();
        try {
            $r->refunds()->commitRefund($account, $payment, $reviews[0]['review_token']);
            self::fail('An interrupted competing refund spent an already refunded payment.');
        } catch (ConcurrentModificationException | DomainException) {
            self::assertSame($accepted, $r->facts());
        }
        self::assertSame(
            $result['result'],
            $r->refunds()->commitRefund($account, $payment, $reviews[1]['review_token'])
        );
        self::assertSame($accepted, $r->facts());
    }

    public function testTerminatedFinalSeatRegistrationRollsBackBeforeTheCompetingStudentIsAccepted(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $one = $s->student();
        $two = $s->student();
        $section = $s->section(1, 1250);
        $publication = $r->publishOffering($section);
        $command = $this->registration($section->id, $one->id);
        $before = $r->facts();
        $first = $r->start('confirm_registration', $command, 'registration.batch_completed');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        self::assertSame($before, $r->facts(), 'An uncommitted registration became visible to another connection.');
        $second = $r->start('register', ['student' => $two->id->value, 'section' => $section->id->value]);
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->kill($first);
        self::assertSame('accepted', $r->result($second)['state']);
        self::assertSame(1, $s->registration->sectionCount($section->id));
        self::assertNull($s->registration->enrollment($one->id, $section->id));
        self::assertNotNull($s->registration->enrollment($two->id, $section->id));
        self::assertCount(1, $s->sql->rows('sis_academic_credits'));
        self::assertCount(1, $s->sql->rows('sis_student_accounts'));
        self::assertSame($publication['course'], $s->sql->rows('sis_credit_course_versions')[0]['course_version_id']);
        self::assertSame(
            $publication['section'],
            $s->sql->rows('sis_enrollment_section_versions')[0]['publication_id']
        );
        self::assertSame(1250, $s->accounts->get($this->account($two->id))->balance()->minor);
        $after = $r->facts();
        try {
            $this->confirmRegistration($command);
            self::fail('A killed pending review displaced the accepted final-seat owner.');
        } catch (ConcurrentModificationException | DomainException) {
            self::assertSame($after, $r->facts());
        }
    }

    public function testProcessLossRollsBackAFullTwentyFiveStudentBatchAndItsReceiptBeforeRetry(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $students = [];
        for ($index = 0; $index < RegistrationBatchSelection::LIMIT; $index++) {
            $students[] = $s->student()->id;
        }
        $section = $s->section(RegistrationBatchSelection::LIMIT, 1250);
        $r->publishOffering($section);
        $command = $this->registration($section->id, ...$students);
        $before = $r->facts();
        $worker = $r->start('confirm_registration', $command, 'registration.batch_completed');
        $r->send($worker, 'go');
        $r->await($worker, 'staged');
        self::assertSame($before, $r->facts());
        $r->kill($worker);
        self::assertSame($before, $r->facts(), 'Process loss left a partial batch or accepted receipt.');
        $result = $this->confirmRegistration($command);
        self::assertSame(RegistrationBatchSelection::LIMIT, $s->registration->sectionCount($section->id));
        foreach (
            ['sis_academic_credits', 'sis_student_accounts', 'sis_credit_course_versions',
            'sis_enrollment_section_versions'] as $table
        ) {
            self::assertCount(RegistrationBatchSelection::LIMIT, $s->sql->rows($table));
        }
        foreach ($students as $student) {
            self::assertSame(1250, $s->accounts->get($this->account($student))->balance()->minor);
        }
        $accepted = $r->facts();
        self::assertSame($result, $this->confirmRegistration($command));
        self::assertSame($accepted, $r->facts());
    }

    public function testLostRegistrationReplyCannotReplaceLaterDropOrNewRegistration(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $student = $s->student();
        $section = $s->section(1, 1250, $s->access->actor);
        $command = $this->registration($section->id, $student->id);
        $worker = $r->start('confirm_registration', $command, loseReply: true);
        $r->send($worker, 'go');
        $r->await($worker, 'committed');
        $r->kill($worker);
        $original = $s->registration->enrollment($student->id, $section->id);
        self::assertNotNull($original);
        $accepted = $r->facts();
        $receipt = $this->confirmRegistration($command);
        self::assertSame($accepted, $r->facts());
        $book = $s->gradebook();
        $date = new \DateTimeImmutable('2026-08-11');
        $task = new \Domain\Gradebook\Assignment(EntityId::generate(), $section->id, 'Fictional quiz', 1000, $date);
        $book->addAssignment($task);
        $book->score($task->id, $student->id, 0, 0, true, enrollmentId: $original->id);
        $book->attendance($student->id, $section->id, $date, 'absent', enrollmentId: $original->id);
        $earlierScore = $s->sql->one('sis_scores', ['enrollment_id' => $original->id->value]);
        $earlierMark = $s->sql->one('sis_attendance', ['enrollment_id' => $original->id->value]);
        $drop = ['student' => $student->id->value, 'section' => $section->id->value,
            'review' => $s->drops->review($student->id, $section->id)];
        $this->confirmDrop($drop);
        $removed = $r->facts();
        self::assertSame($receipt, $this->confirmRegistration($command));
        self::assertSame($removed, $r->facts());
        self::assertNull($s->registration->enrollment($student->id, $section->id));
        $new = $this->registration($section->id, $student->id);
        $this->confirmRegistration($new);
        $later = $s->registration->enrollment($student->id, $section->id);
        self::assertNotSame($original->id->value, $later->id->value);
        $ungraded = $book->scorePage($student->id, $section->id)['items'][0];
        self::assertFalse($ungraded['excused']);
        self::assertNull($ungraded['earned_hundredths']);
        self::assertSame([], $book->attendanceHistory($student->id, $section->id)['items']);
        $book->score($task->id, $student->id, 900, 0, enrollmentId: $later->id);
        $book->attendance($student->id, $section->id, $date, 'present', enrollmentId: $later->id);
        $beforeRetry = $r->facts();
        self::assertSame($receipt, $this->confirmRegistration($command));
        self::assertSame($beforeRetry, $r->facts());
        self::assertSame($later->id->value, $s->registration->enrollment($student->id, $section->id)->id->value);
        self::assertSame($earlierScore, $s->sql->one('sis_scores', ['enrollment_id' => $original->id->value]));
        self::assertSame($earlierMark, $s->sql->one('sis_attendance', ['enrollment_id' => $original->id->value]));
        self::assertSame(900, $book->scores($student->id, $section->id)[0]['earned_hundredths']);
        self::assertSame('present', $book->attendanceHistory($student->id, $section->id)['items'][0]['status']);
        self::assertSame(1250, $s->accounts->get($this->account($student->id))->balance()->minor);
    }

    public function testProgramPublicationRecoveryPreservesCohortsAndPinnedStudentCatalog(): void
    {
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        $s = $this->fixture->sis;
        $f = new \ProgramPublicationFixture($s);
        $firstYear = new EntityId($f->calendar->year(2024)['id']);
        $secondYear = new EntityId($f->calendar->year(2025)['id']);
        $kind = \Domain\Catalog\Enum\ClassificationKind::Campus;
        $site = $f->classifications->save($kind, null, 'WEST', 'Original west campus', true, null);
        $campus = new EntityId($site['id']);
        $save = static function (string $title) use ($f, $s, $campus): void {
            $f->service->save(
                $s->program,
                'FICT',
                $title,
                'Fictional description',
                null,
                null,
                null,
                $f->service->draft($s->program)['revision'],
                additionalCampuses: [$campus],
            );
        };
        $publish = static function (EntityId $year) use ($f, $s): string {
            return $f->service->publish($s->program, $f->service->review(
                $s->program,
                $year,
                'Fictional cohort approval.'
            )['review_token'])['operation_id'];
        };
        $save('Original program');
        $first = $publish($firstYear);
        $student = $s->student();
        $assignment = $s->sql->one('sis_student_programs', ['student_id' => $student->id->value]);
        $binding = [
            'id' => EntityId::generate()->value, 'assignment_id' => $assignment['id'],
            'catalog_id' => $first, 'version' => 1,
        ];
        $s->sql->insert('sis_student_catalogs', $binding);
        $f->classifications->save($kind, $campus, 'WEST', 'Renamed west campus', true, $site['revision']);
        $save('Revised program');
        $latest = $publish($firstYear);
        $other = $publish($secondYear);
        $save('Private program draft');
        $draft = $f->service->draft($s->program);
        $oldRead = $f->service->published($s->program, new EntityId($first));
        $otherRead = $f->service->published($s->program, new EntityId($other));
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlProgramPublicationRecovery(
            $s->sql, $history, new \Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository($s->sql),
            $mode, $s->transactions,
        );

        $baseline = $this->fixture->facts();
        $otherCatalog = $s->sql->one('sis_program_catalogs', ['id' => $other]);
        foreach (['sis_program_catalog_sites' => 'catalog_id', 'sis_program_catalog_ownership' => 'id',
            'sis_program_specialization_contexts' => 'id', 'sis_program_catalog_details' => 'id',
            'sis_program_catalogs' => 'id'] as $table => $column) {
            $s->sql->execute("DELETE FROM $table WHERE $column = ?", [$other]);
        }
        $s->sql->update('sis_program_catalogs', ['is_current' => 1], ['id' => $first]);
        $s->sql->update('sis_program_catalogs', ['is_current' => 0], ['id' => $latest]);
        $s->sql->update('sis_program_catalog_sites', ['campus_title' => 'Damaged site'], ['catalog_id' => $first]);
        $s->sql->update('sis_program_catalog_ownership', ['snapshot_json' => '{}'], ['id' => $first]);
        $s->sql->update('sis_program_specialization_contexts', ['snapshot_json' => '{}'], ['id' => $latest]);
        $s->sql->update('sis_program_catalog_details', ['description' => 'Damaged details'], ['id' => $latest]);
        self::assertSame('maintenance_required', $repair->run($s->program, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($s->program, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$first]);
        try {
            $repair->run($s->program, true, 500);
            self::fail('Program recovery accepted a missing receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_program_catalogs', ['id' => $other]));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $conflict = EntityId::generate()->value;
        $s->sql->insert('sis_program_catalogs', array_replace($otherCatalog, [
            'id' => $conflict, 'published' => 0, 'is_current' => 0,
        ]));
        try {
            $repair->run($s->program, true, 500);
            self::fail('Program recovery accepted a conflicting cohort revision.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_program_catalogs', ['id' => $other]));
            self::assertSame('Damaged details', $s->sql->one('sis_program_catalog_details', ['id' => $latest])[
                'description'
            ]);
        }
        $s->sql->execute('DELETE FROM sis_program_catalogs WHERE id = ?', [$conflict]);
        self::assertSame('applied', $repair->run($s->program, true, 500));
        self::assertSame('ready', $repair->run($s->program, true, 500));
        $result = (new \Infrastructure\Projection\SqlCurriculumProjectionVerifier($s->sql, $history))
            ->verify('program', $s->program);
        self::assertSame('verified', $result->status);
        self::assertSame(3, $result->publications);
        self::assertSame($oldRead, $f->service->published($s->program, new EntityId($first)));
        self::assertSame($otherRead, $f->service->published($s->program, new EntityId($other)));
        self::assertSame($draft, $f->service->draft($s->program));
        self::assertSame($binding, $s->sql->one('sis_student_catalogs', ['id' => $binding['id']]));
        self::assertSame($baseline, $this->fixture->facts());
    }

    public function testRequirementsPublicationRecoveryRestoresAllThreePointerTypes(): void
    {
        require_once dirname(__DIR__) . '/Support/StudentSpecializationRequirementsFixture.php';
        $s = $this->fixture->sis;
        $f = new \ReusableGroupFixture($s);
        $specializations = new \StudentSpecializationRequirementsFixture($f, selectInitial: false);
        $f->saveDegree();
        $firstDegree = $f->publishDegree()['operation_id'];
        $f->publishDegree();
        $f->publishGroup();
        $firstDegreeId = new EntityId($firstDegree);
        $priorDegree = $f->degrees->version($f->degree, $firstDegreeId);
        $priorGroup = $f->groups->version($f->group, $f->groupVersion);
        $scope = [
            ['group', 'sis_course_groups', $f->group],
            ['curriculum', 'sis_degree_audit_templates', $f->degree],
            ['curriculum', 'sis_specialization_audit_templates', new EntityId($specializations->plans['DATA']['id'])],
        ];
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlRequirementsPublicationRecovery(
            $s->sql, $f->history, $mode, $s->transactions,
        );
        $verifier = new \Infrastructure\Projection\SqlCurriculumProjectionVerifier($s->sql, $f->history);
        $baseline = \EventStoreFixture::historyDigest($s->sql);
        $before = [];
        foreach ($scope as [$kind, $table, $id]) {
            $key = ['id' => $id->value];
            $before[$table] = $s->sql->one($table, $key);
            $fields = ['published_version_id' => null, 'publication_position' => 0];
            if ($kind === 'group') {
                $fields['published_name'] = 'Fictional damaged name';
            }
            $s->sql->update($table, $fields, $key);
            self::assertSame('maintenance_required', $repair->run($kind, $id, true, 500));
            self::assertSame('unverified', $verifier->verify($kind, $id)->status);
        }
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            foreach ($scope as [$kind, , $id]) {
                self::assertSame('needs_reconciliation', $repair->run($kind, $id, false, 500));
            }
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $firstDegree]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$firstDegree]);
        try {
            $repair->run('curriculum', $f->degree, true, 500);
            self::fail('Requirements recovery accepted a missing original publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertNull($s->sql->one('sis_degree_audit_templates', ['id' => $f->degree->value])[
                'published_version_id'
            ]);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $component = $scope[2][2];
        $componentKey = ['id' => $component->value];
        $wrongChoice = EntityId::generate();
        $choice = $s->sql->one('sis_program_specializations', ['id' => $specializations->choices['ART']['id']]);
        $s->sql->insert('sis_program_specializations', array_replace($choice, [
            'id' => $wrongChoice->value, 'code' => 'FICT-OTHER',
        ]));
        $s->sql->update('sis_specialization_audit_templates', [
            'specialization_id' => $wrongChoice->value,
        ], $componentKey);
        try {
            $repair->run('curriculum', $component, true, 500);
            self::fail('Requirements recovery accepted mismatched specialization routing.');
        } catch (CorruptHistoryException) {
            self::assertNull($s->sql->one('sis_specialization_audit_templates', $componentKey)['published_version_id']);
        }
        $s->sql->update('sis_specialization_audit_templates', [
            'specialization_id' => $specializations->choices['DATA']['id'],
        ], $componentKey);
        foreach ($scope as [$kind, $table, $id]) {
            self::assertSame('applied', $repair->run($kind, $id, true, 500));
            self::assertSame('ready', $repair->run($kind, $id, true, 500));
            self::assertSame($before[$table], $s->sql->one($table, ['id' => $id->value]));
            self::assertSame('verified', $verifier->verify($kind, $id)->status);
        }
        self::assertSame($baseline, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame($priorDegree, $f->degrees->version($f->degree, $firstDegreeId));
        self::assertSame($priorGroup, $f->groups->version($f->group, $f->groupVersion));
    }

    public function testCoursePublicationRecoveryPreservesHistoricalClassificationsAndPrivateDraft(): void
    {
        require_once dirname(__DIR__) . '/Support/CatalogWorkflowFixture.php';
        $s = $this->fixture->sis;
        $f = new \CatalogWorkflowFixture($s);
        $course = EntityId::generate();
        $s->registration->addCourse(new \Domain\Catalog\Course($course, 'FICT.101', 'Fictional course', 3000));
        $subjects = new \Infrastructure\Persistence\Repository\SqlSubjectRepository($s->sql);
        $subject = EntityId::generate();
        $subjects->save(new \Domain\Catalog\ValueObject\SubjectSnapshot($subject, 'FICT', 'Original subject'), true, true);
        $subjects->assign($course, $subject);
        $editor = new \Domain\Catalog\Service\CatalogEditor(
            new \Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository($s->sql),
            $s->registration, $s->access, $s->transactions, $s->audit,
        );
        $edit = static function (string $title, string $description) use ($editor, $course): void {
            $editor->courseText(
                $course,
                new \Domain\Catalog\ValueObject\CourseText($title, $description),
                $editor->view('courses', $course)['revision'],
            );
        };
        $service = $f->publications();
        $versions = new \Infrastructure\Persistence\Repository\SqlCourseVersionProjection($s->sql);
        $edit('Original title', 'Original published description');
        $review = $service->review($course, 'Fictional original publication.');
        $first = new EntityId($service->publish($course, $review['review_token'])['operation_id']);
        $versions->retain($service->publishedDefinition($course, $first));
        $subjects->save(new \Domain\Catalog\ValueObject\SubjectSnapshot($subject, 'FICT', 'Renamed subject'), true, false);
        $edit('New published title', 'New published description');
        $review = $service->review($course, 'Fictional second publication.');
        $latest = new EntityId($service->publish($course, $review['review_token'])['operation_id']);
        $versions->retain($service->publishedDefinition($course, $latest));
        $edit('Unpublished draft', 'Private fictional draft');
        $textKey = ['course_id' => $course->value];
        $firstKey = ['id' => $first->value];
        $latestKey = ['id' => $latest->value];
        $text = $s->sql->one('sis_course_descriptions', $textKey);
        $firstSubject = $s->sql->one('sis_course_version_subjects', $firstKey);
        $latestClass = $s->sql->one('sis_course_version_classes', $latestKey);
        $latestRow = $s->sql->one('sis_course_versions', $latestKey);
        $baseline = $this->fixture->facts();
        $s->sql->update('sis_course_version_subjects', ['title' => 'Damaged subject'], $firstKey);
        $s->sql->execute('DELETE FROM sis_course_version_subjects WHERE id = ?', [$latest->value]);
        $s->sql->execute('DELETE FROM sis_course_version_classes WHERE id = ?', [$latest->value]);
        $s->sql->execute('DELETE FROM sis_course_versions WHERE id = ?', [$latest->value]);
        $s->sql->update('sis_course_descriptions', ['published_transcript_title' => 'Damaged text'], $textKey);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlCoursePublicationRecovery(
            $s->sql, $history, $versions, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($course, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($course, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $first->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$first->value]);
        try {
            $repair->run($course, true, 500);
            self::fail('Course recovery accepted a missing original publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_course_versions', $latestKey));
            self::assertSame('Damaged text', $s->sql->one('sis_course_descriptions', $textKey)['published_transcript_title']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($course, true, 500));
        self::assertSame('ready', $repair->run($course, true, 500));
        self::assertSame($firstSubject, $s->sql->one('sis_course_version_subjects', $firstKey));
        self::assertSame($latestClass, $s->sql->one('sis_course_version_classes', $latestKey));
        self::assertSame($latestRow, $s->sql->one('sis_course_versions', $latestKey));
        self::assertSame($text, $s->sql->one('sis_course_descriptions', $textKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame('Original subject', $versions->get($first)->definition->subject->title);
        self::assertSame('Renamed subject', $versions->get($latest)->definition->subject->title);
    }

    public function testSectionOfferingRecoveryPreservesSelectedVersionAndHistoricalEnrollments(): void
    {
        require_once dirname(__DIR__) . '/Support/AcademicTimetableFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\AcademicTimetableFixture($s);
        $section = $f->section->id;
        $service = $f->catalog->sectionPublications();
        $key = ['id' => $section->value];
        $selection = $s->sql->one('sis_section_offering_versions', $key);
        $binding = $s->sql->one('sis_section_course_versions', $key);
        $selected = ['id' => $selection['publication_id']];
        $first = $s->sql->one('sis_section_versions', $selected);
        $firstClasses = $s->sql->one('sis_section_version_classes', $selected);
        $s->sql->update('sis_sections', ['capacity' => 40], $key);
        $review = $service->review($section, '2026-08-24', '2026-12-18', 'Fictional later publication.');
        $service->publish($section, $review['review_token']);
        $offeringStream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Registration\ValueObject\SectionPublicationId($section->value),
            'section_publication',
        );
        $offering = $f->history->latest($offeringStream);
        $lateKey = ['id' => $offering->event->payload()['version_id']];
        $late = $s->sql->one('sis_section_versions', $lateKey);
        $lateClasses = $s->sql->one('sis_section_version_classes', $lateKey);
        $baseline = $this->fixture->facts();
        $s->sql->update('sis_section_versions', ['capacity' => 4], $selected);
        $s->sql->execute('DELETE FROM sis_section_version_classes WHERE id = ?', [$selected['id']]);
        $s->sql->execute('DELETE FROM sis_section_version_classes WHERE id = ?', [$lateKey['id']]);
        $s->sql->execute('DELETE FROM sis_section_versions WHERE id = ?', [$lateKey['id']]);
        $s->sql->execute('DELETE FROM sis_section_course_versions WHERE id = ?', [$section->value]);
        $s->sql->execute('DELETE FROM sis_section_offering_versions WHERE id = ?', [$section->value]);
        $versions = new \Infrastructure\Persistence\Repository\SqlSectionVersionRepository($s->sql);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $recovery = new \Infrastructure\Projection\SqlSectionOfferingRecovery(
            $s->sql,
            $f->history,
            $versions,
            new \Infrastructure\Persistence\Repository\SqlCourseVersionProjection($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $recovery->run($section, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $recovery->run($section, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $operation = $offering->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $operation]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $recovery->run($section, true, 500);
            self::fail('Section recovery accepted a missing publication receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_section_offering_versions', $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $recovery->run($section, true, 500));
        self::assertSame('ready', $recovery->run($section, true, 500));
        self::assertSame($selection, $s->sql->one('sis_section_offering_versions', $key));
        self::assertSame($binding, $s->sql->one('sis_section_course_versions', $key));
        self::assertSame($first, $s->sql->one('sis_section_versions', $selected));
        self::assertSame($firstClasses, $s->sql->one('sis_section_version_classes', $selected));
        self::assertSame($late, $s->sql->one('sis_section_versions', $lateKey));
        self::assertSame($lateClasses, $s->sql->one('sis_section_version_classes', $lateKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($selected['id'], $versions->selected($section)->publication->value);
        self::assertSame($lateKey['id'], $versions->latest($section)['latest']->publication->value);
    }

    public function testBookingInputsRecoveryRepairsSwappedPolicyRevisionsAndPreservesReceipts(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\AdvisingAppointmentsFixture($s);
        $policy = $f->policies();
        $rules = \Domain\Advising\BookingPolicySnapshot::DEFAULTS;
        $reviews = $accepted = [];
        foreach ([0 => 3, 1 => 4] as $version => $maximum) {
            $review = $policy->review(array_replace($rules, ['maximum_active' => $maximum]), $version, 'Fictional policy.');
            $reviews[] = $review;
            $accepted[] = $policy->save(
                new EntityId($review['id']), $review['rules'], $version, $review['reason'], $review['review_token'],
            );
        }
        $first = ['id' => $accepted[0]['id']];
        $second = ['id' => $accepted[1]['id']];
        $table = 'sis_advising_booking_policies';
        $firstRow = $s->sql->one($table, $first);
        $secondRow = $s->sql->one($table, $second);
        $baseline = $this->fixture->facts();
        $copyTable = 'sis_booking_policy_recovery_copies';
        $copies = $s->sql->rows($copyTable);
        $s->sql->update($table, ['revision' => -1], $first);
        $s->sql->update($table, ['revision' => 1], $second);
        $s->sql->update($table, ['revision' => 2], $first);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlBookingPolicyRecovery(
            $s->sql,
            new \Infrastructure\Persistence\Repository\SqlBookingPolicyRepository($s->sql, $s->dropCipher, $s->transactions),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run(true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run(false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('applied', $repair->run(true, 500));
        $s->sql->execute('DELETE FROM sis_advising_booking_policies WHERE id = ?', [$first['id']]);
        $s->sql->execute('DELETE FROM sis_booking_policy_recovery_copies WHERE id = ?', [$first['id']]);
        try {
            $repair->run(true, 500);
            self::fail('Booking policy recovery accepted missing predecessor evidence.');
        } catch (CorruptHistoryException) {
            self::assertSame($secondRow, $s->sql->one($table, $second));
            self::assertSame([], $s->sql->rows($table, $first));
        }
        $s->sql->insert($copyTable, $firstRow);
        $s->sql->update($table, ['revision' => 1, 'sealed_data' => 'Unreadable policy'], $second);
        self::assertSame('needs_reconciliation', $repair->run(false, 500));
        self::assertSame('applied', $repair->run(true, 500));
        $s->sql->execute('DELETE FROM sis_advising_booking_policies WHERE id = ?', [$second['id']]);
        try {
            $policy->snapshot();
            self::fail('Booking read silently fell back to an earlier policy.');
        } catch (CorruptHistoryException) {
            self::assertSame($firstRow, $s->sql->one($table, $first));
        }
        self::assertSame('applied', $repair->run(true, 500));
        self::assertSame('ready', $repair->run(true, 500));
        self::assertEqualsCanonicalizing($copies, $s->sql->rows($copyTable));
        self::assertSame($firstRow, $s->sql->one($table, $first));
        self::assertSame($secondRow, $s->sql->one($table, $second));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame(4, $policy->snapshot()->rules['maximum_active']);
        foreach ($reviews as $index => $review) {
            self::assertSame($accepted[$index], $policy->save(
                new EntityId($review['id']), $review['rules'], $index, $review['reason'], $review['review_token'],
            ));
        }
    }

    public function testBookingInputsRecoveryRestoresPublishedMeetingPlanAndTimetable(): void
    {
        require_once dirname(__DIR__) . '/Support/AcademicTimetableFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\AcademicTimetableFixture($s);
        $section = $f->section->id;
        $f->publish();
        $booking = $f->bookings->request($s->room('FICT.RECOVERY.101', 40), 'Fictional room approval.', [
            new \Domain\Scheduling\TimeSlot(
                new \DateTimeImmutable('2026-08-10T10:00:00-07:00'),
                new \DateTimeImmutable('2026-08-10T11:00:00-07:00'),
            ),
        ], section: $section);
        $f->bookings->approve($booking->id, 0);
        $f->publish();
        $table = 'sis_section_meeting_plans';
        $key = ['id' => $section->value];
        $row = $s->sql->one($table, $key);
        $timetable = $f->service()->timetable($s->term);
        $baseline = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_section_meeting_plans WHERE id = ?', [$section->value]);
        $reader = new \Domain\Registration\Service\PublishedSectionMeetingPlanReader($f->plans, $f->history);
        $faculty = new \Domain\Registration\Service\FacultyScheduleService(
            new \Infrastructure\Persistence\Repository\SqlFacultyScheduleRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlRegistrationScheduleRepository($s->sql),
            $f->history,
            $reader,
        );
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlMeetingPlanRecovery(
            $s->sql, $f->history, $faculty, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($section, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($section, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $offering = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Registration\ValueObject\SectionPublicationId($section->value),
            'section_publication',
        );
        $operation = $f->history->latest($offering)->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $operation]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $repair->run($section, true, 500);
            self::fail('Meeting-plan recovery accepted a missing offering receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $key));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($section, true, 500));
        self::assertSame('ready', $repair->run($section, true, 500));
        self::assertSame($row, $s->sql->one($table, $key));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($timetable, $f->service()->timetable($s->term));
    }

    public function testAdvisingAvailabilityRecoveryPreservesSeriesClosuresAndBookings(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAvailabilityFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\AdvisingAvailabilityFixture($s);
        $s->clock->time = new \DateTimeImmutable('2026-08-10T10:00:00', new \DateTimeZone('America/Los_Angeles'));
        $advisor = $fixture->appointments;
        $service = $fixture->service();
        $review = $service->reviewSeries($advisor->host, 'staff', new \Domain\Advising\AvailabilityPattern([
            'from' => '2026-08-11', 'through' => '2026-08-25', 'start_time' => '10:00', 'end_time' => '12:00',
            'weekdays' => [2], 'interval_weeks' => 1, 'excluded_dates' => [], 'timezone' => 'America/Los_Angeles',
        ]), 30, 'Fictional recurring instructions.');
        $series = new EntityId($review['series_id']);
        $received = $service->createSeries(
            $advisor->host, 'staff', $series, new \Domain\Advising\AvailabilityPattern($review['pattern']),
            $review['slot_minutes'], $review['message'], $review['window_ids'], $review['revision'],
            $review['review_token'],
        );
        $first = new EntityId($review['window_ids'][0]);
        $s->access->actor = $advisor->owner;
        $advisor->service()->book($advisor->student, $advisor->pursuit, EntityId::generate(), $first, 0, '2026-08-11T10:00');
        $s->access->actor = $advisor->staff;
        $service->close($advisor->host, 'staff', $first, 0, 'Fictional individual closure.');
        $single = new EntityId($fixture->offer(date: '2026-08-12')['id']);
        $s->clock->time = $s->clock->now()->modify('+9 days');
        $close = $service->reviewSeriesClose($advisor->host, 'staff', $series, 'Fictional remaining closure.');
        $closed = $service->closeSeries(
            $advisor->host, 'staff', $series, $close['version'], $close['window_ids'], $close['reason'],
            $close['revision'], $close['review_token'],
        );
        $seriesKey = ['id' => $series->value];
        $firstKey = ['id' => $first->value];
        $singleKey = ['id' => $single->value];
        $seriesTable = 'sis_advising_availability_series';
        $windowsTable = 'sis_advising_availability';
        $seriesRow = $s->sql->one($seriesTable, $seriesKey);
        $firstRow = $s->sql->one($windowsTable, $firstKey);
        $singleRow = $s->sql->one($windowsTable, $singleKey);
        $view = $service->seriesView($advisor->host, 'staff', $series);
        $baseline = $this->fixture->facts();
        $s->sql->update($seriesTable, ['status' => 'open', 'version' => 0], $seriesKey);
        $s->sql->update($windowsTable, ['status' => 'open'], $firstKey);
        $s->sql->update($windowsTable, ['status' => 'closed'], $singleKey);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlAdvisingAvailabilityRecovery(
            $s->sql,
            $fixture->records,
            new \Infrastructure\Persistence\Repository\SqlAdvisingAvailabilitySeriesRepository($s->sql, $s->dropCipher, $s->transactions),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $s->admissions,
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($series, true, true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($series, true, false));
            self::assertSame('needs_reconciliation', $repair->run($single, false, false));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $siblingKey = ['id' => $review['window_ids'][2]];
        $sibling = $s->sql->one($windowsTable, $siblingKey);
        $s->sql->update($windowsTable, ['sealed_data' => $firstRow['sealed_data']], $siblingKey);
        try {
            $repair->run($first, false, true);
            self::fail('Availability recovery accepted an artifact from a different series member.');
        } catch (CorruptHistoryException) {
            self::assertSame('open', $s->sql->one($seriesTable, $seriesKey)['status']);
            self::assertSame('open', $s->sql->one($windowsTable, $firstKey)['status']);
        }
        $s->sql->execute('DELETE FROM sis_advising_availability_series WHERE id = ?', [$series->value]);
        $s->sql->execute('DELETE FROM sis_advising_availability WHERE id = ?', [$siblingKey['id']]);
        $s->sql->execute('DELETE FROM sis_advising_availability WHERE id = ?', [$single->value]);
        $s->sql->update($windowsTable, ['sealed_data' => 'Unreadable window'], $firstKey);
        self::assertSame('needs_reconciliation', $repair->run($series, true, false));
        self::assertSame('needs_reconciliation', $repair->run($first, false, false));
        if ($pg) {
            $pdo->exec("CREATE FUNCTION reject_restored_window() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional window refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_restored_window BEFORE INSERT ON sis_advising_availability
                FOR EACH ROW EXECUTE FUNCTION reject_restored_window()');
        } else {
            $pdo->exec("CREATE TRIGGER reject_restored_window BEFORE INSERT ON sis_advising_availability
                BEGIN SELECT RAISE(ABORT, 'fictional window refusal'); END");
        }
        try {
            $repair->run($first, false, true);
            self::fail('Recovery committed part of a recurring offer.');
        } catch (PDOException) {
            self::assertSame([], $s->sql->rows($seriesTable, $seriesKey));
            self::assertSame('Unreadable window', $s->sql->one($windowsTable, $firstKey)['sealed_data']);
            self::assertSame([], $s->sql->rows($windowsTable, $siblingKey));
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER reject_restored_window ON sis_advising_availability');
                $pdo->exec('DROP FUNCTION reject_restored_window()');
            } else {
                $pdo->exec('DROP TRIGGER reject_restored_window');
            }
        }
        self::assertSame('applied', $repair->run($first, false, true));
        self::assertSame($sibling, $s->sql->one($windowsTable, $siblingKey));
        self::assertSame('applied', $repair->run($single, false, true));
        self::assertSame('ready', $repair->run($series, true, true));
        self::assertSame($seriesRow, $s->sql->one($seriesTable, $seriesKey));
        self::assertSame($firstRow, $s->sql->one($windowsTable, $firstKey));
        self::assertSame($singleRow, $s->sql->one($windowsTable, $singleKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($view, $service->seriesView($advisor->host, 'staff', $series));
        self::assertCount(3, $received['window_ids']);
        self::assertSame($closed, $service->closeSeries(
            $advisor->host, 'staff', $series, $close['version'], $close['window_ids'], $close['reason'],
            $close['revision'], $close['review_token'],
        ));
    }

    public function testAdvisingAvailabilityRecoveryRefusesCompetingOpenWindow(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAvailabilityFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\AdvisingAvailabilityFixture($s);
        $id = new EntityId($fixture->offer()['id']);
        $key = ['id' => $id->value];
        $table = 'sis_advising_availability';
        $original = $s->sql->one($table, $key);
        $s->sql->update($table, ['status' => 'closed'], $key);
        $other = new EntityId($fixture->offer()['id']);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlAdvisingAvailabilityRecovery(
            $s->sql,
            $fixture->records,
            new \Infrastructure\Persistence\Repository\SqlAdvisingAvailabilitySeriesRepository($s->sql, $s->dropCipher, $s->transactions),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $s->admissions,
            $mode,
            $s->transactions,
        );
        self::assertSame('schedule_conflict', $repair->run($id, false, false));
        self::assertSame('schedule_conflict', $repair->run($id, false, true));
        self::assertSame('closed', $s->sql->one($table, $key)['status']);
        $fixture->service()->close($fixture->appointments->host, 'staff', $other, 0, 'Fictional competing closure.');
        self::assertSame('applied', $repair->run($id, false, true));
        self::assertSame($original, $s->sql->one($table, $key));
    }

    public function testAdvisingOperationsRecoveryRestoresScheduleAndClosedCheckIn(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\AdvisingAppointmentsFixture($s);
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $checkIns = new \Domain\Advising\Service\AdvisingCheckInService(
            new \Infrastructure\Persistence\Repository\SqlAdvisingCheckInRepository($s->sql, $s->dropCipher, $s->transactions),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlStudentRecordRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($s->sql),
            $s->programStatusLedger(),
            $s->primaryProgramLedger(),
            $s->advisors(),
            $s->access,
            $roles,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Advising\Service\AdvisingCheckInNotifications(
                new \Infrastructure\Persistence\Repository\SqlAdvisingUpdatesRepository($s->sql),
                $s->admissions,
            ),
        );
        $appointment = EntityId::generate();
        $checkIn = EntityId::generate();
        $f->schedule($appointment);
        $checkIns->record(
            $f->student, $f->pursuit, 'staff', $checkIn, '2026-08-10', '2026-08-20',
            'Review the fictional course plan.', 'Fictional private note.',
        );
        $s->access->actor = $f->owner;
        $s->access->staff = false;
        $checkIns->act($f->student, $f->pursuit, 'owner', $checkIn, 'respond', 0, 'I reviewed my plan.');
        $s->access->actor = $f->staff;
        $s->access->staff = true;
        $earlier = $s->sql->one('sis_advising_checkins', ['id' => $checkIn->value]);
        $closed = $checkIns->act($f->student, $f->pursuit, 'staff', $checkIn, 'close', 1, 'Fictional completion.');
        $appointmentKey = ['id' => $appointment->value];
        $checkInKey = ['id' => $checkIn->value];
        $appointmentRow = $s->sql->one('sis_advising_appointments', $appointmentKey);
        $checkInRow = $s->sql->one('sis_advising_checkins', $checkInKey);
        $s->sql->update('sis_advising_appointments', [
            'starts_at' => '2026-09-11T10:00:00Z', 'ends_at' => '2026-09-11T10:30:00Z',
        ], $appointmentKey);
        $s->sql->update('sis_advising_checkins', ['status' => 'open', 'version' => 0, 'resolved_on' => null], $checkInKey);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlAdvisingOperationalRecovery(
            $s->sql, $s->dropCipher, $f->records, $roles, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($appointment, true, true));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($appointment, true, false));
            self::assertSame('needs_reconciliation', $repair->run($checkIn, false, false));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $replacement = EntityId::generate();
        $f->schedule($replacement);
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('schedule_conflict', $repair->run($appointment, true, true));
        self::assertSame('2026-09-11T10:00:00Z', $s->sql->one('sis_advising_appointments', $appointmentKey)['starts_at']);
        $f->act($replacement, 'cancel');
        $scopes = ['sis_advising_appointments' => true, 'sis_advising_checkins' => true];
        $baseline = array_diff_key($this->fixture->facts(), $scopes);
        $s->sql->update('sis_advising_checkins', ['sealed_data' => 'unreadable'], $checkInKey);
        $copyKey = ['kind' => 'checkin', 'record_id' => $checkIn->value];
        $s->sql->update('sis_advising_recovery_copies', ['sealed_data' => 'unreadable'], $copyKey);
        try {
            $repair->run($checkIn, false, true);
            self::fail('Recovery accepted unreadable check-in evidence.');
        } catch (CorruptHistoryException) {
            self::assertSame('open', $s->sql->one('sis_advising_checkins', $checkInKey)['status']);
        }
        $s->sql->update('sis_advising_recovery_copies', ['sealed_data' => $checkInRow['sealed_data']], $copyKey);
        $s->sql->execute('DELETE FROM sis_advising_appointments WHERE id = ?', [$appointment->value]);
        self::assertSame('needs_reconciliation', $repair->run($appointment, true, false));
        self::assertSame('applied', $repair->run($appointment, true, true));
        self::assertSame('applied', $repair->run($checkIn, false, true));
        self::assertSame('ready', $repair->run($appointment, true, true));
        self::assertSame('ready', $repair->run($checkIn, false, false));
        self::assertSame($appointmentRow, $s->sql->one('sis_advising_appointments', $appointmentKey));
        self::assertSame($checkInRow, $s->sql->one('sis_advising_checkins', $checkInKey));
        self::assertSame($baseline, array_diff_key($this->fixture->facts(), $scopes));
        self::assertSame($closed, $checkIns->act(
            $f->student, $f->pursuit, 'staff', $checkIn, 'close', 1, 'Fictional completion.',
        ));
        $s->sql->update('sis_advising_recovery_copies', ['sealed_data' => $earlier['sealed_data']], $copyKey);
        try {
            $repair->run($checkIn, false, true);
            self::fail('Recovery replaced a valid current check-in with an earlier copy.');
        } catch (CorruptHistoryException) {
            self::assertSame($checkInRow, $s->sql->one('sis_advising_checkins', $checkInKey));
        }
        $s->sql->update('sis_advising_recovery_copies', ['sealed_data' => $checkInRow['sealed_data']], $copyKey);
        $s->sql->execute('DELETE FROM sis_advising_updates WHERE checkin_id = ?', [$checkIn->value]);
        $s->sql->execute('DELETE FROM sis_advising_checkins WHERE id = ?', [$checkIn->value]);
        self::assertSame('applied', $repair->run($checkIn, false, true));
        self::assertSame($checkInRow, $s->sql->one('sis_advising_checkins', $checkInKey));
        self::assertSame([], $s->sql->rows('sis_advising_updates', ['checkin_id' => $checkIn->value]));
        self::assertSame($closed, $checkIns->act(
            $f->student, $f->pursuit, 'staff', $checkIn, 'close', 1, 'Fictional completion.',
        ));
    }

    public function testApplicationWithdrawalRecoveryPreservesWorkingAndFormalOutcomes(): void
    {
        $s = $this->fixture->sis;
        $owner = $s->access->actor;
        $person = $s->legacyPerson($owner, 'Fictional', 'Applicant');
        $app = $s->legacyApplication($person->id, $s->program, $s->term)->id;
        $service = $s->withdrawalService();
        $open = static function () use ($service, $app): array {
            $review = $service->review($app, 'request', null, 'Fictional withdrawal request.', true);
            return $service->commit($app, $review['review_token'], true);
        };
        $cancelId = new EntityId($open()['request_id']);
        $pendingOriginal = $s->sql->one('sis_admission_withdrawal_requests', ['id' => $cancelId->value]);
        $cancel = $service->review($app, 'cancel', $cancelId, 'Fictional cancellation.', true);
        $cancelled = $service->commit($app, $cancel['review_token'], true);
        $declineId = new EntityId($open()['request_id']);
        $staff = $s->user();
        $s->access->actor = $staff;
        $decline = $service->review($app, 'decline', $declineId, 'Fictional refusal.', false);
        $declined = $service->commit($app, $decline['review_token'], false);
        $s->access->actor = $owner;
        $pendingId = new EntityId($open()['request_id']);

        $table = 'sis_admission_withdrawal_requests';
        $keys = array_map(static fn (EntityId $id): array => ['id' => $id->value], [$cancelId, $declineId, $pendingId]);
        $rows = array_map(static fn (array $key): array => $s->sql->one($table, $key), $keys);
        $baseline = $this->fixture->facts();
        $s->sql->update($table, ['sealed_data' => 'Unreadable request'], $keys[0]);
        $s->sql->update($table, ['version' => 1], $keys[1]);
        $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$pendingId->value]);
        try {
            $s->reviewStateService()->review($app, true, 'Fictional manual withdrawal.');
            self::fail('Manual withdrawal ignored a missing captured withdrawal request.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $keys[2]));
        }
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlAdmissionWithdrawalRecovery(
            $s->sql, \EventStoreFixture::history($s->connection->queryBuilder()), $s->admissions, $s->decisionLedger(),
            new \Infrastructure\Persistence\Repository\SqlAdmissionWithdrawalRepository($s->sql, $s->dropCipher),
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($app, $pendingId, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($app, $pendingId, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        foreach ([$cancelId, $declineId, $pendingId] as $index => $id) {
            self::assertSame('applied', $repair->run($app, $id, true, 500));
            self::assertSame($rows[$index], $s->sql->one($table, $keys[$index]));
        }
        $copyTable = 'sis_withdrawal_request_recovery_copies';
        $pendingCopy = $s->sql->one($copyTable, $keys[2]);
        $cancelCopy = $s->sql->one($copyTable, $keys[0]);
        $s->sql->execute('DELETE FROM sis_withdrawal_request_recovery_copies WHERE id = ?', [$pendingId->value]);
        $s->sql->execute('DELETE FROM sis_withdrawal_request_recovery_copies WHERE id = ?', [$cancelId->value]);
        $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$pendingId->value]);
        $s->sql->update($table, $pendingOriginal, $keys[0]);
        try {
            $repair->run($app, $cancelId, true, 500, rebuildCopy: true);
            self::fail('Recovery accepted a pending request superseded by the withdrawal checkpoint.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($copyTable, $keys[0]));
            self::assertSame($pendingOriginal, $s->sql->one($table, $keys[0]));
        }
        $s->sql->update($table, $rows[0], $keys[0]);
        $s->sql->insert($copyTable, $cancelCopy);
        $s->sql->insert($table, $rows[2]);
        $s->sql->update($table, ['version' => 5], $keys[2]);
        self::assertSame('needs_reconciliation', $repair->run($app, $pendingId, false, 500, rebuildCopy: true));
        self::assertSame([], $s->sql->rows($copyTable, $keys[2]));
        self::assertSame('applied', $repair->run($app, $pendingId, true, 500, rebuildCopy: true));
        self::assertSame($pendingCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame($rows[2], $s->sql->one($table, $keys[2]));
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $keys[2]);
        self::assertSame('applied', $repair->run($app, $pendingId, true, 500, rebuildCopy: true));
        self::assertSame('ready', $repair->run($app, $pendingId, false, 500, rebuildCopy: true));
        self::assertSame($pendingCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($cancelled, $service->commit($app, $cancel['review_token'], true));
        $s->access->actor = $staff;
        self::assertSame($declined, $service->commit($app, $decline['review_token'], false));
        $s->sql->update($table, ['status' => 'pending'], $keys[0]);
        $s->sql->update($copyTable, ['status' => 'pending'], $keys[0]);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $keys[2]);
        self::assertSame('needs_reconciliation', $repair->runBatch($app, false, 500, true, $pendingId, $cancelId));
        self::assertSame('pending', $s->sql->one($table, $keys[0])['status']);
        self::assertSame('applied', $repair->runBatch($app, true, 500, true, $pendingId, $cancelId));
        self::assertSame($rows[0], $s->sql->one($table, $keys[0]));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $keys[0]));
        self::assertSame($pendingCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame('ready', $repair->runBatch($app, false, 500, true, $pendingId, $cancelId));
        $approval = $service->review($app, 'approve', $pendingId, 'Fictional approval.', false);
        $approved = $service->commit($app, $approval['review_token'], false);
        $reopen = $s->reviewStateService();
        $reopen->commit($app, $reopen->review($app, false, 'Fictional reconsideration.')['review_token']);
        $approvedRow = $s->sql->one($table, $keys[2]);
        $outcome = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$pendingId->value]);
        $receiptKey = ['id' => $approved['decision_id']];
        $receipt = $s->sql->one('sis_history_operations', $receiptKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receiptKey['id']]);
        try {
            $repair->run($app, $pendingId, true, 500);
            self::fail('Withdrawal recovery accepted a missing protected approval receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($table, $keys[2]));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($app, $pendingId, true, 500));
        self::assertSame('ready', $repair->run($app, $pendingId, true, 500));
        self::assertSame($approvedRow, $s->sql->one($table, $keys[2]));
        self::assertSame($outcome, $this->fixture->facts());
        self::assertSame('submitted', $s->admissions->application($app)->status->value);
        self::assertSame($approved, $service->commit($app, $approval['review_token'], false));

        $s->admissionPolicyService()->save('withdrawals', 'direct', 0);
        $s->access->actor = $owner;
        $direct = $service->review($app, 'direct', null, 'Fictional direct withdrawal.', true);
        $withdrawn = $service->commit($app, $direct['review_token'], true);
        $directId = new EntityId($withdrawn['request_id']);
        $directKey = ['id' => $directId->value];
        $directRow = $s->sql->one($table, $directKey);
        $s->sql->update($table, ['sealed_data' => 'Unreadable withdrawal'], $directKey);
        self::assertSame('applied', $repair->run($app, $directId, true, 500));
        self::assertSame($directRow, $s->sql->one($table, $directKey));
        self::assertSame($withdrawn, $service->commit($app, $direct['review_token'], true));

        $approvedCopy = $s->sql->one($copyTable, $keys[2]);
        $directCopy = $s->sql->one($copyTable, $directKey);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $keys[2]);
        $s->sql->execute('DELETE FROM sis_withdrawal_request_recovery_copies WHERE id = ?', [$directId->value]);
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlAdmissionWithdrawalRecovery::class, fn() => $repair);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationArtifactsCommand($console),
        );
        $base = ['--application' => $app->value, '--rebuild-withdrawal-copy' => true, '--json' => true];
        $approvedArgs = $base + ['--withdrawal-request' => $pendingId->value];
        $directArgs = $base + ['--withdrawal-request' => $directId->value];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receiptKey['id']]);
        self::assertSame(1, $tester->execute($approvedArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame('damaged', $s->sql->one($copyTable, $keys[2])['sealed_data']);
        $s->sql->insert('sis_history_operations', $receipt);
        foreach ([$approvedArgs, $directArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($approvedCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame($directCopy, $s->sql->one($copyTable, $directKey));
        $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$directId->value]);
        self::assertSame('applied', $repair->run($app, $directId, true, 500));
        self::assertSame($directRow, $s->sql->one($table, $directKey));
        self::assertSame($withdrawn, $service->commit($app, $direct['review_token'], true));

        $s->sql->update($copyTable, ['sealed_data' => $approvedCopy['sealed_data']], $directKey);
        self::assertSame(1, $tester->execute($directArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame($approvedCopy['sealed_data'], $s->sql->one($copyTable, $directKey)['sealed_data']);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $directKey);
        self::assertSame(3, $tester->execute($directArgs));
        self::assertSame('damaged', $s->sql->one($copyTable, $directKey)['sealed_data']);
        self::assertSame(0, $tester->execute($directArgs + ['--apply' => true]));
        self::assertSame($directCopy, $s->sql->one($copyTable, $directKey));
        self::assertSame($directRow, $s->sql->one($table, $directKey));
        self::assertSame($withdrawn, $service->commit($app, $direct['review_token'], true));

        $s->sql->update($table, ['owner_user_id' => $staff->value, 'status' => 'declined', 'version' => 1], $keys[2]);
        $s->sql->update($copyTable, ['status' => 'declined', 'sealed_data' => 'damaged'], $keys[2]);
        $s->sql->update($table, ['status' => 'cancelled', 'version' => 2], $directKey);
        $s->sql->update($copyTable, ['status' => 'cancelled'], $directKey);
        $damagedRequest = $s->sql->one($table, $keys[2]);
        $damagedCopy = $s->sql->one($copyTable, $keys[2]);
        if ($pg) {
            $pdo->exec("CREATE FUNCTION refuse_withdrawal_copy() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional copy update failure''; END'");
            $pdo->exec('CREATE TRIGGER refuse_withdrawal_copy BEFORE UPDATE ON sis_withdrawal_request_recovery_copies
                FOR EACH ROW EXECUTE FUNCTION refuse_withdrawal_copy()');
        } else {
            $pdo->exec("CREATE TRIGGER refuse_withdrawal_copy BEFORE UPDATE ON sis_withdrawal_request_recovery_copies
                BEGIN SELECT RAISE(ABORT, 'fictional copy update failure'); END");
        }
        try {
            self::assertSame(1, $tester->execute($approvedArgs + ['--apply' => true]));
            self::assertSame($damagedRequest, $s->sql->one($table, $keys[2]));
            self::assertSame($damagedCopy, $s->sql->one($copyTable, $keys[2]));
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER refuse_withdrawal_copy ON sis_withdrawal_request_recovery_copies');
                $pdo->exec('DROP FUNCTION refuse_withdrawal_copy()');
            } else {
                $pdo->exec('DROP TRIGGER refuse_withdrawal_copy');
            }
        }
        foreach ([$approvedArgs, $directArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($approvedRow, $s->sql->one($table, $keys[2]));
        self::assertSame($approvedCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame($directRow, $s->sql->one($table, $directKey));
        self::assertSame($directCopy, $s->sql->one($copyTable, $directKey));
        self::assertSame($withdrawn, $service->commit($app, $direct['review_token'], true));

        $declineCopy = $s->sql->one($copyTable, $keys[1]);
        $s->sql->execute('DELETE FROM sis_withdrawal_request_recovery_copies WHERE id = ?', [$cancelId->value]);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $keys[1]);
        $workingAudit = $s->sql->rows('sis_audit', [
            'subject_id' => $app->value, 'action' => 'admissions.withdrawal_cancel',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$workingAudit['id']]);
        $cancelArgs = $base + ['--withdrawal-request' => $cancelId->value];
        $declineArgs = $base + ['--withdrawal-request' => $declineId->value];
        self::assertSame(1, $tester->execute($cancelArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($copyTable, $keys[0]));
        try {
            $repair->run($app, $cancelId, true, 500);
            self::fail('Ordinary withdrawal restore accepted incomplete save audits.');
        } catch (CorruptHistoryException) {
            self::assertSame($rows[0], $s->sql->one($table, $keys[0]));
        }
        $s->sql->insert('sis_audit', $workingAudit);
        foreach ([$cancelArgs, $declineArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $keys[0]));
        self::assertSame($declineCopy, $s->sql->one($copyTable, $keys[1]));
        $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$cancelId->value]);
        self::assertSame('applied', $repair->run($app, $cancelId, true, 500));
        self::assertSame($rows[0], $s->sql->one($table, $keys[0]));
        self::assertSame($cancelled, $service->commit($app, $cancel['review_token'], true));
        $s->access->actor = $staff;
        self::assertSame($declined, $service->commit($app, $decline['review_token'], false));

        $batch = ['--application' => $app->value, '--json' => true,
            '--withdrawal-request' => $pendingId->value . ',' . $cancelId->value];
        foreach ([$pendingId, $cancelId] as $missing) {
            $s->sql->execute('DELETE FROM sis_admission_withdrawal_requests WHERE id = ?', [$missing->value]);
        }
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$workingAudit['id']]);
        self::assertSame(1, $tester->execute($batch + ['--apply' => true]));
        self::assertSame([], $s->sql->rows($table, $keys[2]));
        self::assertSame([], $s->sql->rows($table, $keys[0]));
        $s->sql->insert('sis_audit', $workingAudit);
        self::assertSame(3, $tester->execute($batch));
        self::assertSame([], $s->sql->rows($table, $keys[2]));
        self::assertSame(0, $tester->execute($batch + ['--apply' => true]));
        self::assertSame($approvedRow, $s->sql->one($table, $keys[2]));
        self::assertSame($rows[0], $s->sql->one($table, $keys[0]));
        $s->sql->execute('DELETE FROM sis_withdrawal_request_recovery_copies WHERE id = ?', [$pendingId->value]);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $keys[0]);
        $rebuildBatch = $batch + ['--rebuild-withdrawal-copy' => true];
        self::assertSame(0, $tester->execute($rebuildBatch + ['--apply' => true]));
        self::assertSame($approvedCopy, $s->sql->one($copyTable, $keys[2]));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $keys[0]));
        self::assertSame(0, $tester->execute($rebuildBatch));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
    }

    public function testAdmissionFollowUpRecoveryPreservesTargetAndAnswerRequests(): void
    {
        $s = $this->fixture->sis;
        $owner = $s->access->actor;
        $app = $this->fictionalFormApplication($s);
        $records = new \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository($s->sql, $s->dropCipher);
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($s->sql);
        $service = new \Domain\Admissions\Service\AdmissionChangeRequestService(
            $records, $s->admissions, $s->decisionLedger(), $s->access, $roles, $s->transactions, $s->audit,
            $s->clock, new \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository($s->sql),
        );
        $revision = $s->admissions->application($app)->version;
        $program = EntityId::generate();
        $term = EntityId::generate();
        $answers = EntityId::generate();
        $programMessage = 'Fictional program follow-up.';
        $requested = $service->request($app, $program, 'program', $programMessage, $revision);
        $service->request($app, $term, 'entry_term', 'Fictional term follow-up.', $revision);
        $pendingTerm = $s->sql->one('sis_admission_change_requests', ['id' => $term->value]);
        $pendingTermCopy = $s->sql->one('sis_admission_follow_up_recovery_copies', ['id' => $term->value]);
        $cancelled = $service->finish($app, $term, true, 0, $revision, 'Fictional cancellation.');
        $service->request($app, $answers, 'answers', 'Fictional answer follow-up.', $revision);
        $pendingAnswerCopy = $s->sql->one('sis_admission_follow_up_recovery_copies', ['id' => $answers->value]);
        $staff = $s->user();
        $s->access->actor = $staff;
        $closed = $service->finish($app, $answers, false, 0, $revision, 'Fictional admissions reply.');
        $s->access->actor = $owner;
        $table = \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository::TABLE;
        $copies = \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository::COPIES;
        $keys = array_map(static fn (EntityId $id): array => ['id' => $id->value], [$program, $term, $answers]);
        $rows = array_map(static fn (array $key): array => $s->sql->one($table, $key), $keys);
        $baseline = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$program->value]);
        $s->sql->update($table, ['sealed_data' => 'Unreadable cancellation'], $keys[1]);
        $s->sql->update($table, ['status' => 'requested', 'version' => 0], $keys[2]);
        try {
            $service->request($app, EntityId::generate(), 'program', $programMessage, $revision);
            self::fail('A missing captured request allowed a second request for the same area.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $keys[0]));
        }

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlAdmissionFollowUpRecovery(
            $s->sql, \EventStoreFixture::history($s->connection->queryBuilder()), $s->admissions, $s->decisionLedger(),
            $records, $roles, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($app, $program, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            foreach ([$program, $term, $answers] as $id) {
                self::assertSame('needs_reconciliation', $repair->run($app, $id, false, 500));
            }
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->update($copies, ['sealed_data' => $rows[1]['sealed_data']], $keys[0]);
        try {
            $repair->run($app, $program, true, 500);
            self::fail('Recovery accepted a copy from a different follow-up.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $keys[0]));
        }
        $s->sql->update($copies, ['sealed_data' => $rows[0]['sealed_data']], $keys[0]);
        foreach ([$program, $term, $answers] as $index => $id) {
            self::assertSame('applied', $repair->run($app, $id, true, 500));
            self::assertSame('ready', $repair->run($app, $id, false, 500));
            self::assertSame($rows[$index], $s->sql->one($table, $keys[$index]));
        }
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($requested, $service->request($app, $program, 'program', $programMessage, $revision));
        self::assertSame($cancelled, $service->finish($app, $term, true, 0, $revision, 'Fictional cancellation.'));
        $s->access->actor = $staff;
        self::assertSame($closed, $service->finish($app, $answers, false, 0, $revision, 'Fictional admissions reply.'));

        $retained = array_map(static fn (array $key): array => $s->sql->one($copies, $key), $keys);
        $s->sql->execute('DELETE FROM sis_admission_follow_up_recovery_copies WHERE id = ?', [$program->value]);
        $s->sql->execute('DELETE FROM sis_admission_follow_up_recovery_copies WHERE id = ?', [$term->value]);
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $keys[2]);
        $s->sql->update($table, $pendingTerm, $keys[1]);
        $audit = $s->sql->rows('sis_audit', [
            'subject_id' => $answers->value, 'action' => 'admissions.change_request_close',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlAdmissionFollowUpRecovery::class, fn() => $repair);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationArtifactsCommand($console),
        );
        $arguments = ['--application' => $app->value, '--rebuild-follow-up-copy' => true, '--json' => true];
        $termArgs = $arguments + ['--follow-up' => $term->value];
        $answerArgs = $arguments + ['--follow-up' => $answers->value];
        self::assertSame(1, $tester->execute($termArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($copies, $keys[1]));
        self::assertSame(1, $tester->execute($answerArgs + ['--apply' => true]));
        self::assertSame('damaged', $s->sql->one($copies, $keys[2])['sealed_data']);
        $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$answers->value]);
        $s->sql->update($copies, $retained[2], $keys[2]);
        try {
            $repair->run($app, $answers, true, 500);
            self::fail('Ordinary restore accepted a closed request with a missing closure audit.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $keys[2]));
        }
        $s->sql->insert($table, $rows[2]);
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $keys[2]);
        $s->sql->insert('sis_audit', $audit);
        $s->sql->update($table, $rows[1], $keys[1]);
        $s->sql->update($table, ['status' => 'requested', 'version' => 0], $keys[2]);
        foreach ([$program, $term, $answers] as $index => $id) {
            $args = $arguments + ['--follow-up' => $id->value];
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
            self::assertSame($rows[$index], $s->sql->one($table, $keys[$index]));
            self::assertSame($retained[$index], $s->sql->one($copies, $keys[$index]));
        }
        $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$answers->value]);
        self::assertSame('applied', $repair->run($app, $answers, true, 500));
        self::assertSame($closed, $service->finish($app, $answers, false, 0, $revision, 'Fictional admissions reply.'));

        foreach ([[$term, $pendingTermCopy, 1], [$answers, $pendingAnswerCopy, 2]] as [$id, $oldCopy, $index]) {
            $key = $keys[$index];
            $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$id->value]);
            $s->sql->update($copies, $oldCopy, $key);
            foreach ([false, true] as $apply) {
                try {
                    $repair->run($app, $id, $apply, 500);
                    self::fail('Ordinary recovery accepted a pending copy superseded by a resolution audit.');
                } catch (CorruptHistoryException) {
                    self::assertSame([], $s->sql->rows($table, $key));
                    self::assertSame($oldCopy, $s->sql->one($copies, $key));
                }
            }
            $s->sql->update($copies, $retained[$index], $key);
            self::assertSame('applied', $repair->run($app, $id, true, 500));
            self::assertSame($rows[$index], $s->sql->one($table, $key));
        }
        $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$program->value]);
        self::assertSame('needs_reconciliation', $repair->run($app, $program, false, 500));
        self::assertSame('applied', $repair->run($app, $program, true, 500));
        self::assertSame('ready', $repair->run($app, $program, false, 500));
        self::assertSame($rows[0], $s->sql->one($table, $keys[0]));

        $batch = ['--application' => $app->value, '--follow-up' => $program->value . ',' . $answers->value, '--json' => true];
        foreach ([$program, $answers] as $missing) {
            $s->sql->execute('DELETE FROM sis_admission_change_requests WHERE id = ?', [$missing->value]);
        }
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        self::assertSame(1, $tester->execute($batch + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($table, $keys[0]));
        self::assertSame([], $s->sql->rows($table, $keys[2]));
        $s->sql->insert('sis_audit', $audit);
        self::assertSame(3, $tester->execute($batch + ['--events' => '1']));
        self::assertSame(['status' => 'limited'], json_decode($tester->getDisplay(), true));
        self::assertSame(3, $tester->execute($batch));
        self::assertSame([], $s->sql->rows($table, $keys[0]));
        self::assertSame(0, $tester->execute($batch + ['--apply' => true]));
        self::assertSame($rows[0], $s->sql->one($table, $keys[0]));
        self::assertSame($rows[2], $s->sql->one($table, $keys[2]));
        $s->sql->execute('DELETE FROM sis_admission_follow_up_recovery_copies WHERE id = ?', [$program->value]);
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $keys[2]);
        $rebuildBatch = $batch + ['--rebuild-follow-up-copy' => true];
        self::assertSame(0, $tester->execute($rebuildBatch + ['--apply' => true]));
        self::assertSame($retained[0], $s->sql->one($copies, $keys[0]));
        self::assertSame($retained[2], $s->sql->one($copies, $keys[2]));
        self::assertSame(0, $tester->execute($rebuildBatch));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        self::assertSame(2, $tester->execute(array_replace($batch, ['--follow-up' => $program->value . ',' . $program->value])));
        $s->access->actor = $owner;
        $nextTerm = EntityId::generate();
        $service->request($app, $nextTerm, 'entry_term', 'Fictional later term follow-up.', $revision);
        $nextKey = ['id' => $nextTerm->value];
        $nextCopy = $s->sql->one($copies, $nextKey);
        $s->sql->update($table, ['status' => 'requested'], $keys[1]);
        $s->sql->update($copies, ['status' => 'requested'], $keys[1]);
        $s->sql->execute('DELETE FROM sis_admission_follow_up_recovery_copies WHERE id = ?', [$nextTerm->value]);
        $sameArea = array_replace($rebuildBatch, ['--follow-up' => $nextTerm->value . ',' . $term->value]);
        self::assertSame(3, $tester->execute($sameArea));
        self::assertSame('requested', $s->sql->one($table, $keys[1])['status']);
        self::assertSame([], $s->sql->rows($copies, $nextKey));
        self::assertSame(0, $tester->execute($sameArea + ['--apply' => true]));
        self::assertSame($rows[1], $s->sql->one($table, $keys[1]));
        self::assertSame($retained[1], $s->sql->one($copies, $keys[1]));
        self::assertSame($nextCopy, $s->sql->one($copies, $nextKey));
        self::assertSame(0, $tester->execute($sameArea));
    }

    public function testApplicationRoutingRecoveryRestoresMissingFormApplicationWithOriginalCounters(): void
    {
        $s = $this->fixture->sis;
        $app = $this->fictionalFormApplication($s);
        $answers = $s->applicationRevisionService();
        $request = $answers->review($app, 'request', ['instructions' => 'Fictional answer correction.'], false);
        $answers->commit($app, $request['review_token'], false);
        $revision = $answers->review($app, 'submit', [
            'answers' => ['statement' => 'Fictional revised answer.'], 'reason' => 'Fictional clarification.',
        ], true);
        $submitted = $answers->commit($app, $revision['review_token'], true);
        $withdrawal = $s->withdrawalService();
        $open = $withdrawal->review($app, 'request', null, 'Fictional withdrawal.', true);
        $withdrawal->commit($app, $open['review_token'], true);
        $key = ['id' => $app->value];
        $appRow = $s->sql->one('sis_applications', $key);
        $intake = $s->sql->one('sis_application_intake', $key);
        $original = $s->sql->one('sis_form_submissions', ['application_id' => $app->value]);
        $revised = $s->sql->one('sis_application_revisions', ['id' => $submitted['revision_id']]);
        $copyTable = \Infrastructure\Persistence\SqlApplicationRevisionCheckpoint::TABLE;
        $checkpoint = $s->sql->one($copyTable, $key);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::down(300, $s->clock->now());
        $mode->method('status')->willReturn($window);
        $repair = new \Infrastructure\Projection\SqlApplicationRoutingRecovery(
            $s->sql, \EventStoreFixture::history($s->connection->queryBuilder()), $s->admissions, $s->decisionLedger(),
            $mode,
            $s->transactions,
            new \Infrastructure\Persistence\SqlApplicationRevisionCheckpoint($s->sql, $s->dropCipher),
            new \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository($s->sql, $s->dropCipher),
        );
        $s->sql->update('sis_applications', ['answer_revision' => 0, 'withdrawal_revision' => 0], $key);
        try {
            $s->applicationRevisions()->revision($app);
            self::fail('A stale request counter was accepted before reconciliation.');
        } catch (CorruptHistoryException) {
            self::assertSame('0', (string) $s->sql->one('sis_applications', $key)['answer_revision']);
        }
        self::assertSame('applied', $repair->run($app, true, 500));
        self::assertSame($appRow, $s->sql->one('sis_applications', $key));
        $journal = \EventStoreFixture::historyDigest($s->sql);
        foreach (['sis_form_submissions', 'sis_application_revisions', 'sis_admission_updates',
            'sis_admission_withdrawal_requests'] as $table) {
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE application_id = ?', [$app->value]);
        }
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$app->value]);
        $s->sql->execute('DELETE FROM sis_applications WHERE id = ?', [$app->value]);
        $s->sql->execute('DELETE FROM sis_application_revision_checkpoints WHERE id = ?', [$app->value]);
        self::assertSame('not_found', $repair->run($app, true, 500));
        self::assertSame([], $s->sql->rows('sis_applications', $key));
        $s->sql->insert($copyTable, $checkpoint);
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($app, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame('applied', $repair->run($app, true, 500));
        self::assertSame('ready', $repair->run($app, true, 500));
        self::assertSame($appRow, $s->sql->one('sis_applications', $key));
        self::assertSame($intake, $s->sql->one('sis_application_intake', $key));
        self::assertSame($original, $s->sql->one('sis_form_submissions', ['application_id' => $app->value]));
        self::assertSame($revised, $s->sql->one('sis_application_revisions', ['id' => $submitted['revision_id']]));
        self::assertSame($checkpoint, $s->sql->one($copyTable, $key));
        self::assertSame($journal, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame($submitted, $answers->commit($app, $revision['review_token'], true));
    }

    private function fictionalFormApplication(\SisFixture $s): EntityId
    {
        $person = $s->legacyPerson($s->access->actor, 'Fictional', 'Applicant');
        $forms = new \Domain\Admissions\Service\ApplicationFormService(
            new \Infrastructure\Persistence\Repository\SqlApplicationFormRepository($s->sql),
            $s->admissionsService(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->submissionService(),
        );
        $form = $forms->save(null, $s->program, 'Fictional retained form', [
            ['key' => 'statement', 'label' => 'Statement', 'type' => 'textarea', 'required' => true],
        ], null);
        $forms->publish($form->id, 0);
        return $forms->submit(EntityId::generate(), $form->id, $person->id, $s->term, [
            'statement' => 'Fictional original.',
        ]);
    }

    public function testApplicationAnswerRequestRecoveryPreservesPendingAndCancelledRequests(): void
    {
        $s = $this->fixture->sis;
        $id = $this->fictionalFormApplication($s);
        $answers = $s->applicationRevisionService();
        $first = $answers->review($id, 'request', ['instructions' => 'Fictional initial request.'], false);
        $firstReceipt = $answers->commit($id, $first['review_token'], false);
        $initialCopy = $s->sql->one('sis_answer_request_recovery_copies', ['id' => $firstReceipt['revision_id']]);
        $cancel = $answers->review($id, 'cancel', ['reason' => 'Fictional closure.'], false);
        $cancelReceipt = $answers->commit($id, $cancel['review_token'], false);
        $next = $answers->review($id, 'request', ['instructions' => 'Fictional second request.'], false);
        $nextReceipt = $answers->commit($id, $next['review_token'], false);
        $cancelId = new EntityId($cancelReceipt['revision_id']);
        $pendingId = new EntityId($nextReceipt['revision_id']);
        $closedKey = ['id' => $cancelId->value];
        $pendingKey = ['id' => $pendingId->value];
        $table = 'sis_application_revisions';
        $copyTable = 'sis_answer_request_recovery_copies';
        $closedRow = $s->sql->one($table, $closedKey);
        $pendingRow = $s->sql->one($table, $pendingKey);
        $baseline = $this->fixture->facts();
        $s->sql->update($table, ['sealed_data' => 'Unreadable request'], $closedKey);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$pendingId->value]);
        try {
            $s->decisionService()->review($id, true, 'Fictional decision.');
            self::fail('Admissions review ignored a missing pending correction request.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $pendingKey));
        }
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlApplicationArtifactsRecovery(
            $s->sql, \EventStoreFixture::history($s->connection->queryBuilder()), $s->admissions, $s->decisionLedger(),
            new \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository($s->sql, $s->dropCipher),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($id, true, 500, $pendingId));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($id, false, 500, $cancelId));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('applied', $repair->run($id, true, 500, $cancelId));
        self::assertSame('needs_reconciliation', $repair->run($id, false, 500, $pendingId));
        $s->sql->update($copyTable, ['sealed_data' => $closedRow['sealed_data']], $pendingKey);
        try {
            $repair->run($id, true, 500, $pendingId);
            self::fail('Recovery accepted a different request ciphertext.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $pendingKey));
        }
        $s->sql->update($copyTable, ['sealed_data' => $pendingRow['sealed_data']], $pendingKey);
        self::assertSame('applied', $repair->run($id, true, 500, $pendingId));
        self::assertSame('ready', $repair->run($id, true, 500, $cancelId));
        self::assertSame($pendingRow, $s->sql->one($table, $pendingKey));
        self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($firstReceipt, $answers->commit($id, $first['review_token'], false));
        self::assertSame($cancelReceipt, $answers->commit($id, $cancel['review_token'], false));
        self::assertSame($pendingId->value, $s->applicationRevisions()->pending($id)['id']);

        $cancelCopy = $s->sql->one($copyTable, $closedKey);
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$cancelId->value]);
        $audit = $s->sql->rows('sis_audit', [
            'subject_id' => $id->value, 'action' => 'admissions.answers_cancel',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlApplicationArtifactsRecovery::class, fn() => $repair);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationArtifactsCommand($console),
        );
        $arguments = [
            '--application' => $id->value, '--answer-request' => $cancelId->value,
            '--rebuild-answer-request-copy' => true, '--json' => true,
        ];
        self::assertSame(1, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($copyTable, $closedKey));
        $s->sql->insert($copyTable, $cancelCopy);
        try {
            $repair->run($id, true, 500, $cancelId);
            self::fail('Ordinary cancelled answer recovery accepted a missing cancellation audit.');
        } catch (CorruptHistoryException) {
            self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        }
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$cancelId->value]);
        $s->sql->insert('sis_audit', $audit);
        self::assertSame(3, $tester->execute($arguments));
        self::assertSame([], $s->sql->rows($copyTable, $closedKey));
        self::assertSame(0, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $closedKey));
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $closedKey);
        self::assertSame(0, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame(0, $tester->execute($arguments));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $closedKey));
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$cancelId->value]);
        self::assertSame('applied', $repair->run($id, true, 500, $cancelId));
        self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        self::assertSame($cancelReceipt, $answers->commit($id, $cancel['review_token'], false));
        self::assertSame($pendingRow, $s->sql->one($table, $pendingKey));

        $pendingCopy = $s->sql->one($copyTable, $pendingKey);
        $pendingArguments = array_replace($arguments, ['--answer-request' => $pendingId->value]);
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$pendingId->value]);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$cancelId->value]);
        self::assertSame(1, $tester->execute($pendingArguments + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($copyTable, $pendingKey));
        self::assertSame('applied', $repair->run($id, true, 500, $cancelId));
        self::assertSame(3, $tester->execute($pendingArguments));
        self::assertSame([], $s->sql->rows($copyTable, $pendingKey));
        self::assertSame(0, $tester->execute($pendingArguments + ['--apply' => true]));
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $pendingKey);
        self::assertSame(0, $tester->execute($pendingArguments + ['--apply' => true]));
        self::assertSame($pendingCopy, $s->sql->one($copyTable, $pendingKey));
        self::assertSame(0, $tester->execute($pendingArguments));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));

        $revision = $answers->review($id, 'submit', [
            'answers' => ['statement' => 'Fictional corrected answers.'], 'reason' => 'Fictional clarification.',
        ], true);
        $answers->commit($id, $revision['review_token'], true);
        self::assertSame([], $s->sql->rows($copyTable, $pendingKey));
        self::assertSame('submitted', $s->sql->one($table, $pendingKey)['status']);
        $laterRequest = $answers->review($id, 'request', ['instructions' => 'Fictional later request.'], false);
        $later = $answers->commit($id, $laterRequest['review_token'], false);
        $laterKey = ['id' => $later['revision_id']];
        $laterCopy = $s->sql->one($copyTable, $laterKey);
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$laterKey['id']]);
        $laterArguments = array_replace($arguments, ['--answer-request' => $laterKey['id']]);
        self::assertSame(0, $tester->execute($laterArguments + ['--apply' => true]));
        self::assertSame($laterCopy, $s->sql->one($copyTable, $laterKey));
        self::assertSame($later, $answers->commit($id, $laterRequest['review_token'], false));
        $laterRow = $s->sql->one($table, $laterKey);
        $s->sql->update($table, ['version' => 5, 'status' => 'cancelled'], $laterKey);
        $s->sql->update($copyTable, ['status' => 'cancelled', 'sealed_data' => 'damaged'], $laterKey);
        $damaged = $s->sql->one($table, $laterKey);
        if ($pg) {
            $pdo->exec("CREATE FUNCTION refuse_answer_copy() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional answer copy failure''; END'");
            $pdo->exec('CREATE TRIGGER refuse_answer_copy BEFORE UPDATE ON sis_answer_request_recovery_copies
                FOR EACH ROW EXECUTE FUNCTION refuse_answer_copy()');
        } else {
            $pdo->exec("CREATE TRIGGER refuse_answer_copy BEFORE UPDATE ON sis_answer_request_recovery_copies
                BEGIN SELECT RAISE(ABORT, 'fictional answer copy failure'); END");
        }
        try {
            self::assertSame(1, $tester->execute($laterArguments + ['--apply' => true]));
            self::assertSame($damaged, $s->sql->one($table, $laterKey));
            self::assertSame('damaged', $s->sql->one($copyTable, $laterKey)['sealed_data']);
        } finally {
            if ($pg) {
                $pdo->exec('DROP TRIGGER refuse_answer_copy ON sis_answer_request_recovery_copies');
                $pdo->exec('DROP FUNCTION refuse_answer_copy()');
            } else {
                $pdo->exec('DROP TRIGGER refuse_answer_copy');
            }
        }
        $s->sql->update($table, ['version' => 0, 'status' => 'requested'], $closedKey);
        $s->sql->update($copyTable, ['status' => 'requested'], $closedKey);
        self::assertSame(0, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $closedKey));
        self::assertSame(3, $tester->execute($laterArguments));
        self::assertSame($damaged, $s->sql->one($table, $laterKey));
        self::assertSame(0, $tester->execute($laterArguments + ['--apply' => true]));
        self::assertSame($laterRow, $s->sql->one($table, $laterKey));
        self::assertSame($laterCopy, $s->sql->one($copyTable, $laterKey));
        self::assertSame(0, $tester->execute($laterArguments));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$laterKey['id']]);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$laterKey['id']]);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$cancelId->value]);
        $s->sql->update($copyTable, $initialCopy, $closedKey);
        try {
            $repair->run($id, true, 500, $cancelId);
            self::fail('A superseded pending copy recreated an already cancelled request.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows($table, $closedKey));
            self::assertSame($initialCopy, $s->sql->one($copyTable, $closedKey));
        }
        $s->sql->update($copyTable, $cancelCopy, $closedKey);
        $s->sql->insert($table, $closedRow);
        $s->sql->insert($table, $laterRow);
        $s->sql->insert($copyTable, $laterCopy);
        self::assertSame('ready', $repair->run($id, false, 500, new EntityId($laterKey['id'])));
        $batch = array_replace($arguments, ['--answer-request' => $laterKey['id'] . ',' . $cancelId->value]);
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$cancelId->value]);
        $s->sql->update($copyTable, ['sealed_data' => 'damaged'], $laterKey);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$laterKey['id']]);
        self::assertSame(1, $tester->execute($batch + ['--apply' => true]));
        self::assertSame([], $s->sql->rows($copyTable, $closedKey));
        $s->sql->insert($table, $laterRow);
        $s->sql->update($table, ['status' => 'requested', 'version' => 0], $closedKey);
        self::assertSame(3, $tester->execute($batch));
        self::assertSame([], $s->sql->rows($copyTable, $closedKey));
        self::assertSame(0, $tester->execute($batch + ['--apply' => true]));
        self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        self::assertSame($cancelCopy, $s->sql->one($copyTable, $closedKey));
        self::assertSame($laterCopy, $s->sql->one($copyTable, $laterKey));
        self::assertSame(0, $tester->execute($batch));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        unset($batch['--rebuild-answer-request-copy']);
        $batch['--answer-request'] = $laterKey['id'] . ',' . $cancelId->value;
        foreach ([$cancelId->value, $laterKey['id']] as $missing) {
            $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$missing]);
        }
        $s->sql->execute('DELETE FROM sis_answer_request_recovery_copies WHERE id = ?', [$laterKey['id']]);
        self::assertSame(1, $tester->execute($batch + ['--apply' => true]));
        self::assertSame([], $s->sql->rows($table, $closedKey));
        $s->sql->insert($copyTable, $laterCopy);
        self::assertSame(3, $tester->execute($batch));
        self::assertSame([], $s->sql->rows($table, $closedKey));
        self::assertSame([], $s->sql->rows($table, $laterKey));
        self::assertSame(0, $tester->execute($batch + ['--apply' => true]));
        self::assertSame($closedRow, $s->sql->one($table, $closedKey));
        self::assertSame($laterRow, $s->sql->one($table, $laterKey));
        self::assertSame(0, $tester->execute($batch));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        $this->expectException(CorruptHistoryException::class);
        $repair->run($id, true, 500, $pendingId);
    }

    public function testApplicationArtifactsRecoveryPreservesSubmittedAnswersAndAcceptedOffer(): void
    {
        $s = $this->fixture->sis;
        $id = $this->fictionalFormApplication($s);
        $answers = $s->applicationRevisionService();
        $request = $answers->review($id, 'request', ['instructions' => 'Fictional request.'], false);
        $answers->commit($id, $request['review_token'], false);
        $revision = $answers->review($id, 'submit', [
            'answers' => ['statement' => 'Fictional revision.'], 'reason' => 'Fictional clarification.',
        ], true);
        $submitted = $answers->commit($id, $revision['review_token'], true);
        $decision = $s->decisionService();
        $decision->commit($id, $decision->review($id, true, 'Fictional admission decision.')['review_token']);
        $offers = $s->offerService();
        $issue = $offers->review($id, [
            'action' => 'issue', 'title' => 'Fictional offer', 'message' => 'Fictional offer terms.',
            'respond_by' => '', 'reason' => 'Fictional admitted applicant.',
        ], false);
        $offers->commit($id, $issue['review_token'], false);
        $response = $offers->review($id, ['action' => 'accept'], true);
        $accepted = $offers->commit($id, $response['review_token'], true);
        $revisionKey = ['id' => $submitted['revision_id']];
        $table = 'sis_application_revisions';
        $row = $s->sql->one($table, $revisionKey);
        $originalTable = 'sis_form_submissions';
        $original = $s->sql->one($originalTable, ['application_id' => $id->value]);
        $originalKey = ['id' => $original['id']];
        $revisionCopies = 'sis_application_revision_copies';
        $baseline = $this->fixture->facts();
        $s->sql->update($table, ['status' => 'requested', 'version' => 0], $revisionKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlApplicationArtifactsRecovery(
            $s->sql,
            $history,
            $s->admissions,
            $s->decisionLedger(),
            new \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository($s->sql, $s->dropCipher),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($id, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($id, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Admissions\ValueObject\AdmissionDecisionId($id->value),
            'admission_decision',
        );
        $operation = $history->latest($stream)->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $operation]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $repair->run($id, true, 500);
            self::fail('Recovery accepted a missing offer response receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('requested', $s->sql->one($table, $revisionKey)['status']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $s->sql->update($table, ['sealed_data' => 'unreadable'], $revisionKey);
        $s->sql->update($revisionCopies, ['sealed_data' => 'unreadable'], $revisionKey);
        $s->sql->execute('DELETE FROM sis_form_submissions WHERE id = ?', [$original['id']]);
        try {
            $repair->run($id, true, 500);
            self::fail('Recovery accepted unreadable answers.');
        } catch (CorruptHistoryException) {
            self::assertSame('requested', $s->sql->one($table, $revisionKey)['status']);
            self::assertSame([], $s->sql->rows($originalTable, $originalKey));
        }
        $s->sql->update($revisionCopies, ['sealed_data' => $row['sealed_data']], $revisionKey);
        self::assertSame('needs_reconciliation', $repair->run($id, false, 500));
        self::assertSame('applied', $repair->run($id, true, 500));
        self::assertSame('ready', $repair->run($id, false, 500));
        self::assertSame($row, $s->sql->one($table, $revisionKey));
        self::assertSame($original, $s->sql->one($originalTable, $originalKey));
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$revisionKey['id']]);
        $s->sql->update($originalTable, ['encrypted_answers' => 'unreadable'], $originalKey);
        self::assertSame('applied', $repair->run($id, true, 500));
        self::assertSame($row, $s->sql->one($table, $revisionKey));
        self::assertSame($original, $s->sql->one($originalTable, $originalKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame('Fictional revision.', $answers->current($id, true)['answers']['statement']);
        self::assertSame('Fictional original.', $answers->current($id, true, original: true)['answers']['statement']);
        self::assertSame($accepted, $offers->commit($id, $response['review_token'], true));

        $applicationKey = ['id' => $id->value];
        $applicationRow = $s->sql->one('sis_applications', $applicationKey);
        $intake = $s->sql->one('sis_application_intake', $applicationKey);
        $routing = new \Infrastructure\Projection\SqlApplicationRoutingRecovery(
            $s->sql,
            $history,
            $s->admissions,
            $s->decisionLedger(),
            $mode,
            $s->transactions,
            new \Infrastructure\Persistence\SqlApplicationRevisionCheckpoint($s->sql, $s->dropCipher),
            new \Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository($s->sql, $s->dropCipher),
        );
        $s->sql->update('sis_applications', ['version' => 0], $applicationKey);
        $s->sql->execute('DELETE FROM sis_application_intake WHERE id = ?', [$id->value]);
        $s->sql->execute('DELETE FROM sis_form_submissions WHERE id = ?', [$original['id']]);
        $s->sql->update($table, ['sealed_data' => 'unreadable'], $revisionKey);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $routing->run($id, true, 500, withAnswers: true);
            self::fail('Coupled routing and answer recovery accepted a missing decision receipt.');
        } catch (HistoryVerificationFailedException) {
            self::assertSame(0, (int) $s->sql->one('sis_applications', $applicationKey)['version']);
            self::assertSame([], $s->sql->rows('sis_application_intake', $applicationKey));
            self::assertSame([], $s->sql->rows($originalTable, $originalKey));
            self::assertSame('unreadable', $s->sql->one($table, $revisionKey)['sealed_data']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlApplicationRoutingRecovery::class, fn() => $routing);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationRoutingCommand($console),
        );
        $arguments = ['--application' => $id->value, '--with-answers' => true, '--json' => true];
        self::assertSame(3, $tester->execute($arguments));
        self::assertSame(['status' => 'needs_reconciliation'], json_decode($tester->getDisplay(), true));
        self::assertSame([], $s->sql->rows($originalTable, $originalKey));
        self::assertSame(0, $tester->execute($arguments + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($applicationRow, $s->sql->one('sis_applications', $applicationKey));
        self::assertSame($intake, $s->sql->one('sis_application_intake', $applicationKey));
        self::assertSame($row, $s->sql->one($table, $revisionKey));
        self::assertSame($original, $s->sql->one($originalTable, $originalKey));
        self::assertSame('ready', $routing->run($id, false, 500, withAnswers: true));
        self::assertSame($accepted, $offers->commit($id, $response['review_token'], true));

        $submissionCopies = 'sis_form_submission_copies';
        $expectedOriginalCopy = $s->sql->one($submissionCopies, $originalKey);
        $expectedRevisionCopy = $s->sql->one($revisionCopies, $revisionKey);
        $s->sql->execute('DELETE FROM sis_form_submission_copies WHERE id = ?', [$original['id']]);
        $s->sql->update($revisionCopies, ['sealed_data' => 'damaged'], $revisionKey);
        $damagedCopy = $s->sql->one($revisionCopies, $revisionKey);
        $s->sql->update($table, ['sealed_data' => 'unreadable'], $revisionKey);
        $copyArguments = ['--application' => $id->value, '--repair-answer-copies' => true, '--json' => true];
        self::assertSame(1, $tester->execute($copyArguments + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($submissionCopies, $originalKey));
        self::assertSame($damagedCopy, $s->sql->one($revisionCopies, $revisionKey));
        $s->sql->update($table, ['sealed_data' => $row['sealed_data']], $revisionKey);
        self::assertSame(3, $tester->execute($copyArguments));
        self::assertSame([], $s->sql->rows($submissionCopies, $originalKey));
        self::assertSame(0, $tester->execute($copyArguments + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($expectedOriginalCopy, $s->sql->one($submissionCopies, $originalKey));
        self::assertSame($expectedRevisionCopy, $s->sql->one($revisionCopies, $revisionKey));
        self::assertSame(0, $tester->execute($copyArguments));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$revisionKey['id']]);
        $s->sql->execute('DELETE FROM sis_form_submissions WHERE id = ?', [$original['id']]);
        self::assertSame('applied', $routing->run($id, true, 500, withAnswers: true));
        self::assertSame($row, $s->sql->one($table, $revisionKey));
        self::assertSame($original, $s->sql->one($originalTable, $originalKey));
        self::assertSame($accepted, $offers->commit($id, $response['review_token'], true));

        $s->sql->update($submissionCopies, ['sealed_data' => 'damaged'], $originalKey);
        $s->sql->execute('DELETE FROM sis_application_revisions WHERE id = ?', [$revisionKey['id']]);
        $s->sql->execute('DELETE FROM sis_application_revision_copies WHERE id = ?', [$revisionKey['id']]);
        $mixed = $copyArguments + ['--with-answers' => true];
        self::assertSame(1, $tester->execute($mixed + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame('damaged', $s->sql->one($submissionCopies, $originalKey)['sealed_data']);
        self::assertSame([], $s->sql->rows($table, $revisionKey));
        $s->sql->insert($revisionCopies, $expectedRevisionCopy);
        self::assertSame(3, $tester->execute($mixed));
        self::assertSame('damaged', $s->sql->one($submissionCopies, $originalKey)['sealed_data']);
        self::assertSame([], $s->sql->rows($table, $revisionKey));
        self::assertSame(0, $tester->execute($mixed + ['--apply' => true]));
        self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
        self::assertSame($expectedOriginalCopy, $s->sql->one($submissionCopies, $originalKey));
        self::assertSame($row, $s->sql->one($table, $revisionKey));
        self::assertSame(0, $tester->execute($mixed));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        self::assertSame($accepted, $offers->commit($id, $response['review_token'], true));
    }

    public function testAdmissionCaseworkRoutingRecoveryPreservesAuthenticatedWorkingState(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionCaseworkFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\AdmissionCaseworkFixture(sis: $s);
        $fixture->service->save($fixture->application, ['office' => 'Admissions'], 0, 'me');
        $preset = EntityId::generate();
        $fixture->service->savePreset($preset, [
            'name' => 'Fictional checklist',
            'enabled' => false,
            'items' => [[
                'key' => 'transcript', 'label' => 'Fictional transcript', 'instructions' => 'Send to admissions.',
                'needed' => true, 'visible' => true,
            ]],
        ], 0);
        $caseTable = 'sis_admission_cases';
        $presetTable = 'sis_admission_checklists';
        $caseKey = ['application_id' => $fixture->application->value];
        $presetKey = ['id' => $preset->value];
        $original = $s->sql->one($caseTable, $caseKey);
        $definition = $s->sql->one($presetTable, $presetKey);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlAdmissionCaseworkRecovery(
            $s->sql,
            new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository($s->sql, $fixture->campus->cipher),
            $mode,
            $s->transactions,
        );
        $console = clone \Codefy\Framework\Helpers\app();
        $console->delegate(\Infrastructure\Projection\SqlAdmissionCaseworkRecovery::class, fn() => $repair);
        $tester = new \Symfony\Component\Console\Tester\CommandTester(
            new \Application\Console\Commands\ReconcileApplicationArtifactsCommand($console),
        );
        $s->sql->update($caseTable, ['office' => 'Damaged', 'assigned_to' => null], $caseKey);
        $s->sql->update($presetTable, ['enabled' => 1, 'version' => 2], $presetKey);
        $caseArgs = ['--application' => $fixture->application->value, '--casework' => true, '--json' => true];
        $presetArgs = ['--checklist-preset' => $preset->value, '--json' => true];
        self::assertSame(1, $tester->execute($presetArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame(1, (int) $s->sql->one($presetTable, $presetKey)['enabled']);
        $s->sql->update($presetTable, ['version' => $definition['version']], $presetKey);
        foreach ([$caseArgs, $presetArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($original, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));

        $originalCopy = $s->sql->one('sis_admission_case_recovery_copies', ['id' => $fixture->application->value]);
        $fixture->service->save($fixture->application, ['office' => 'Registrar'], 1, 'keep');
        $laterCase = $s->sql->one($caseTable, $caseKey);
        $s->sql->execute('DELETE FROM sis_admission_cases WHERE id = ?', [$laterCase['id']]);
        $s->sql->execute('DELETE FROM sis_admission_checklists WHERE id = ?', [$preset->value]);
        try {
            $fixture->service->save($fixture->application, ['office' => 'Fictional overwrite'], 0, 'keep');
            self::fail('Casework creation accepted a retained missing record.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows($caseTable, $caseKey));
        }
        $copies = 'sis_admission_case_recovery_copies';
        $copyKey = ['id' => $fixture->application->value];
        $copy = $s->sql->one($copies, $copyKey);
        $s->sql->update($copies, ['sealed_data' => $originalCopy['sealed_data']], $copyKey);
        self::assertSame(1, $tester->execute($caseArgs));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame(1, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame([], $s->sql->rows($caseTable, $caseKey));
        self::assertSame($originalCopy, $s->sql->one($copies, $copyKey));
        $presetAudit = $s->sql->rows('sis_audit', [
            'subject_id' => $preset->value,
            'action' => 'admissions.checklist_preset_updated',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$presetAudit['id']]);
        self::assertSame(1, $tester->execute($presetArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($presetTable, $presetKey));
        $s->sql->insert('sis_audit', $presetAudit);
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $copyKey);
        self::assertSame(1, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($caseTable, $caseKey));
        $s->sql->update($copies, ['sealed_data' => $copy['sealed_data']], $copyKey);
        foreach ([$caseArgs, $presetArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));

        $presetCopies = 'sis_admission_checklist_recovery_copies';
        $s->sql->execute('DELETE FROM sis_admission_case_recovery_copies WHERE id = ?', [$copyKey['id']]);
        $s->sql->execute('DELETE FROM sis_admission_checklist_recovery_copies WHERE id = ?', [$preset->value]);
        $audit = $s->sql->rows('sis_audit', [
            'subject_id' => $fixture->application->value,
            'action' => 'admissions.casework_updated',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        $caseCopyArgs = $caseArgs + ['--rebuild-casework-copy' => true];
        $presetCopyArgs = $presetArgs + ['--rebuild-casework-copy' => true];
        self::assertSame(1, $tester->execute($caseCopyArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame([], $s->sql->rows($copies, $copyKey));
        $s->sql->insert('sis_audit', $audit);
        self::assertSame(3, $tester->execute($caseCopyArgs));
        self::assertSame(3, $tester->execute($presetCopyArgs));
        self::assertSame([], $s->sql->rows($copies, $copyKey));
        self::assertSame([], $s->sql->rows($presetCopies, $presetKey));
        self::assertSame(0, $tester->execute($caseCopyArgs + ['--apply' => true]));
        self::assertSame(0, $tester->execute($presetCopyArgs + ['--apply' => true]));
        self::assertSame(0, $tester->execute($caseCopyArgs));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        $s->sql->execute('DELETE FROM sis_admission_cases WHERE id = ?', [$laterCase['id']]);
        $s->sql->execute('DELETE FROM sis_admission_checklists WHERE id = ?', [$preset->value]);
        self::assertSame(0, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame(0, $tester->execute($presetArgs + ['--apply' => true]));
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));

        $s->sql->update($copies, ['sealed_data' => $originalCopy['sealed_data']], $copyKey);
        self::assertSame(1, $tester->execute($caseCopyArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame($originalCopy, $s->sql->one($copies, $copyKey));
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $copyKey);
        $s->sql->update($presetCopies, ['sealed_data' => 'damaged'], $presetKey);
        foreach ([[$caseCopyArgs, $copies, $copyKey], [$presetCopyArgs, $presetCopies, $presetKey]] as [$args, $table, $key]) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame('damaged', $s->sql->one($table, $key)['sealed_data']);
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        $s->sql->execute('DELETE FROM sis_admission_cases WHERE id = ?', [$laterCase['id']]);
        $s->sql->execute('DELETE FROM sis_admission_checklists WHERE id = ?', [$preset->value]);
        self::assertSame(0, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame(0, $tester->execute($presetArgs + ['--apply' => true]));
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));

        $caseVersionArgs = $caseArgs + ['--repair-casework-version' => true];
        $presetVersionArgs = $presetArgs + ['--repair-casework-version' => true];
        $currentCopy = $s->sql->one($copies, $copyKey);
        $s->sql->update($caseTable, ['version' => 70], $caseKey);
        $s->sql->update($presetTable, ['version' => 80], $presetKey);
        $s->sql->update($copies, ['sealed_data' => $originalCopy['sealed_data']], $copyKey);
        self::assertSame(1, $tester->execute($caseVersionArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame(70, (int) $s->sql->one($caseTable, $caseKey)['version']);
        $s->sql->update($copies, ['sealed_data' => $currentCopy['sealed_data']], $copyKey);
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        self::assertSame(1, $tester->execute($caseVersionArgs + ['--apply' => true]));
        self::assertSame(70, (int) $s->sql->one($caseTable, $caseKey)['version']);
        $s->sql->insert('sis_audit', $audit);
        self::assertSame(3, $tester->execute($caseVersionArgs));
        self::assertSame(70, (int) $s->sql->one($caseTable, $caseKey)['version']);
        self::assertSame(3, $tester->execute($presetVersionArgs));
        self::assertSame(80, (int) $s->sql->one($presetTable, $presetKey)['version']);
        self::assertSame(0, $tester->execute($caseVersionArgs + ['--apply' => true]));
        self::assertSame(0, $tester->execute($presetVersionArgs + ['--apply' => true]));
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        self::assertSame($currentCopy, $s->sql->one($copies, $copyKey));
        self::assertSame(0, $tester->execute($caseArgs));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));

        $s->sql->update($caseTable, ['version' => 70, 'encrypted_payload' => 'unreadable'], $caseKey);
        $s->sql->update($presetTable, ['version' => 80, 'encrypted_definition' => 'unreadable'], $presetKey);
        $s->sql->update($copies, ['sealed_data' => $originalCopy['sealed_data']], $copyKey);
        self::assertSame(1, $tester->execute($caseVersionArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame('unreadable', $s->sql->one($caseTable, $caseKey)['encrypted_payload']);
        $s->sql->update($copies, ['sealed_data' => $currentCopy['sealed_data']], $copyKey);
        foreach ([$caseVersionArgs, $presetVersionArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        self::assertSame($currentCopy, $s->sql->one($copies, $copyKey));

        $s->sql->update($caseTable, $original, $caseKey);
        $s->sql->update($copies, ['sealed_data' => $originalCopy['sealed_data']], $copyKey);
        foreach ([$caseArgs, $caseCopyArgs] as $args) {
            self::assertSame(1, $tester->execute($args));
            self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
            self::assertSame(1, $tester->execute($args + ['--apply' => true]));
            self::assertSame($original, $s->sql->one($caseTable, $caseKey));
            self::assertSame($originalCopy, $s->sql->one($copies, $copyKey));
        }
        $s->sql->update($caseTable, $laterCase, $caseKey);
        $s->sql->update($copies, ['sealed_data' => $currentCopy['sealed_data']], $copyKey);
        self::assertSame(0, $tester->execute($caseArgs));
        self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));

        $s->sql->execute('DELETE FROM sis_admission_case_recovery_copies WHERE id = ?', [$copyKey['id']]);
        $s->sql->execute('DELETE FROM sis_admission_checklist_recovery_copies WHERE id = ?', [$preset->value]);
        $s->sql->update($caseTable, ['office' => 'Damaged'], $caseKey);
        $s->sql->update($presetTable, ['name' => 'Damaged'], $presetKey);
        foreach ([$caseArgs, $presetArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        self::assertSame([], $s->sql->rows($copies, $copyKey));
        self::assertSame([], $s->sql->rows($presetCopies, $presetKey));

        $s->sql->update($caseTable, ['version' => 70], $caseKey);
        $s->sql->update($presetTable, ['version' => 80], $presetKey);
        foreach ([$caseVersionArgs, $presetVersionArgs] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        self::assertSame([], $s->sql->rows($copies, $copyKey));
        self::assertSame([], $s->sql->rows($presetCopies, $presetKey));

        $s->sql->update($caseTable, $original, $caseKey);
        self::assertSame(1, $tester->execute($caseArgs));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame(1, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame($original, $s->sql->one($caseTable, $caseKey));
        $s->sql->update($caseTable, ['version' => $laterCase['version']], $caseKey);
        self::assertSame(1, $tester->execute($caseVersionArgs + ['--apply' => true]));
        self::assertSame('not_verified', json_decode($tester->getDisplay(), true)['status']);
        self::assertSame($original['encrypted_payload'], $s->sql->one($caseTable, $caseKey)['encrypted_payload']);

        $s->sql->update($caseTable, ['version' => 70, 'office' => 'Damaged'] + $laterCase, $caseKey);
        $s->sql->update($presetTable, ['version' => 80, 'name' => 'Damaged'], $presetKey);
        $s->sql->insert($copies, $originalCopy);
        $caseCombined = $caseVersionArgs + ['--rebuild-casework-copy' => true];
        $presetCombined = $presetVersionArgs + ['--rebuild-casework-copy' => true];
        self::assertSame(1, $tester->execute($caseCombined + ['--apply' => true]));
        self::assertSame($originalCopy, $s->sql->one($copies, $copyKey));
        $s->sql->update($copies, ['sealed_data' => 'damaged'], $copyKey);
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        if ($postgres) {
            $pdo->exec("CREATE FUNCTION refuse_casework_repair() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional casework update failure''; END'");
            $pdo->exec('CREATE TRIGGER refuse_casework_repair BEFORE UPDATE OF version ON sis_admission_cases
                FOR EACH ROW EXECUTE FUNCTION refuse_casework_repair()');
        } else {
            $pdo->exec("CREATE TRIGGER refuse_casework_repair BEFORE UPDATE OF version ON sis_admission_cases
                BEGIN SELECT RAISE(ABORT, 'fictional casework update failure'); END");
        }
        try {
            self::assertSame(1, $tester->execute($caseCombined + ['--apply' => true]));
            self::assertSame('damaged', $s->sql->one($copies, $copyKey)['sealed_data']);
            self::assertSame(70, (int) $s->sql->one($caseTable, $caseKey)['version']);
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER refuse_casework_repair ON sis_admission_cases');
                $pdo->exec('DROP FUNCTION refuse_casework_repair()');
            } else {
                $pdo->exec('DROP TRIGGER refuse_casework_repair');
            }
        }
        foreach ([$caseCombined, $presetCombined] as $args) {
            self::assertSame(3, $tester->execute($args));
            self::assertSame(0, $tester->execute($args + ['--apply' => true]));
            self::assertSame(['status' => 'applied'], json_decode($tester->getDisplay(), true));
            self::assertSame(0, $tester->execute($args));
            self::assertSame(['status' => 'ready'], json_decode($tester->getDisplay(), true));
        }
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
        self::assertSame($definition, $s->sql->one($presetTable, $presetKey));
        $s->sql->execute('DELETE FROM sis_admission_cases WHERE id = ?', [$laterCase['id']]);
        self::assertSame(0, $tester->execute($caseArgs + ['--apply' => true]));
        self::assertSame($laterCase, $s->sql->one($caseTable, $caseKey));
    }

    public function testLongAdmissionCaseworkRecoveryVerifiesAllSaveAudits(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionCaseworkFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\AdmissionCaseworkFixture(sis: $s);
        $s->transactions->run(static function () use ($fixture): void {
            for ($version = 0; $version < 1001; $version++) {
                $fixture->service->save($fixture->application, ['office' => 'Office ' . $version], $version, 'keep');
            }
        });
        $key = ['application_id' => $fixture->application->value];
        $row = $s->sql->one('sis_admission_cases', $key);
        self::assertSame(1001, (int) $row['version']);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlAdmissionCaseworkRecovery(
            $s->sql,
            new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository($s->sql, $fixture->campus->cipher),
            $mode,
            $s->transactions,
        );
        $audit = $s->sql->rows('sis_audit', [
            'subject_id' => $fixture->application->value,
            'action' => 'admissions.casework_updated',
        ], 1)[0];
        $s->sql->execute('DELETE FROM sis_admission_cases WHERE id = ?', [$row['id']]);
        $s->sql->execute('DELETE FROM sis_audit WHERE id = ?', [$audit['id']]);
        try {
            $repair->run($fixture->application, true);
            self::fail('A missing save audit was ignored in the long history.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_admission_cases', $key));
        }
        $s->sql->insert('sis_audit', $audit);
        $latest = $s->sql->fetch(
            'SELECT id, actor_id FROM sis_audit WHERE subject_id = ? AND action = ? ORDER BY recorded_at DESC, id DESC',
            [$fixture->application->value, 'admissions.casework_updated'],
            1,
        )[0];
        $latestKey = ['id' => $latest['id']];
        $s->sql->update('sis_audit', ['actor_id' => $s->user()->value], $latestKey);
        try {
            $repair->run($fixture->application, true);
            self::fail('A conflicting latest audit actor was ignored in the long history.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_admission_cases', $key));
        }
        $s->sql->update('sis_audit', ['actor_id' => $latest['actor_id']], $latestKey);
        self::assertSame('needs_reconciliation', $repair->run($fixture->application, false));
        self::assertSame([], $s->sql->rows('sis_admission_cases', $key));
        self::assertSame('applied', $repair->run($fixture->application, true));
        self::assertSame($row, $s->sql->one('sis_admission_cases', $key));
        self::assertSame('ready', $repair->run($fixture->application, false));
    }

    public function testFederalAidRecoveryPreservesVoidedReviewAndHistoricalIsirMatch(): void
    {
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\EligibilityFixture(fixture: $s);
        $case = new EntityId($f->save()['id']);
        $f->save($case, 1, [
            'kind' => 'void', 'owner_message' => 'Fictional mistaken review withdrawn.',
        ]);
        $f->decide('unmatched', 'remove');
        $isirKey = ['id' => $f->source->value];
        $caseKey = ['id' => $case->value];
        $isirRow = $s->sql->one('sis_isir_applications', $isirKey);
        $caseRow = $s->sql->one('sis_aid_eligibility', $caseKey);
        $people = $f->isirLedger->records->people($f->source);
        $view = $f->service->show($case);
        self::assertNull($isirRow['person_id']);
        self::assertCount(1, $people);
        self::assertTrue($view['summary']['voided']);
        $baseline = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_isir_person_links WHERE application_id = ?', [$f->source->value]);
        $s->sql->execute('DELETE FROM sis_isir_applications WHERE id = ?', [$f->source->value]);
        $s->sql->update('sis_aid_eligibility', ['status' => 'clear'], $caseKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $recovery = new \Infrastructure\Projection\SqlFederalAidRecovery(
            $s->sql, $history, $history, $f->ledger, $f->sources(), $f->isirLedger,
            $f->sap->sap->aid->g->roles, $mode, $s->transactions,
        );
        self::assertSame('maintenance_required', $recovery->run($f->source, true, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $recovery->run($f->source, true, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        self::assertSame('applied', $recovery->run($f->source, true, true, 500));
        self::assertSame('ready', $recovery->run($f->source, true, false, 500));
        self::assertSame($isirRow, $s->sql->one('sis_isir_applications', $isirKey));
        self::assertSame($people, $f->isirLedger->records->people($f->source));
        self::assertSame('needs_reconciliation', $recovery->run($case, false, false, 500));
        $source = $history->latest($f->ledger->stream($case));
        $receipt = $s->sql->one('sis_history_operations', ['id' => $source->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $recovery->run($case, false, true, 500);
            self::fail('Recovery accepted a missing original eligibility decision receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('clear', $s->sql->one('sis_aid_eligibility', $caseKey)['status']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $recovery->run($case, false, true, 500));
        self::assertSame('ready', $recovery->run($case, false, true, 500));
        self::assertSame($caseRow, $s->sql->one('sis_aid_eligibility', $caseKey));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($view, $f->service->show($case));
    }

    public function testInstitutionalAidRecoveryPreservesReturnedAwardAndOriginalFund(): void
    {
        require_once dirname(__DIR__) . '/Support/AidFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\AidFixture($s);
        $award = new EntityId($fixture->offer()['id']);
        $fixture->accept($award);
        $paid = $fixture->disbursement($award);
        $fixture->service->confirm($paid['review_token']);
        $returned = $fixture->service->reviewAction($award, 3, 'return', 'Fictional return of original aid.');
        $fixture->service->confirm($returned['review_token']);
        $update = $fixture->service->reviewFund($fixture->fund, 1, array_replace(
            $fixture->fundInput,
            ['name' => 'Fictional retired fund', 'active' => false],
        ), 'Fictional retirement of fund.');
        $fixture->service->confirm($update['review_token']);
        $fundKey = ['id' => $fixture->fund->value];
        $awardKey = ['id' => $award->value];
        $fundRow = $s->sql->one('sis_aid_funds', $fundKey);
        $awardRow = $s->sql->one('sis_aid_packages', $awardKey);
        $original = $fixture->service->show($award);
        $baseline = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_aid_funds WHERE id = ?', [$fixture->fund->value]);
        $s->sql->update('sis_aid_packages', ['status' => 'offered'], $awardKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlInstitutionalAidRecovery(
            $s->sql,
            $history,
            $history,
            $fixture->ledger,
            $fixture->g->roles,
            $s->registration,
            $s->ledgerControl(),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($award, true, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($award, true, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($fixture->fund, false, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $originalFund = $original['definition']['lines'][0]['fund_event_id'];
        $source = $history->recordedEvent(new EntityId($originalFund));
        $receipt = $s->sql->one('sis_history_operations', ['id' => $source->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($award, true, true, 500);
            self::fail('Award recovery accepted a missing original fund publication receipt.');
        } catch (CorruptHistoryException | HistoryVerificationFailedException) {
            self::assertSame('offered', $s->sql->one('sis_aid_packages', $awardKey)['status']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $accountOperation = \Domain\Aid\ValueObject\AidReceipt::forFund($award, $fixture->fund);
        $journal = $s->ledgerControl()->records->sourceJournal($fixture->account->value, $accountOperation->value);
        $journalKey = ['id' => $journal];
        $originalJournal = $s->sql->one('sis_journals', $journalKey);
        $s->sql->update('sis_journals', ['reference' => 'DAMAGED'], $journalKey);
        try {
            $repair->run($award, true, true, 500);
            self::fail('Award recovery accepted a damaged disbursement journal route.');
        } catch (CorruptHistoryException) {
            self::assertSame('offered', $s->sql->one('sis_aid_packages', $awardKey)['status']);
        }
        $s->sql->update('sis_journals', ['reference' => $originalJournal['reference']], $journalKey);
        self::assertSame('applied', $repair->run($award, true, true, 500));
        self::assertSame('applied', $repair->run($fixture->fund, false, true, 500));
        self::assertSame('ready', $repair->run($award, true, true, 500));
        self::assertSame('ready', $repair->run($fixture->fund, false, false, 500));
        self::assertSame($fundRow, $s->sql->one('sis_aid_funds', $fundKey));
        self::assertSame($awardRow, $s->sql->one('sis_aid_packages', $awardKey));
        self::assertSame($baseline, $this->fixture->facts());
        $restored = $fixture->service->show($award);
        self::assertSame($original, $restored);
        self::assertSame('returned', $restored['definition']['status']);
        self::assertSame(1, $restored['definition']['lines'][0]['fund_version']);
        self::assertFalse($fixture->service->fund($fixture->fund)['definition']['active']);
    }

    public function testAttendanceBudgetRecoveryPreservesPublicationAndWithdrawnEstimate(): void
    {
        require_once dirname(__DIR__) . '/Support/AttendanceBudgetFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\AttendanceBudgetFixture($s);
        $assignment = $f->assignment();
        $saved = $f->save(null, 0, $f->aid->account, $assignment);
        $estimate = new EntityId($saved['id']);
        $assignment['costs']['books'] += 1000;
        $assignment['adjustment_reference'] = 'FICTIONAL.ADJUSTMENT';
        $f->save($estimate, 1, $f->aid->account, $assignment);
        $assignment['active'] = false;
        $f->save($estimate, 2, $f->aid->account, $assignment);
        $revision = $f->input;
        $revision['costs']['tuition'] += 1000;
        $revision['active'] = false;
        $f->save($f->preset, 1, null, $revision);
        $table = 'sis_attendance_budgets';
        $presetKey = ['id' => $f->preset->value];
        $estimateKey = ['id' => $estimate->value];
        $presetRow = $s->sql->one($table, $presetKey);
        $estimateRow = $s->sql->one($table, $estimateKey);
        $estimateView = $f->service->show($estimate);
        $baseline = $this->fixture->facts();
        $s->sql->execute('DELETE FROM sis_attendance_budgets WHERE id = ?', [$f->preset->value]);
        $s->sql->update($table, ['active' => 1, 'name' => 'Damaged view'], $estimateKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $publication = $f->ledger->recorded($f->preset)['history'][0];
        $receipt = $s->sql->one('sis_history_operations', ['id' => $publication['operation_id']]);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlAttendanceBudgetRecovery(
            $s->sql,
            $history,
            $f->ledger,
            $f->needSources(),
            $f->aid->g->roles,
            $s->admissions,
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($estimate, true, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($estimate, true, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($f->preset, false, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($estimate, true, true, 500);
            self::fail('Estimate recovery accepted a missing receipt for the originally selected standard.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('Damaged view', $s->sql->one($table, $estimateKey)['name']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($estimate, true, true, 500));
        self::assertSame('applied', $repair->run($f->preset, false, true, 500));
        self::assertSame('ready', $repair->run($estimate, true, false, 500));
        self::assertSame('ready', $repair->run($f->preset, false, true, 500));
        self::assertSame($presetRow, $s->sql->one($table, $presetKey));
        self::assertSame($estimateRow, $s->sql->one($table, $estimateKey));
        self::assertSame($baseline, $this->fixture->facts());
        $restored = $f->service->show($estimate);
        self::assertSame($estimateView, $restored);
        self::assertFalse($restored['definition']['active']);
        self::assertSame(76000, $restored['total_minor']);
        self::assertSame(1, $restored['definition']['preset']['version']);
    }

    public function testLedgerIndexRecoveryRestoresClosedPeriodAndMissingMovement(): void
    {
        require_once dirname(__DIR__) . '/Support/SettlementFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\SettlementFixture($s);
        $review = $fixture->review();
        $fixture->service->confirm($review['review_token']);
        $ledger = $s->studentLedger();
        $overview = $ledger->overview('USD');
        $period = new EntityId($overview['periods'][0]['id']);
        $scan = $ledger->reconcile($period);
        self::assertTrue($scan['done']);
        $close = $ledger->reviewClosing($period, false, $scan['continuation'], 'Fictional verified period closure.');
        $ledger->confirm($close['review_token']);
        $bookKey = ['currency' => 'USD'];
        $periodKey = ['id' => $period->value];
        $book = $s->sql->one('sis_gl_books', $bookKey);
        $periodRow = $s->sql->one('sis_gl_periods', $periodKey);
        $baseline = $this->fixture->facts();
        $moves = $s->sql->fetch('SELECT * FROM sis_gl_movements WHERE period_id = ? ORDER BY ordinal', [$period->value]);
        self::assertGreaterThan(1, count($moves));
        $missing = $moves[0];
        $damaged = $moves[array_key_last($moves)];
        $s->sql->execute('DELETE FROM sis_gl_movements WHERE id = ?', [$missing['id']]);
        $s->sql->update('sis_gl_movements', ['ordinal' => 99], ['id' => $damaged['id']]);
        $s->sql->update('sis_gl_periods', ['position' => 1], $periodKey);
        $s->sql->update('sis_gl_books', ['position' => 1], $bookKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlLedgerIndexRecovery(
            $s->sql,
            $history,
            $history,
            $s->ledgerControl(),
            new \Domain\Payments\Service\StatementCertificationLedger($history),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run('period', $period->value, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run('book', 'USD', false, 500));
            self::assertSame('needs_reconciliation', $repair->run('period', $period->value, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Finance\ValueObject\LedgerPeriodId($period->value),
            'ledger_period',
        );
        $receipt = $s->sql->one('sis_history_operations', ['id' => $history->latest($stream)->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run('period', $period->value, true, 500);
            self::fail('Recovery accepted a closed period with a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows('sis_gl_movements', ['event_id' => $missing['event_id']]));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run('book', 'USD', true, 500));
        self::assertSame('applied', $repair->run('period', $period->value, true, 500));
        self::assertSame('ready', $repair->run('period', $period->value, true, 500));
        self::assertSame($book, $s->sql->one('sis_gl_books', $bookKey));
        self::assertSame($periodRow, $s->sql->one('sis_gl_periods', $periodKey));
        $restored = $s->sql->one('sis_gl_movements', ['event_id' => $missing['event_id']]);
        unset($missing['id'], $missing['source_key'], $restored['id'], $restored['source_key']);
        self::assertSame($missing, $restored);
        self::assertSame($damaged, $s->sql->one('sis_gl_movements', ['id' => $damaged['id']]));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertTrue($s->ledgerControl()->period($period->value)['definition']['closed']);
        self::assertTrue($ledger->reconcile($period)['done']);
    }

    public function testLedgerIndexRecoveryVerifiesCertificationAfterWorkingInventoryRemoval(): void
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        $s = $this->fixture->sis;
        $fixture = new \Tests\Support\StatementCertificationFixture(fixture: $s);
        $fixture->save();
        $fixture->save('reopen', 1);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $ledger = new \Domain\Payments\Service\StatementCertificationLedger($history);
        $working = $fixture->statement->store->load($fixture->working, $s->access->actor);
        $fixture->statement->service->remove($fixture->working, $working['version']);
        $snapshot = $ledger->load($fixture->id);
        $mode = $this->createStub(MaintenanceMode::class);
        $repair = new \Infrastructure\Projection\SqlLedgerIndexRecovery(
            $s->sql, $history, $history, $s->ledgerControl(), $ledger, $mode, $s->transactions,
        );
        self::assertSame('ready', $repair->run('certification', $fixture->id->value, false, 500));
        $stream = $ledger->stream($fixture->id);
        $operation = $history->latest($stream)->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $operation]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $repair->run('certification', $fixture->id->value, false, 500);
            self::fail('Verification accepted a certification without its latest receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame($snapshot, $ledger->load($fixture->id));
        self::assertSame('reopen', $snapshot['definition']['action']);
        self::assertSame('ready', $repair->run('certification', $fixture->id->value, false, 500));
    }

    public function testSettlementJournalRecoveryPreservesCorrectionAndReport(): void
    {
        require_once dirname(__DIR__) . '/Support/SettlementFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\SettlementFixture($s);
        $review = $f->review();
        $original = $f->service->confirm($review['review_token']);
        $settlement = new EntityId($original['id']);
        $correction = $f->service->reviewCorrection($settlement, 1, '2026-08-10', 'Fictional correction.');
        $corrected = $f->service->confirm($correction['review_token']);
        $journal = new EntityId($corrected['journal_id']);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $ledger = new \Domain\Payments\Service\SettlementLedger(
            new \Infrastructure\Persistence\Repository\SqlSettlementRepository($s->sql),
            $history,
        );
        $source = new \Infrastructure\Persistence\Repository\SqlGeneralLedgerSource($s->sql, $history);
        $fingerprint = $source->capture()['fingerprint'];
        $settlementKey = ['id' => $settlement->value];
        $journalKey = ['id' => $journal->value];
        $settlementRow = $s->sql->one('sis_processor_settlements', $settlementKey);
        $journalRow = $s->sql->one('sis_journals', $journalKey);
        $moves = $s->sql->fetch('SELECT * FROM sis_gl_movements ORDER BY id');
        $baseline = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlSettlementJournalRecovery(
            $s->sql, $history, $ledger, $s->ledgerControl()->records, $mode, $s->transactions,
        );

        $s->sql->update('sis_processor_settlements', ['state' => 'reconcile'], $settlementKey);
        $s->sql->update('sis_journals', ['posted_on' => '2026-09-10'], $journalKey);
        self::assertSame('maintenance_required', $repair->run($journal, false, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($settlement, true, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($journal, false, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $originalJournal = new \Domain\Finance\ValueObject\JournalId($original['journal_id']);
        $evidence = $history->latest(new \Domain\Shared\EventSourcing\StreamReference($originalJournal, 'journal'));
        $receipt = $s->sql->one('sis_history_operations', ['id' => $evidence->operation->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($settlement, true, true, 500);
            self::fail('Settlement recovery accepted a missing original journal receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame('reconcile', $s->sql->one('sis_processor_settlements', $settlementKey)['state']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($settlement, true, true, 500));
        self::assertSame('applied', $repair->run($journal, false, true, 500));
        self::assertSame('ready', $repair->run($settlement, true, true, 500));
        self::assertSame('ready', $repair->run($journal, false, false, 500));
        self::assertSame($settlementRow, $s->sql->one('sis_processor_settlements', $settlementKey));
        self::assertSame($journalRow, $s->sql->one('sis_journals', $journalKey));
        self::assertSame($moves, $s->sql->fetch('SELECT * FROM sis_gl_movements ORDER BY id'));
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($fingerprint, $source->capture()['fingerprint']);
        self::assertSame($original, $f->service->confirm($review['review_token']));
        self::assertSame($corrected, $f->service->confirm($correction['review_token']));
    }

    public function testSettlementJournalRecoveryRestoresMissingJournalDiscovery(): void
    {
        $s = $this->fixture->sis;
        $ledger = new \Domain\Finance\Service\LedgerService(
            $s->journalRepository(), $s->access, $s->transactions, $s->audit,
            $s->financialCommands(), $s->ledgerControl(),
        );
        $id = EntityId::generate();
        $debit = $ledger->addAccount('DEBIT', 'Fictional debit', 'USD');
        $credit = $ledger->addAccount('CREDIT', 'Fictional credit', 'USD');
        $ledger->post($id, 'FICTIONAL.MANUAL', new \DateTimeImmutable('2026-08-10'), [
            new \Domain\Finance\LedgerLine($debit, new Money(1000, 'USD')),
            new \Domain\Finance\LedgerLine($credit, new Money(-1000, 'USD')),
        ], 'Fictional manual journal.');
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlSettlementJournalRecovery(
            $s->sql,
            $history,
            new \Domain\Payments\Service\SettlementLedger(
                new \Infrastructure\Persistence\Repository\SqlSettlementRepository($s->sql),
                $history,
            ),
            $s->ledgerControl()->records,
            $mode,
            $s->transactions,
        );
        $source = new \Infrastructure\Persistence\Repository\SqlGeneralLedgerSource($s->sql, $history);
        $fingerprint = $source->capture()['fingerprint'];
        $key = ['id' => $id->value];
        $row = $s->sql->one('sis_journals', $key);
        $s->sql->execute('DELETE FROM sis_journals WHERE id = ?', [$id->value]);
        self::assertSame('needs_reconciliation', $repair->run($id, false, false, 500));
        self::assertSame('applied', $repair->run($id, false, true, 500));
        self::assertSame($row, $s->sql->one('sis_journals', $key));
        self::assertSame($fingerprint, $source->capture()['fingerprint']);
    }

    public function testSettlementJournalRecoveryPreservesReleasedAssociationAndReversal(): void
    {
        require_once dirname(__DIR__) . '/Support/JournalAssociationFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\JournalAssociationFixture(fixture: $s);
        $saved = $f->save();
        $settlement = new EntityId($saved['id']);
        $service = $f->f->service;
        $correction = $service->reviewCorrection($settlement, 1, '2026-08-10', 'Fictional release.');
        $service->confirm($correction['review_token']);
        $journal = new \Domain\Finance\ValueObject\JournalId($f->journal->value);
        $f->f->g->ledger->reverse($journal, 1, 'Fictional reversal after release.');
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $ledger = new \Domain\Payments\Service\SettlementLedger(
            new \Infrastructure\Persistence\Repository\SqlSettlementRepository($s->sql),
            $history,
        );
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $s->clock->now()));
        $repair = new \Infrastructure\Projection\SqlSettlementJournalRecovery(
            $s->sql, $history, $ledger, $s->ledgerControl()->records, $mode, $s->transactions,
        );
        $journalKey = ['id' => $f->journal->value];
        $settlementKey = ['id' => $settlement->value];
        $snapshot = $service->show($settlement);
        $journalRow = $s->sql->one('sis_journals', $journalKey);
        $baseline = $this->fixture->facts();
        $s->sql->update('sis_journals', ['reference' => 'DAMAGED'], $journalKey);
        $s->sql->execute('DELETE FROM sis_processor_settlements WHERE id = ?', [$settlement->value]);
        self::assertSame('applied', $repair->run($f->journal, false, true, 500));
        self::assertSame('applied', $repair->run($settlement, true, true, 500));
        self::assertSame($snapshot, $service->show($settlement));
        self::assertTrue($s->journalRepository()->get($journal)->isReversed());
        self::assertSame($journalRow, $s->sql->one('sis_journals', $journalKey));
        self::assertSame('correct', $s->sql->one('sis_processor_settlements', $settlementKey)['state']);
        self::assertSame($baseline, $this->fixture->facts());
    }

    public function testFinanceRecordRecoveryPreservesLatestVerifiedState(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
        $s = $this->fixture->sis;
        $g = new \Tests\Support\PaymentGatewayFixture(fixture: $s);
        [$account, $checkout] = $g->charged();
        $s->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        $s->fees()->savePolicy('transcript', 1, 3000, 'USD', false);
        $s->sql->update('users', ['email' => 'student@example.invalid'], ['user_id' => $s->access->actor->value]);
        $link = $s->payerLinks()->review($account, 0, 'regenerate');
        $s->payerLinks()->confirm($link['review_token']);
        $token = parse_url($s->payerLinks()->view($account)['url'], PHP_URL_FRAGMENT);
        $payer = $g->payers($checkout);
        $cookie = $payer->exchange($token);
        $payer->checkout($cookie, 1234, new \Domain\Payments\ValueObject\ReceiptChoice(
            false,
            true,
            'payer@example.invalid',
        ));
        self::assertSame(1, $g->campus->worker($g->gateway)->run()['done']);
        $transport = $this->createMock(\Domain\Communications\Service\MailTransport::class);
        $transport->expects(self::once())->method('send')->willThrowException(new \RuntimeException());
        $worker = new \Domain\Payments\Service\PaymentReceiptWorker(
            $s->paymentSharing()->records,
            $s->paymentReceipts(),
            $transport,
            $s->transactions,
            $s->clock,
        );
        self::assertSame(1, $worker->run()['review']);

        $policy = $s->sql->one('sis_service_fee_policies', ['purpose' => 'transcript']);
        $payment = $s->sql->rows('sis_portal_payments')[0];
        $receipt = $s->sql->rows('sis_payment_receipts')[0];
        self::assertSame('uncertain', $receipt['status']);
        $baseline = $this->fixture->facts();
        $work = $s->sql->rows('sis_payment_work');
        $copies = $s->financeRecoveryCopies();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $rows = [
            'policy' => ['sis_service_fee_policies', $policy],
            'payment' => ['sis_portal_payments', $payment],
            'receipt' => ['sis_payment_receipts', $receipt],
        ];
        $s->sql->execute('DELETE FROM sis_service_fee_policies WHERE id = ?', [$policy['id']]);
        $s->sql->execute('DELETE FROM sis_portal_payments WHERE id = ?', [$payment['id']]);
        $s->sql->update('sis_payment_receipts', ['status' => 'queued'], ['id' => $receipt['id']]);
        try {
            $s->fees()->policies();
            self::fail('A missing protected policy silently reverted to a free service.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_service_fee_policies'));
        }
        try {
            $worker->run();
            self::fail('The worker accepted a modified receipt status.');
        } catch (CorruptHistoryException) {
            self::assertSame('queued', $s->sql->one('sis_payment_receipts', ['id' => $receipt['id']])['status']);
        }

        self::assertSame('maintenance_required', $copies->recover('policy', new EntityId($policy['id']), true, $mode));
        self::assertSame('no_recovery_copy', $copies->recover('receipt', EntityId::generate(), false, $mode));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            foreach ($rows as $scope => [, $row]) {
                self::assertSame('needs_reconciliation', $copies->recover($scope, new EntityId($row['id']), false, $mode));
            }
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $copyHashes = static fn (): array => array_map(
            static fn (array $row): string => hash('sha256', $row['sealed_row']),
            $s->sql->fetch('SELECT sealed_row FROM sis_finance_recovery_copies ORDER BY id'),
        );
        $protected = $copyHashes();
        $policyId = new EntityId($policy['id']);
        $copyId = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion($policyId, 'finance-recovery:policy');
        $copy = $s->sql->one('sis_finance_recovery_copies', ['id' => $copyId->value]);
        $paymentCopy = \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            new EntityId($payment['id']),
            'finance-recovery:payment',
        );
        $foreign = $s->sql->one('sis_finance_recovery_copies', ['id' => $paymentCopy->value]);
        $s->sql->update('sis_finance_recovery_copies', ['sealed_row' => $foreign['sealed_row']], ['id' => $copyId->value]);
        try {
            $copies->recover('policy', $policyId, true, $mode);
            self::fail('Recovery accepted an encrypted copy belonging to a different record.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_service_fee_policies'));
        }
        $s->sql->update('sis_finance_recovery_copies', ['sealed_row' => $copy['sealed_row']], ['id' => $copyId->value]);
        foreach ($rows as $scope => [$table, $row]) {
            $id = new EntityId($row['id']);
            self::assertSame('applied', $copies->recover($scope, $id, true, $mode));
            self::assertSame('ready', $copies->recover($scope, $id, true, $mode));
            self::assertSame($row, $s->sql->one($table, ['id' => $id->value]));
        }
        self::assertSame($protected, $copyHashes());
        self::assertSame($baseline, $this->fixture->facts());
        self::assertSame($work, $s->sql->rows('sis_payment_work'));
        self::assertSame(3000, $s->fees()->policies()['transcript']['minor']);
        self::assertSame('paid', $payer->state($cookie)['payment']['state']);
        self::assertSame(0, $worker->run()['examined']);
    }

    public function testFeePaymentRecoveryPreservesAppliedFeeAndPaidCheckout(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentGatewayFixture.php';
        $s = $this->fixture->sis;
        $g = new \Tests\Support\PaymentGatewayFixture(fixture: $s);
        [$account, $checkout] = $g->charged();
        $s->sql->update('users', ['email' => 'student@example.invalid'], ['user_id' => $s->access->actor->value]);
        $r = $s->payerLinks()->review($account, 0, 'regenerate');
        $s->payerLinks()->confirm($r['review_token']);
        $token = parse_url($s->payerLinks()->view($account)['url'], PHP_URL_FRAGMENT);
        $payer = $g->payers($checkout);
        $cookie = $payer->exchange($token);
        $payer->checkout($cookie, 3456, new \Domain\Payments\ValueObject\ReceiptChoice());
        $r = $s->payerLinks()->review($account, 1, 'regenerate');
        $s->payerLinks()->confirm($r['review_token']);
        self::assertSame(1, $g->campus->worker($g->gateway)->run()['done']);
        $payment = $s->sql->rows('sis_portal_payments')[0];
        $paymentKey = ['id' => $payment['id']];
        $checkoutId = new EntityId($payment['id']);
        $checkoutRow = $s->sql->one('sis_payment_checkouts', $paymentKey);

        $student = $s->sql->one('sis_student_accounts', ['id' => $account->value])['student_id'];
        $person = new EntityId($s->sql->one('sis_students', ['id' => $student])['person_id']);
        $fees = $s->fees();
        $fees->savePolicy('transcript', 0, 2500, 'USD', true);
        $assessment = $fees->prepare($person, 'transcript', ['student_id' => $student], 'staff');
        $fee = new EntityId($assessment['fee_id']);
        $review = $fees->review(
            $fee,
            'payment',
            ['minor' => 2500, 'method' => 'cash', 'reference' => 'Fictional receipt'],
            'Fictional cash received.',
        );
        $fees->confirm(
            $fee,
            new EntityId($review['operation_id']),
            $review['action'],
            $review['details'],
            $review['reason'],
            $review['revision'],
            $review['review_token'],
        );
        $g->campus->service->requestTranscript($fee, new EntityId($student), 'pickup', '');
        $feeKey = ['id' => $fee->value];
        $feeRow = $s->sql->one('sis_service_fees', $feeKey);

        $retained = $this->fixture->facts();
        $links = $s->sql->rows('sis_payer_links');
        $delivery = $s->sql->rows('sis_payment_receipts');
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $stream = \Domain\ServiceFee\Service\ServiceFeeLedger::stream($fee);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $history->latest($stream)->operation->value]);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlFeePaymentRecovery(
            $s->sql,
            $history,
            $s->paymentSharing(),
            $s->ledgerControl()->records,
            $mode,
            $s->transactions,
        );

        $s->sql->update('sis_service_fees', ['applied_to' => null], $feeKey);
        $s->sql->execute('DELETE FROM sis_payment_checkouts WHERE id = ?', [$checkoutId->value]);
        self::assertSame('maintenance_required', $repair->run($fee, false, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($fee, false, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($checkoutId, true, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($fee, false, true, 500);
            self::fail('A fee view was restored with a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertNull($s->sql->one('sis_service_fees', $feeKey)['applied_to']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $s->sql->update('sis_portal_payments', ['context_event_id' => EntityId::generate()->value], $paymentKey);
        try {
            $repair->run($checkoutId, true, true, 500);
            self::fail('A checkout was restored for a mismatched retained payment.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_payment_checkouts', $paymentKey));
        }
        $s->sql->update('sis_portal_payments', ['context_event_id' => $payment['context_event_id']], $paymentKey);
        self::assertSame('applied', $repair->run($fee, false, true, 500));
        self::assertSame('applied', $repair->run($checkoutId, true, true, 500));
        self::assertSame('ready', $repair->run($fee, false, true, 500));
        self::assertSame('ready', $repair->run($checkoutId, true, false, 500));
        self::assertSame($feeRow, $s->sql->one('sis_service_fees', $feeKey));
        self::assertSame($checkoutRow, $s->sql->one('sis_payment_checkouts', $paymentKey));
        self::assertSame($fee->value, $fees->show($fee, 'staff')['applied_to']);
        self::assertSame('paid', $payer->state($cookie)['payment']['state']);
        self::assertSame($retained, $this->fixture->facts());
        self::assertSame($payment, $s->sql->one('sis_portal_payments', $paymentKey));
        self::assertSame($links, $s->sql->rows('sis_payer_links'));
        self::assertSame($delivery, $s->sql->rows('sis_payment_receipts'));
    }

    public function testPaymentPlanProjectionRecoveryPreservesAcceptanceAndLaterCancellation(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        $s = $this->fixture->sis;
        $f = \Tests\Support\PaymentPlanRecoverySetup::prepare($s);
        $bill = $f['bill'];
        $service = $s->paymentPlans();
        $owner = $service->show($bill, 'owner');
        $request = new EntityId($owner['request_operation_id']);
        $service->submitRequest($bill, $request, 0, 3, '2026-08-31', 'Fictional installment request.');
        $quote = $service->quote($bill, 'default', null);
        $review = $service->reviewPlan(
            $bill, 0, 'default', null, $quote['definition']['installments'], 'Fictional acceptance.', $request,
        );
        $accepted = $service->confirm($review['review_token']);
        $account = new EntityId($service->show($bill)['account_id']);
        $scope = ['id' => $account->value];
        $planTable = 'sis_account_payment_plans';
        $requestTable = 'sis_payment_plan_requests';
        $active = $s->sql->one($planTable, $scope);
        $cancellation = $service->reviewCancel($bill, 1, 'Fictional cancellation.');
        $saved = $service->confirm($cancellation['review_token']);
        $expected = $s->sql->one($planTable, $scope);
        $expectedRequest = $s->sql->one($requestTable, $scope);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (&$window, &$expire, &$calls): MaintenanceState {
            return $expire && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlPaymentPlanRecovery(
            $s->sql, $history, $s->tuitionLedger(), $mode, $s->transactions,
        );

        self::assertSame('ready', $repair->run($account, false, 500));
        $s->sql->update($planTable, array_diff_key($active, ['id' => true]), $scope);
        $s->sql->execute('DELETE FROM sis_payment_plan_requests WHERE id = ?', [$account->value]);
        self::assertSame('maintenance_required', $repair->run($account, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($account, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame($active, $s->sql->one($planTable, $scope));
        self::assertSame([], $s->sql->rows($requestTable, $scope));
        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $request->value]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($account, true, 500);
            self::fail('Payment plan recovery accepted a missing original request receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($requestTable, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $expire = true;
        try {
            $repair->run($account, true, 500);
            self::fail('Payment plan recovery committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame($active, $s->sql->one($planTable, $scope));
            self::assertSame([], $s->sql->rows($requestTable, $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($account, true, 500));
        self::assertSame('ready', $repair->run($account, false, 500));
        self::assertSame($expected, $s->sql->one($planTable, $scope));
        self::assertSame($expectedRequest, $s->sql->one($requestTable, $scope));
        self::assertSame($before, $this->fixture->facts());
        self::assertSame('cancelled', $service->show($bill, 'owner')['plan']['status']);
        self::assertSame('accepted', $service->show($bill, 'owner')['request']['status']);
        self::assertSame($accepted, $service->confirm($review['review_token']));
        self::assertSame($saved, $service->confirm($cancellation['review_token']));
    }

    public function testPaymentPlanPublicationRecoveryPreservesDefaultAndClear(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        $s = $this->fixture->sis;
        $f = \Tests\Support\PaymentPlanRecoverySetup::prepare($s);
        $service = $s->paymentPlans();
        $template = $f['template'];
        $schedule = $f['schedule'];
        $definition = $f['definition'];
        $definition['name'] = 'Fictional revised installments';
        $definition['periods'][0]['due_day'] = 20;
        $review = $service->reviewTemplate($template, 1, $definition, 'Fictional revision.');
        $service->confirm($review['review_token']);
        $templates = 'sis_payment_plan_templates';
        $assignments = 'sis_payment_plan_assignments';
        $templateKey = ['id' => $template->value];
        $assignmentKey = ['schedule_id' => $schedule->value];
        $templateRow = $s->sql->one($templates, $templateKey);
        $assignmentRow = $s->sql->one($assignments, $assignmentKey);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $stream = \Domain\Tuition\Service\PaymentPlanLedger::stream('templates', $template);
        $receipt = $s->sql->one('sis_history_operations', ['id' => $history->latest($stream)->operation->value]);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new \Infrastructure\Projection\SqlPaymentPlanPublicationRecovery(
            $s->sql,
            $history,
            $s->tuitionLedger(),
            $mode,
            $s->transactions,
            $s->ledgerControl()->records,
        );

        $s->sql->execute('DELETE FROM sis_payment_plan_templates WHERE id = ?', [$template->value]);
        $s->sql->update($assignments, ['source_hash' => str_repeat('0', 64)], $assignmentKey);
        self::assertSame('maintenance_required', $repair->run($schedule, true, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($template, false, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($schedule, true, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }

        $window = MaintenanceState::down(300, $s->clock->now());
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($schedule, true, true, 500);
            self::fail('A default assignment was restored with a missing template receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame(str_repeat('0', 64), $s->sql->one($assignments, $assignmentKey)['source_hash']);
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($schedule, true, true, 500));
        self::assertSame('applied', $repair->run($template, false, true, 500));
        self::assertSame('ready', $repair->run($schedule, true, true, 500));
        self::assertSame('ready', $repair->run($template, false, false, 500));
        self::assertSame($templateRow, $s->sql->one($templates, $templateKey));
        self::assertSame($assignmentRow, $s->sql->one($assignments, $assignmentKey));
        self::assertSame($before, $this->fixture->facts());
        self::assertEquals($definition, $service->template($template)['definition']);
        self::assertSame($template->value, $service->assignment($schedule)['record']['definition']['template_id']);
        self::assertCount(2, $service->quote($f['bill'], 'default', null)['definition']['installments']);

        $clear = $service->reviewAssignment($schedule, null, 1, 'Fictional removal.');
        $service->confirm($clear['review_token']);
        $cleared = $s->sql->one($assignments, $assignmentKey);
        $s->sql->execute('DELETE FROM sis_payment_plan_assignments WHERE schedule_id = ?', [$schedule->value]);
        self::assertSame('applied', $repair->run($schedule, true, true, 500));
        self::assertSame($cleared, $s->sql->one($assignments, $assignmentKey));
        self::assertNull($service->assignment($schedule)['record']['definition']['template_id']);
    }

    public function testSapPolicyScheduleRecoveryPreservesTheSelectedPolicyVersion(): void
    {
        require_once dirname(__DIR__) . '/Support/SapPolicyFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\SapPolicyFixture($s);
        $policy = $f->sap->policy;
        $schedule = $f->schedule;
        $table = 'sis_sap_assessments';
        $policyKey = ['id' => $policy->value];
        $scheduleKey = ['id' => $schedule->value];
        $matches = $f->match();
        $f->sap->input['minimum_gpa_milli'] = 1750;
        $f->sap->save($policy, 2, null, $f->sap->input);
        $before = $this->fixture->facts();
        $expectedPolicy = $s->sql->one($table, $policyKey);
        $expectedSchedule = $s->sql->one($table, $scheduleKey);
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlSapRecovery(
            $s->sql,
            $history,
            $f->sap->ledger,
            new \Domain\Aid\Service\SapOutcomeLedger(
                new \Infrastructure\Persistence\Repository\SqlSapOutcomeRepository($s->sql),
                $history,
            ),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($policy, false, false, 500));
        self::assertSame('ready', $repair->run($schedule, false, false, 500));
        $s->sql->execute('DELETE FROM sis_sap_assessments WHERE id = ?', [$policy->value]);
        $s->sql->update($table, ['active' => 0, 'version' => 99], $scheduleKey);
        $damaged = $s->sql->one($table, $scheduleKey);
        self::assertSame('maintenance_required', $repair->run($schedule, false, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($policy, false, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($schedule, false, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame($damaged, $s->sql->one($table, $scheduleKey));
        $window = MaintenanceState::down(300, $s->clock->now());
        $events = $history->page(\Domain\Aid\Service\SapAssessmentLedger::stream($policy))->events;
        $op = $events[1]->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $op]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$op]);
        try {
            $repair->run($schedule, false, true, 500);
            self::fail('Schedule repair accepted a missing selected policy receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one($table, $scheduleKey));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        self::assertSame('applied', $repair->run($schedule, false, true, 500));
        self::assertSame('applied', $repair->run($policy, false, true, 500));
        self::assertSame('ready', $repair->run($schedule, false, false, 500));
        self::assertSame('ready', $repair->run($policy, false, false, 500));
        self::assertSame($expectedPolicy, $s->sql->one($table, $policyKey));
        self::assertSame($expectedSchedule, $s->sql->one($table, $scheduleKey));
        self::assertSame($before, $this->fixture->facts());
        $match = $f->match();
        self::assertSame(2, $match['policy']['version']);
        self::assertSame($matches['policy'], $match['policy']);
        $accepted = $f->sap->save(null, 0, $f->sap->aid->student, $f->assessment());
        self::assertSame(1, $accepted['version']);
    }

    public function testSapRecoveryRestoresAssessmentAndDeliveredOutcome(): void
    {
        require_once dirname(__DIR__) . '/Support/SapAssessmentFixture.php';
        require_once dirname(__DIR__) . '/Support/SapOutcomeFixture.php';
        $s = $this->fixture->sis;
        $f = new \Tests\Support\SapOutcomeFixture(new \Tests\Support\SapAssessmentFixture(fixture: $s));
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        $notice = $f->service->show($id)['summary']['notice_id'];
        $f->save($id, 1, ['kind' => 'delivery', 'notice_id' => $notice,
            'channel' => 'email', 'matches_notice' => true, 'reference' => 'FICTIONAL.DELIVERY',
            'occurred_on' => '2026-12-21']);
        $assessment = $f->assessment;
        $assessmentKey = ['id' => $assessment->value];
        $outcomeKey = ['id' => $id->value];
        $expectedAssessment = $s->sql->one('sis_sap_assessments', $assessmentKey);
        $expectedOutcome = $s->sql->one('sis_sap_outcomes', $outcomeKey);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (&$window, &$expire, &$calls): MaintenanceState {
            return $expire && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $repair = new \Infrastructure\Projection\SqlSapRecovery(
            $s->sql, $history, $f->sap->ledger, $f->ledger, $mode, $s->transactions,
        );
        self::assertSame('ready', $repair->run($assessment, false, false, 500));
        self::assertSame('ready', $repair->run($id, true, false, 500));
        $s->sql->execute('DELETE FROM sis_sap_assessments WHERE id = ?', [$assessment->value]);
        $s->sql->update('sis_sap_outcomes', ['notice_pending' => 1, 'source_hash' => str_repeat('0', 64)], $outcomeKey);
        $damaged = $s->sql->one('sis_sap_outcomes', $outcomeKey);
        self::assertSame('maintenance_required', $repair->run($id, true, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($assessment, false, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($id, true, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame($damaged, $s->sql->one('sis_sap_outcomes', $outcomeKey));
        $window = MaintenanceState::down(300, $s->clock->now());

        $stream = \Domain\Aid\Service\SapAssessmentLedger::stream($assessment);
        $operation = $history->page($stream)->events[0]->operation->value;
        $receipt = $s->sql->one('sis_history_operations', ['id' => $operation]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$operation]);
        try {
            $repair->run($id, true, true, 500);
            self::fail('Outcome repair accepted missing source assessment evidence.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->one('sis_sap_outcomes', $outcomeKey));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $expire = true;
        try {
            $repair->run($assessment, false, true, 500);
            self::fail('Assessment recovery committed outside maintenance.');
        } catch (ConcurrentModificationException) {
            self::assertSame([], $s->sql->rows('sis_sap_assessments', $assessmentKey));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($assessment, false, true, 500));
        self::assertSame('applied', $repair->run($id, true, true, 500));
        self::assertSame('ready', $repair->run($assessment, false, false, 500));
        self::assertSame('ready', $repair->run($id, true, false, 500));
        self::assertSame($expectedAssessment, $s->sql->one('sis_sap_assessments', $assessmentKey));
        self::assertSame($expectedOutcome, $s->sql->one('sis_sap_outcomes', $outcomeKey));
        self::assertSame($before, $this->fixture->facts());
        self::assertFalse($f->service->show($id)['summary']['notice_pending']);
        $f->sap->aid->asOwner();
        $f->save($id, 2, ['kind' => 'acknowledgment', 'notice_id' => $notice], 'owner');
        self::assertTrue($f->service->show($id, 'owner')['summary']['acknowledged']);
    }

    public static function prerequisitePermissionRecoveryScopes(): array
    {
        return ['missing approval' => [false], 'damaged revocation' => [true]];
    }

    #[DataProvider('prerequisitePermissionRecoveryScopes')]
    public function testPrerequisitePermissionRecoveryPreservesTheAcceptedDecision(bool $revoked): void
    {
        $s = $this->fixture->sis;
        $student = $s->student()->id;
        $pursuit = $s->workPursuits()->activePursuit($student);
        $required = $s->section();
        $section = $s->section(20, 1250);
        $s->registration->addPrerequisite($section->courseId, $required->courseId);
        $this->fixture->publishOffering($section);
        $service = $s->prerequisitePermissions();
        $review = static fn (?string $expires): array => $service->review(
            $student,
            $pursuit,
            $section->id,
            $expires,
            $service->view($student, $pursuit, $section->id)['revision'],
            'Fictional prerequisite decision.',
        );
        $confirm = static fn (array $r): array => $service->commit(
            $student,
            $pursuit,
            $section->id,
            new EntityId($r['stream_id']),
            new EntityId($r['operation_id']),
            $r['approval'],
            $r['revision'],
            $r['reason'],
            $r['review_token'],
        );
        $original = $review('2026-08-20T17:00:00-04:00');
        $originalReceipt = $confirm($original);
        $permission = new EntityId($original['stream_id']);
        $table = 'sis_prerequisite_permissions';
        $scope = ['id' => $permission->value];
        $approved = $s->sql->one($table, $scope);
        $enrollment = null;
        if ($revoked) {
            $enrollment = $s->service->register($student, $section->id, true);
            $confirm($review(null));
        }
        $expected = $s->sql->one($table, $scope);
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (&$window, &$expire, &$calls): MaintenanceState {
            return $expire && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlPrerequisitePermissionRecovery(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($permission, false, 500));
        $s->sql->execute('DELETE FROM sis_prerequisite_permissions WHERE id = ?', [$permission->value]);
        if ($revoked) {
            $s->sql->insert($table, $approved);
        }
        $damaged = $s->sql->rows($table, $scope);
        self::assertSame('maintenance_required', $repair->run($permission, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($permission, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame($damaged, $s->sql->rows($table, $scope));
        $window = MaintenanceState::down(300, $s->clock->now());

        if (!$revoked) {
            $other = EntityId::generate();
            $s->sql->insert($table, array_replace($approved, ['id' => $other->value]));
            try {
                $repair->run($permission, true, 500);
                self::fail('Permission recovery took over a competing scope.');
            } catch (CorruptHistoryException) {
                self::assertSame([], $s->sql->rows($table, $scope));
            }
            $s->sql->execute('DELETE FROM sis_prerequisite_permissions WHERE id = ?', [$other->value]);
        }
        $receipt = $s->sql->one('sis_history_operations', ['id' => $original['operation_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($permission, true, 500);
            self::fail('Permission recovery accepted a missing original receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($damaged, $s->sql->rows($table, $scope));
        }
        $s->sql->insert('sis_history_operations', $receipt);

        $expire = true;
        try {
            $repair->run($permission, true, 500);
            self::fail('Permission recovery committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame($damaged, $s->sql->rows($table, $scope));
        }
        $expire = false;
        self::assertSame('applied', $repair->run($permission, true, 500));
        self::assertSame('ready', $repair->run($permission, true, 500));
        $after = $s->sql->one($table, $scope);
        self::assertSame($expected['position'], $after['position']);
        self::assertSame($expected['operation_id'], $after['operation_id']);
        self::assertSame($expected['approval'], $after['approval']);
        self::assertSame($originalReceipt, $confirm($original));
        self::assertSame($before, $this->fixture->facts());
        if ($revoked) {
            self::assertSame($enrollment->id->value, $s->service->register($student, $section->id, true)->id->value);
        } else {
            $s->service->register($student, $section->id, true);
            self::assertSame(1, $s->registration->sectionCount($section->id));
        }
    }

    public function testDropPolicyRecoveryRestoresTermAndSectionPublicationsWithInheritance(): void
    {
        $s = $this->fixture->sis;
        $s->gradeScale([['code' => 'W', 'min_score_milli' => null, 'max_score_milli' => null,
            'points_milli' => 0, 'passes' => false, 'counts_gpa' => false]]);
        $section = $s->section(20, 1250);
        $student = $s->student()->id;
        $s->service->register($student, $section->id, true);
        $windows = new \Domain\Registration\ValueObject\DropWindows([['through' => null, 'grade_code' => 'W']]);
        $initialTerm = $s->publishDropPolicy($s->term, -1, $windows);
        $override = $s->dropPolicies->review(
            $s->term,
            -1,
            $windows,
            'Fictional section override.',
            $section->id,
            '2026-08-09',
        );
        $original = $s->dropPolicies->commit($s->term, $override['review_token'], $section->id);
        $inherit = $s->dropPolicies->review(
            $s->term,
            0,
            $windows,
            'Fictional return to term policy.',
            $section->id,
            inherit: true,
        );
        $s->dropPolicies->commit($s->term, $inherit['review_token'], $section->id);
        $s->sql->update('sis_terms', ['add_drop_ends_on' => '2026-08-19'], ['id' => $s->term->value]);
        $latest = $s->publishDropPolicy($s->term, 0, $windows);
        $termTable = 'sis_term_drop_policies';
        $sectionTable = 'sis_section_drop_policies';
        $termKey = ['term_id' => $s->term->value];
        $sectionKey = ['section_id' => $section->id->value];
        $before = $this->fixture->facts();
        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $expire = false;
        $calls = 0;
        $mode->method('status')->willReturnCallback(static function () use (&$window, &$expire, &$calls): MaintenanceState {
            return $expire && ++$calls > 1 ? MaintenanceState::up() : $window;
        });
        $repair = new \Infrastructure\Projection\SqlDropPolicyRecovery(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $mode,
            $s->transactions,
        );
        self::assertSame('ready', $repair->run($s->term, false, false, 500));
        self::assertSame('ready', $repair->run($section->id, true, false, 500));
        $s->sql->update($termTable, ['publication_id' => $initialTerm['publication_id'], 'windows' => '{'], $termKey);
        $s->sql->execute('DELETE FROM sis_section_drop_policies WHERE section_id = ?', [$section->id->value]);
        self::assertSame('maintenance_required', $repair->run($s->term, false, true, 500));
        $pdo = $s->connection->pdo;
        $pg = $s->sql->driver() === 'pgsql';
        $pdo->exec($pg ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON');
        try {
            self::assertSame('needs_reconciliation', $repair->run($s->term, false, false, 500));
            self::assertSame('needs_reconciliation', $repair->run($section->id, true, false, 500));
        } finally {
            $pdo->exec($pg ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF');
        }
        self::assertSame('{', $s->sql->one($termTable, $termKey)['windows']);
        self::assertSame([], $s->sql->rows($sectionTable, $sectionKey));

        $window = MaintenanceState::down(300, $s->clock->now());
        $receipt = $s->sql->one('sis_history_operations', ['id' => $original['publication_id']]);
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$receipt['id']]);
        try {
            $repair->run($section->id, true, true, 500);
            self::fail('Drop policy recovery accepted a missing earlier policy receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame([], $s->sql->rows($sectionTable, $sectionKey));
        }
        $s->sql->insert('sis_history_operations', $receipt);
        $expire = true;
        try {
            $repair->run($s->term, false, true, 500);
            self::fail('Drop policy recovery committed after maintenance ended.');
        } catch (ConcurrentModificationException) {
            self::assertSame('{', $s->sql->one($termTable, $termKey)['windows']);
        }
        $expire = false;
        self::assertSame('applied', $repair->run($s->term, false, true, 500));
        self::assertSame('applied', $repair->run($section->id, true, true, 500));
        self::assertSame('ready', $repair->run($s->term, false, false, 500));
        self::assertSame('ready', $repair->run($section->id, true, false, 500));
        $outcome = $s->dropPolicies->outcome($s->term, '2026-08-18', section: $section->id);
        self::assertTrue($outcome['delete_records']);
        self::assertSame($latest['publication_id'], $outcome['policy_reference']['publication_id']);
        self::assertTrue($s->dropPolicies->show($s->term, $section->id)['uses_term_policy']);
        self::assertSame($original, $s->dropPolicies->commit($s->term, $override['review_token'], $section->id));
        self::assertSame($before, $this->fixture->facts());
    }

    public function testCoupledProjectionRepairRestoresBilledRegistrationAndPreservesEarlyDrop(): void
    {
        $f = $this->fixture;
        $s = $f->sis;
        $student = $s->student();
        $section = $s->section(2, 1250);
        $command = $this->registration($section->id, $student->id);
        $receipt = $this->confirmRegistration($command);
        $enrollment = $s->registration->enrollment($student->id, $section->id)->id;
        $credit = $s->sql->one('sis_academic_credit_streams', ['enrollment_id' => $enrollment->value])['id'];
        $account = $this->account($student->id);

        $mode = $this->createStub(MaintenanceMode::class);
        $window = MaintenanceState::up();
        $mode->method('status')->willReturnCallback(static function () use (&$window): MaintenanceState {
            return $window;
        });
        $repair = new SqlRegistrationRecovery(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $s->registration,
            new SqlEnrollmentHistoryRepository($s->sql),
            $s->enrollmentLedger(),
            new SqlAcademicCreditRepository($s->sql),
            $s->academicCredits(),
            $mode,
            $s->transactions,
        );
        self::assertSame('maintenance_required', $repair->run($enrollment, true, 500));
        self::assertSame('ready', $repair->run($enrollment, false, 500));
        $accepted = $f->facts();

        $s->transactions->run(static function () use ($s, $credit, $enrollment, $account): void {
            $targets = [
                'sis_credit_course_versions' => $credit,
                'sis_credit_posting_terms' => $credit,
                'sis_academic_credits' => $credit,
                'sis_enrollments' => $enrollment->value,
                'sis_account_balances' => (string) $account,
            ];
            foreach ($targets as $table => $id) {
                $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE id = ?', [$id]);
            }
        });
        $s->sql->execute('DELETE FROM sis_account_entry_heads WHERE id = ?', [(string) $account]);
        $s->sql->execute('DELETE FROM sis_account_entries WHERE account_id = ?', [(string) $account]);
        $damage = $f->facts();
        $pdo = $s->connection->pdo;
        $postgres = $s->sql->driver() === 'pgsql';
        $readOnly = $postgres ? 'SET default_transaction_read_only = on' : 'PRAGMA query_only = ON';
        $readWrite = $postgres ? 'SET default_transaction_read_only = off' : 'PRAGMA query_only = OFF';
        $pdo->exec($readOnly);
        try {
            self::assertSame('needs_reconciliation', $repair->run($enrollment, false, 500));
        } finally {
            $pdo->exec($readWrite);
        }
        self::assertSame($damage, $f->facts());

        $window = MaintenanceState::down(300, $s->clock->now());
        $headKey = ['stream_type' => 'academic_credit', 'aggregate_id' => $credit];
        $anchor = $s->sql->one('sis_history_streams', $headKey);
        $s->sql->update('sis_history_streams', ['sealed_anchor' => 'Fictional damaged academic source'], $headKey);
        try {
            $repair->run($enrollment, true, 500);
            self::fail('Coupled repair accepted a damaged academic stream.');
        } catch (CorruptHistoryException) {
            self::assertSame([], $s->sql->rows('sis_enrollments', ['id' => $enrollment->value]));
        }
        $s->sql->update('sis_history_streams', ['sealed_anchor' => $anchor['sealed_anchor']], $headKey);

        $billing = $s->sql->one('sis_history_streams', [
            'stream_type' => 'student_account', 'aggregate_id' => (string) $account,
        ]);
        $billingReceipt = $s->sql->rows('sis_history_operations', ['stream_id' => $billing['id']], 1)[0];
        $s->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$billingReceipt['id']]);
        $missingReceipt = $f->facts();
        try {
            $repair->run($enrollment, true, 500);
            self::fail('Coupled repair accepted a missing original billing receipt.');
        } catch (HistoryVerificationFailedException $failure) {
            self::assertSame(HistoryVerificationStage::OperationReceipt, $failure->stage);
            self::assertSame($missingReceipt, $f->facts());
        }
        $s->sql->insert('sis_history_operations', $billingReceipt);

        // Fail the last of the three main rows after registration and credit have been staged.
        if ($postgres) {
            $pdo->exec("CREATE FUNCTION reject_fixture_balance() RETURNS trigger LANGUAGE plpgsql AS
                'BEGIN RAISE EXCEPTION ''fictional repair refusal''; END'");
            $pdo->exec('CREATE TRIGGER reject_fixture_balance BEFORE INSERT ON sis_account_balances
                FOR EACH ROW EXECUTE FUNCTION reject_fixture_balance()');
        } else {
            $pdo->exec("CREATE TRIGGER reject_fixture_balance BEFORE INSERT ON sis_account_balances
                BEGIN SELECT RAISE(ABORT, 'fictional repair refusal'); END");
        }
        try {
            try {
                $repair->run($enrollment, true, 500);
                self::fail('Coupled repair accepted a failed balance insert.');
            } catch (PDOException) {
                self::assertSame($damage, $f->facts());
            }
        } finally {
            if ($postgres) {
                $pdo->exec('DROP TRIGGER reject_fixture_balance ON sis_account_balances');
                $pdo->exec('DROP FUNCTION reject_fixture_balance()');
            } else {
                $pdo->exec('DROP TRIGGER reject_fixture_balance');
            }
        }
        self::assertSame('applied', $repair->run($enrollment, true, 500));
        self::assertSame($accepted, $f->facts());
        self::assertSame('ready', $repair->run($enrollment, true, 500));
        self::assertSame($receipt, $this->confirmRegistration($command));
        self::assertSame($accepted, $f->facts());

        $drop = ['student' => $student->id->value, 'section' => $section->id->value,
            'review' => $s->drops->review($student->id, $section->id)];
        $dropReceipt = $this->confirmDrop($drop);
        $dropped = $f->facts();
        $s->sql->execute('DELETE FROM sis_account_balances WHERE id = ?', [(string) $account]);
        self::assertSame('applied', $repair->run($enrollment, true, 500));
        self::assertSame($dropped, $f->facts());
        self::assertNull($s->registration->enrollment($student->id, $section->id));
        self::assertSame(0, $s->accounts->get($account)->balance()->minor);
        self::assertSame($dropReceipt, $this->confirmDrop($drop));
        self::assertSame($dropped, $f->facts());
    }

    public function testTerminatedDropDoesNotReleaseItsSeatOrChargeBeforeACompetingRequest(): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        $one = $s->student();
        $two = $s->student();
        $section = $s->section(1, 1250);
        $s->service->register($one->id, $section->id, true);
        $command = ['student' => $one->id->value, 'section' => $section->id->value,
            'review' => $s->drops->review($one->id, $section->id)];
        $before = $r->facts();
        $first = $r->start('drop', $command, 'registration.removed');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        self::assertSame($before, $r->facts());
        $second = $r->start('register', ['student' => $two->id->value, 'section' => $section->id->value]);
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->kill($first);
        self::assertSame('rejected', $r->result($second)['state']);
        self::assertSame($before, $r->facts());
        self::assertSame(1, $s->registration->sectionCount($section->id));
        self::assertSame(1250, $s->accounts->get($this->account($one->id))->balance()->minor);
        $receipt = $this->confirmDrop($command);
        self::assertSame(0, $s->registration->sectionCount($section->id));
        self::assertSame(0, $s->accounts->get($this->account($one->id))->balance()->minor);
        $s->service->register($two->id, $section->id, true);
        $after = $r->facts();
        self::assertSame($receipt, $this->confirmDrop($command));
        self::assertSame($after, $r->facts());
        self::assertNotNull($s->registration->enrollment($two->id, $section->id));
    }

    public static function refundPhases(): array
    {
        return ['before_commit' => [false], 'after_commit_before_reply' => [true]];
    }

    #[DataProvider('refundPhases')]
    public function testPaymentDropAndRefundRecoveryPreservesSourcePaymentAllowanceAndLaterPostings(
        bool $committed
    ): void {
        $r = $this->fixture;
        $s = $r->sis;
        [$account, $payment] = $this->fundedDrop();
        self::assertSame(-1250, $s->accounts->get($account)->balance()->minor);
        $review = $r->refunds()->reviewRefund(
            $account,
            $payment,
            new Money(1250, 'USD'),
            $s->accounts->get($account)->playhead(),
            'Fictional issued refund.'
        );
        $competing = $r->refunds()->reviewRefund(
            $account,
            $payment,
            new Money(1250, 'USD'),
            $s->accounts->get($account)->playhead(),
            'Fictional competing refund.'
        );
        $command = ['account' => (string) $account, 'payment' => $payment->value, 'token' => $review['review_token']];
        $before = $r->facts();
        $worker = $r->start('refund', $command, $committed ? null : 'account.payment_refunded', $committed);
        $r->send($worker, 'go');
        $r->await($worker, $committed ? 'committed' : 'staged');
        $r->kill($worker);
        if (!$committed) {
            self::assertSame($before, $r->facts());
            self::assertSame(
                1250,
                $s->accounts->get($account)->paymentRefundSummary($payment)['remaining_refundable_minor']
            );
        }
        $receipt = $r->refunds()->commitRefund($account, $payment, $review['review_token']);
        self::assertSame(0, $s->accounts->get($account)->balance()->minor);
        self::assertSame(0, $s->accounts->get($account)->paymentRefundSummary($payment)['remaining_refundable_minor']);
        $after = $r->facts();
        try {
            $r->refunds()->commitRefund($account, $payment, $competing['review_token']);
            self::fail('A stale competing refund reused the same source payment.');
        } catch (ConcurrentModificationException | ValidationException | DomainException) {
            self::assertSame($after, $r->facts());
        }
        $s->finance()->post(
            $account,
            EntityId::generate(),
            EntryType::Charge,
            new Money(100, 'USD'),
            $s->accounts->get($account)->playhead(),
            'Fictional later charge.'
        );
        $later = $r->facts();
        self::assertSame($receipt, $r->refunds()->commitRefund($account, $payment, $review['review_token']));
        self::assertSame($later, $r->facts());
        self::assertSame(100, $s->accounts->get($account)->balance()->minor);
        self::assertCount(1, array_filter(
            $s->accounts->get($account)->entries(),
            static fn (array $entry): bool => $entry['type'] === 'refund'
        ));
        self::assertCount(0, $s->sql->rows('sis_enrollments'));
        self::assertCount(0, $s->sql->rows('sis_academic_credits'));
    }
}
