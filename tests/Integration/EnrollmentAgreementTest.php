<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\EnrollmentAgreement\Service\EnrollmentAgreementService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class EnrollmentAgreementTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function fixture(?string $deadline = null, ?\SisFixture $fixture = null): array
    {
        $sis = $fixture ?? new \SisFixture();
        $person = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Agreement Owner',
            'agreement.owner@example.invalid',
            'agreement_owner',
            \Codefy\Framework\Support\Password::hash('Fictional agreement test password.')
        );
        $application = $sis->admissionsService()->apply($person->id, $sis->program, $sis->term, EntityId::generate());
        $admission = $sis->decisionService()->review($application->id, true, 'Fictional agreement admission.');
        $sis->decisionService()->commit($application->id, $admission['review_token']);
        $student = $sis->matriculate($application->id);
        $owner = $sis->admissions->person($student->personId)->ownerUserId;
        $service = $sis->agreements();
        $definition = ['title' => 'Fictional enrollment terms',
            'body' => "Fictional private terms.\n<script>not executable</script>",
            'consent' => 'Fictional specific electronic consent and access requirements.',
            'paper_instructions' => 'Contact the fictional registrar for a paper copy or alternative signing.',
            'active' => true];
        $publication = $service->review('publish', null, 0, $definition, 'Fictional approved publication.');
        $template = $service->confirm($publication['command']);
        $input = ['student_id' => $student->id->value, 'term_id' => $sis->term->value,
            'template_id' => $template['id'], 'deadline' => $deadline, 'replaces_id' => null];
        $assigned = $service->review('assign', null, 0, $input, 'Fictional explicit assignment.');
        $receipt = $service->confirm($assigned['command']);
        return ['sis' => $sis, 'student' => $student, 'owner' => $owner, 'service' => $service,
            'definition' => $definition, 'template' => $template, 'publication' => $publication,
            'assigned' => $assigned, 'receipt' => $receipt];
    }

    private function sign(array $f): array
    {
        $f['sis']->access->actor = $f['owner'];
        $f['sis']->access->staff = false;
        return $f['service']->review(
            'sign',
            new EntityId($f['receipt']['id']),
            1,
            ['name' => 'Fictional Signed Owner', 'consented' => true, 'intended' => true, 'copy_acknowledged' => true],
            null,
            'owner'
        );
    }

    public function testAgreementPublicationPageChecksItsContinuationEvidence(): void
    {
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $workflow = new \Tests\Support\WorkflowRecoveryFixture();
        try {
            $f = $this->fixture(fixture: $workflow->sis);
            $s = $f['sis'];
            $service = $f['service'];
            $ids = [$f['template']['id']];
            for ($number = 1; $number <= 20; $number++) {
                $definition = array_replace($f['definition'], ['title' => 'Fictional agreement ' . $number]);
                $review = $service->review('publish', null, 0, $definition, 'Fictional publication.');
                $ids[] = $service->confirm($review['command'])['id'];
            }
            sort($ids);
            $page = $service->templates();
            self::assertSame(array_slice($ids, 0, 20), array_column($page['items'], 'id'));
            self::assertSame($ids[19], $page['next_after']);
            self::assertSame([$ids[20]], array_column($service->templates(new EntityId($ids[19]))['items'], 'id'));
            $stream = $s->sql->one('sis_history_streams', ['aggregate_id' => $ids[20]]);
            $event = $s->sql->rows('sis_history_events', ['stream_id' => $stream['id']], 1)[0];
            $s->sql->update('sis_history_events', ['sealed_event' => 'damaged fictional agreement'], [
                'id' => $event['id'],
            ]);
            $this->expectException(CorruptHistoryException::class);
            $service->templates();
        } finally {
            $workflow->close();
        }
    }

    public function testOwnerHomeFollowsTheInstitutionalDeadlineWithoutWritingAgreementFacts(): void
    {
        $f = $this->fixture('2026-08-10');
        $sis = $f['sis'];
        $sis->access->actor = $f['owner'];
        $sis->access->staff = false;
        $stream = $sis->sql->rows('sis_history_events');
        $home = $f['service']->ownerHome();
        self::assertSame($f['student']->id->value, $home['student_id']);
        self::assertSame([[
            'id' => $f['receipt']['id'],
            'version' => 1,
            'title' => $f['definition']['title'],
            'term_label' => $f['service']->show(new EntityId($f['receipt']['id']), 'owner')['definition']['term_label'],
            'status' => 'pending',
            'deadline' => '2026-08-10',
            'next_action' => 'decide',
        ]], $home['items']);
        $sis->clock->time = new \DateTimeImmutable('2026-08-11T00:00:00-07:00');
        $home = $f['service']->ownerHome();
        self::assertSame('pending', $home['items'][0]['status']);
        self::assertSame('deadline_passed', $home['items'][0]['next_action']);
        $detail = $f['service']->show(new EntityId($f['receipt']['id']), 'owner');
        self::assertSame('deadline_passed', $detail['next_action']);
        self::assertSame($stream, $sis->sql->rows('sis_history_events'));
        self::assertSame([], $sis->sql->rows('sis_agreement_documents'));
    }

    public function testAnotherLinkedAccountGetsItsOwnEmptyAgreementHome(): void
    {
        $f = $this->fixture();
        $sis = $f['sis'];
        $other = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Other Applicant',
            'other.agreement@example.invalid',
            'other_agreement',
            \Codefy\Framework\Support\Password::hash('Fictional other agreement test password.')
        );
        $sis->access->actor = $other->ownerUserId;
        $sis->access->staff = false;
        self::assertSame(
            ['student_id' => null, 'after' => null, 'items' => [], 'next_after' => null],
            $f['service']->ownerHome()
        );
        $this->expectException(AccessDeniedException::class);
        $f['service']->show(new EntityId($f['receipt']['id']), 'owner');
    }

    public function testOwnerSignsRetainedTermsAndOriginalEncryptedCopiesSurviveLaterPublicationsAndWithdrawal(): void
    {
        $f = $this->fixture();
        $sis = $f['sis'];
        $staff = $sis->access->actor;
        $review = $this->sign($f);
        $id = new EntityId($f['receipt']['id']);
        $receipt = $f['service']->confirm($review['command'], 'owner');
        $html = $f['service']->copy($id, 'html', 'owner');
        $pdf = $f['service']->copy($id, 'pdf', 'owner');
        self::assertStringContainsString('&lt;script&gt;not executable&lt;/script&gt;', $html);
        self::assertStringContainsString('Fictional Signed Owner', $html);
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame('signed', $f['service']->show($id, 'owner')['definition']['status']);
        self::assertStringNotContainsString(
            'Fictional Signed Owner',
            json_encode($sis->sql->rows('sis_agreement_documents'))
        );
        $sis->access->actor = $staff;
        $sis->access->staff = true;
        $new = $f['definition'];
        $new['body'] = 'Fictional later terms cannot replace earlier signatures.';
        $published = $f['service']->review(
            'publish',
            new EntityId($f['template']['id']),
            1,
            $new,
            'Fictional revised publication.'
        );
        $f['service']->confirm($published['command']);
        $withdrawn = $f['service']->review('withdraw', $id, 2, [], 'Fictional later administrative withdrawal.');
        $f['service']->confirm($withdrawn['command']);
        $student = $f['student']->id;
        $operation = new EntityId($receipt['operation_id']);
        self::assertNull($f['service']->findReceipt($operation, 'staff', $student));
        $publication = $f['service']->findReceipt(new EntityId($f['template']['operation_id']), 'staff');
        self::assertSame(1, $publication['version']);
        self::assertSame('publish', $publication['action']);
        $assignment = new EntityId($f['receipt']['operation_id']);
        self::assertSame('assign', $f['service']->findReceipt($assignment, 'staff', $student)['action']);
        $sis->access->actor = $f['owner'];
        $sis->access->staff = false;
        $saved = $f['service']->findReceipt($operation, 'owner', $student, $review['request_hash']);
        self::assertSame('sign', $saved['action']);
        self::assertSame(1, $saved['template_version']);
        self::assertSame($id->value, $saved['id']);
        self::assertArrayNotHasKey('signature', $saved);
        self::assertArrayNotHasKey('definition', $saved);
        self::assertNull($f['service']->findReceipt($operation, 'owner', $student, str_repeat('0', 64)));
        self::assertNull($f['service']->findReceipt($assignment, 'owner', $student));
        $before = $sis->sql->rows('sis_history_events');
        $sis->clock->time = $sis->clock->time->modify('+1 day');
        self::assertSame($receipt, $f['service']->confirm($review['command'], 'owner'));
        self::assertSame($before, $sis->sql->rows('sis_history_events'));
        self::assertSame($html, $f['service']->copy($id, 'html', 'owner'));
        self::assertSame($pdf, $f['service']->copy($id, 'pdf', 'owner'));
        self::assertSame('withdrawn', $f['service']->show($id, 'owner')['definition']['status']);
        self::assertSame(
            ['assign', 'sign', 'withdraw'],
            array_column($f['service']->show($id, 'owner')['history'], 'action')
        );
        self::assertSame([], $sis->sql->rows('sis_account_entries'));
    }

    public function testConfirmationReadReturnsOnlyTheCallersRecordedReceiptAndRecordsNothing(): void
    {
        $f = $this->fixture();
        $review = $this->sign($f);
        try {
            $f['service']->confirmation($review['command'], 'owner');
            self::fail('An unconfirmed instruction has no receipt.');
        } catch (RecordNotFoundException) {
            self::assertCount(0, $f['sis']->sql->rows('sis_agreement_documents'));
        }
        $receipt = $f['service']->confirm($review['command'], 'owner');
        $events = $f['sis']->sql->rows('sis_history_events');
        $audits = $f['sis']->sql->rows('sis_audit');
        self::assertSame($receipt, $f['service']->confirmation($review['command'], 'owner'));
        self::assertSame($events, $f['sis']->sql->rows('sis_history_events'));
        self::assertSame($audits, $f['sis']->sql->rows('sis_audit'));
        $forged = $review['command'];
        $forged['proof'] = 'fictional-forged-proof';
        try {
            $f['service']->confirmation($forged, 'owner');
            self::fail('A forged proof must not read the receipt.');
        } catch (\Throwable $e) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }
        $f['sis']->access->actor = $f['sis']->user();
        try {
            $f['service']->confirmation($review['command'], 'owner');
            self::fail('Another account must not read the receipt.');
        } catch (AccessDeniedException) {
            self::assertSame($events, $f['sis']->sql->rows('sis_history_events'));
        }
    }

    public function testAnotherOwnerAndStaffProxyCannotSignOrReadPrivateCopies(): void
    {
        $f = $this->fixture();
        $id = new EntityId($f['receipt']['id']);
        $f['sis']->access->actor = $f['sis']->user();
        foreach (['show', 'copy', 'review'] as $operation) {
            try {
                match ($operation) {
                    'show' => $f['service']->show($id, 'owner'),
                    'copy' => $f['service']->copy($id, 'html', 'owner'),
                    'review' => $f['service']->review('sign', $id, 1, ['name' => 'Fictional Proxy',
                        'consented' => true, 'intended' => true, 'copy_acknowledged' => true], null),
                };
                self::fail('Another owner or a staff proxy must be refused.');
            } catch (AccessDeniedException) {
                self::assertCount(0, $f['sis']->sql->rows('sis_agreement_documents'));
            }
        }
    }

    public function testChangedPublicationAndTamperedSignatureProofWriteNoNewFacts(): void
    {
        $f = $this->fixture();
        $new = $f['assigned']['command']['input'];
        $new['deadline'] = '2026-08-10';
        $review = $f['service']->review('assign', null, 0, $new, 'Fictional pending current assignment.');
        $changed = $f['definition'];
        $changed['active'] = false;
        $f['service']->confirm($f['service']->review(
            'publish',
            new EntityId($f['template']['id']),
            1,
            $changed,
            'Fictional retirement.'
        )['command']);
        $before = $f['sis']->sql->rows('sis_history_events');
        try {
            $f['service']->confirm($review['command']);
            self::fail('Changed publications require a new assignment review.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f['sis']->sql->rows('sis_history_events'));
        }
        $owner = $this->sign($f);
        $owner['command']['input']['name'] = 'Fictional substituted signer';
        $this->expectException(\Domain\Shared\Exception\ValidationException::class);
        $f['service']->confirm($owner['command'], 'owner');
    }

    public function testFinalAuthorityFailureRollsBackSignatureDocumentsEventsAndProjection(): void
    {
        $f = $this->fixture();
        $review = $this->sign($f);
        $audit = new class ($f['sis']) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private \SisFixture $sis)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->sis->audit->record($actor, $action, $subject);
                $this->sis->access->actor = $this->sis->user();
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $f['sis']->sql->rows('sis_history_events');
        try {
            $f['sis']->agreements($audit)->confirm($review['command'], 'owner');
            self::fail('Lost owner authority must roll back all signature effects.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f['sis']->sql->rows('sis_history_events'));
            self::assertSame([], $f['sis']->sql->rows('sis_agreement_documents'));
            self::assertSame('pending', $f['sis']->sql->rows('sis_student_agreements')[0]['status']);
        }
    }

    public function testCompetingOwnerDecisionAndExpiryCannotCreateAnotherSignature(): void
    {
        $f = $this->fixture();
        $sign = $this->sign($f);
        $decline = $f['service']->review('decline', new EntityId($f['receipt']['id']), 1, [], null, 'owner');
        $f['service']->confirm($decline['command'], 'owner');
        $before = $f['sis']->sql->rows('sis_history_events');
        try {
            $f['service']->confirm($sign['command'], 'owner');
            self::fail('A competing decision must invalidate an unaccepted signature.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f['sis']->sql->rows('sis_history_events'));
            self::assertSame([], $f['sis']->sql->rows('sis_agreement_documents'));
        }
        $f = $this->fixture('2026-08-10');
        $f['sis']->clock->time = new \DateTimeImmutable('2026-08-10T23:55:00-07:00');
        $sign = $this->sign($f);
        $f['sis']->clock->time = $f['sis']->clock->time->modify('+10 minutes');
        $before = $f['sis']->sql->rows('sis_history_events');
        try {
            $f['service']->confirm($sign['command'], 'owner');
            self::fail('A still-valid review cannot sign after its assignment deadline.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f['sis']->sql->rows('sis_history_events'));
            self::assertSame([], $f['sis']->sql->rows('sis_agreement_documents'));
        }
    }

    public function testCopiesRejectTamperedEncryptedPartsAndProfileProjectionDrift(): void
    {
        $f = $this->fixture();
        $review = $this->sign($f);
        $f['service']->confirm($review['command'], 'owner');
        $id = new EntityId($f['receipt']['id']);
        $f['sis']->sql->update(
            'sis_agreement_documents',
            ['ciphertext' => $f['sis']->dropCipher->seal('Fictional substituted bytes')],
            ['agreement_id' => $id->value, 'kind' => 'html', 'part' => 0]
        );
        $before = $f['sis']->sql->rows('sis_history_events');
        try {
            $f['service']->copy($id, 'html', 'owner');
            self::fail('A substituted copy must not be served.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $f['sis']->sql->rows('sis_history_events'));
        }
        $f['sis']->sql->update(
            'sis_persons',
            ['given_name' => 'Fictional unrecorded substitution'],
            ['id' => $f['student']->personId->value]
        );
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f['service']->show($id, 'owner');
    }

    public function testReplacementRequiresWithdrawalAndRetainsSeparateUnsignedAssignment(): void
    {
        $f = $this->fixture();
        $input = $f['assigned']['command']['input'];
        $input['replaces_id'] = $f['receipt']['id'];
        try {
            $f['service']->review('assign', null, 0, $input, 'Fictional replacement request.');
            self::fail('An active assignment cannot silently be replaced.');
        } catch (ConcurrentModificationException) {
            self::assertCount(1, $f['sis']->sql->rows('sis_student_agreements'));
        }
        $withdraw = $f['service']->review(
            'withdraw',
            new EntityId($f['receipt']['id']),
            1,
            [],
            'Fictional explicit assignment withdrawal.'
        );
        $f['service']->confirm($withdraw['command']);
        $winner = $f['service']->review('assign', null, 0, $input, 'Fictional reviewed replacement.')['command'];
        $competitor = $f['service']->review('assign', null, 0, $input, 'Fictional second review.')['command'];
        self::assertNull($f['service']->show(new EntityId($f['receipt']['id']))['replacement_id']);
        $replacement = $f['service']->confirm($winner);
        self::assertSame(
            $replacement['id'],
            $f['service']->show(new EntityId($f['receipt']['id']))['replacement_id']
        );
        $events = $f['sis']->sql->rows('sis_history_events');
        $attempts = [
            fn () => $f['service']->confirm($competitor),
            fn () => $f['service']->review('assign', null, 0, $input, 'Fictional fresh sibling attempt.'),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('An original agreement cannot gain another direct replacement.');
            } catch (ConcurrentModificationException) {
                self::assertSame($events, $f['sis']->sql->rows('sis_history_events'));
            }
        }
        self::assertSame($replacement, $f['service']->confirm($winner));
        $record = $f['service']->show(new EntityId($replacement['id']));
        self::assertSame($f['receipt']['id'], $record['definition']['replaces_id']);
        self::assertNotSame($f['receipt']['id'], $replacement['id']);
        self::assertNull($record['definition']['signature']);
        self::assertCount(2, $f['sis']->sql->rows('sis_student_agreements'));
        $withdrawReplacement = $f['service']->review(
            'withdraw',
            new EntityId($replacement['id']),
            1,
            [],
            'Fictional replacement withdrawal.'
        );
        $f['service']->confirm($withdrawReplacement['command']);
        try {
            $f['service']->review('assign', null, 0, $input, 'Fictional attempt to restart the chain.');
            self::fail('Withdrawing the replacement does not free its predecessor.');
        } catch (ConcurrentModificationException) {
            self::assertCount(2, $f['sis']->sql->rows('sis_student_agreements'));
        }
        $input['replaces_id'] = $replacement['id'];
        $next = $f['service']->review('assign', null, 0, $input, 'Fictional continuation of replacement chain.');
        $next = $f['service']->confirm($next['command']);
        self::assertSame(
            $replacement['id'],
            $f['service']->show(new EntityId($next['id']))['definition']['replaces_id']
        );
        self::assertSame($replacement, $f['service']->confirm($winner));
    }

    public function testMalformedConfirmationAndIndependentDutyLossLeaveEveryRecordedFactUnchanged(): void
    {
        $f = $this->fixture();
        $sis = $f['sis'];
        $before = $sis->sql->rows('sis_history_events');
        foreach (['action' => [], 'version' => '1', 'input' => null, 'source' => [], 'proof' => 42] as $key => $value) {
            $command = $f['publication']['command'];
            $command[$key] = $value;
            try {
                $f['service']->confirm($command);
                self::fail('Malformed confirmation was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame($before, $sis->sql->rows('sis_history_events'));
            }
        }
        $review = $f['service']->review(
            'withdraw',
            new EntityId($f['receipt']['id']),
            1,
            [],
            'Fictional reviewed withdrawal.'
        );
        $sis->access->staff = false;
        $sis->access->grants = ['sis:agreements:read', 'sis:student:read', 'sis:agreements:publish'];
        try {
            $f['service']->confirm($review['command']);
            self::fail('Publication duty incorrectly authorized assignment withdrawal.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $sis->sql->rows('sis_history_events'));
            self::assertSame([], $sis->sql->rows('sis_agreement_documents'));
        }
    }

    public function testPortableAdditiveMigrationPreservesExistingHistoryAndGrants(): void
    {
        $f = $this->fixture();
        foreach (['MySQL', 'PostgreSQL', 'SQLite', 'SQLServer', 'Oracle'] as $dialect) {
            $connection = $this->createStub(\Qubus\Expressive\Connection::class);
            $connection->method('quoteIdentifier')->willReturnCallback(
                static fn(string $name): string => '"' . $name . '"'
            );
            $compiler = 'Qubus\\Expressive\\Schema\\Compiler\\' . $dialect;
            foreach (['templates', 'agreements', 'documents'] as $method) {
                $table = new \Qubus\Expressive\Schema\CreateTable('sis_agreement_' . $method);
                \CreateSisEnrollmentAgreements::$method($table);
                $ddl = json_encode(new $compiler($connection)->create($table), JSON_THROW_ON_ERROR);
                self::assertStringContainsString('sis_agreement_' . $method, $ddl);
                self::assertDoesNotMatchRegularExpression('/DROP |DELETE FROM|AUTO_INCREMENT/i', $ddl);
            }
        }
        $tables = ['sis_history_events', 'sis_agreement_templates', 'sis_student_agreements', 'sis_agreement_documents',
            'sis_access_user_permissions', 'sis_access_role_permissions'];
        $before = array_map($f['sis']->sql->rows(...), $tables);
        $migration = new \CreateSisEnrollmentAgreements('agreements');
        $migration->setObjectMap(new \ArrayObject(['phpmig.adapter' =>
            new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter($f['sis']->connection, 'test_migrations')]));
        $migration->up();
        self::assertSame($before, array_map($f['sis']->sql->rows(...), $tables));
    }
}
