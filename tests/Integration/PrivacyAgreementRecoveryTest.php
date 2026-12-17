<?php

declare(strict_types=1);

namespace Tests\Integration;

use Codefy\Framework\Support\Password;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Infrastructure\Persistence\Repository\SqlRestrictionRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\DirectoryPrivacyFixture;
use Tests\Support\PrivacyAgreementRecoveryServices;
use Tests\Support\WorkflowRecoveryFixture;

/** Selected protected transactions on disposable SQLite or explicitly opted-in native storage. */
final class PrivacyAgreementRecoveryTest extends TestCase
{
    private WorkflowRecoveryFixture $recovery;
    private PrivacyAgreementRecoveryServices $commands;
    private EntityId $student;
    private EntityId $owner;
    private EntityId $staff;
    private array $academic;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Process-loss qualification requires POSIX signals.');
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/PrivacyAgreementRecoveryServices.php';
        $this->recovery = new WorkflowRecoveryFixture();
        $s = $this->recovery->sis;
        $this->commands = new PrivacyAgreementRecoveryServices($s);
        $this->staff = $s->access->actor;
        $person = $s->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Recovery Student',
            'recovery.student@example.invalid',
            'recovery_student',
            Password::hash('Fictional private recovery test password.')
        );
        $this->owner = $person->ownerUserId;
        $application = $s->admissionsService()->apply($person->id, $s->program, $s->term, EntityId::generate());
        $review = $s->decisionService()->review($application->id, true, 'Fictional recovery admission.');
        $s->decisionService()->commit($application->id, $review['review_token']);
        $this->student = $s->matriculate($application->id)->id;
        $section = $s->section(fee: 10000);
        $this->recovery->publishOffering($section);
        $s->courseRegistrationService()->register($this->student, $section->id, true);
        $this->academic = $this->academicFacts();
    }

    protected function tearDown(): void
    {
        if (isset($this->recovery)) {
            $this->recovery->close();
        }
    }

    private function academicFacts(): array
    {
        return array_intersect_key($this->recovery->facts(), array_flip([
            'sis_persons', 'users', 'sis_students', 'sis_student_programs', 'sis_applications',
            'sis_enrollments', 'sis_academic_credits', 'sis_academic_credit_streams',
            'sis_credit_course_versions', 'sis_enrollment_section_versions', 'sis_registration_decisions',
            'sis_student_accounts', 'sis_account_entries', 'sis_account_entry_heads', 'sis_account_balances',
        ]));
    }

    private function businessFacts(): array
    {
        // Retried privacy receipts require access audits; those genuine read audits are separate facts.
        return array_diff_key($this->recovery->facts(), ['sis_audit' => true]);
    }

    private function agreement(string $action, ?array $record = null, ?array $input = null): array
    {
        $s = $this->recovery->sis;
        $mode = in_array($action, ['sign', 'decline'], true) ? 'owner' : 'staff';
        $s->access->actor = $mode === 'owner' ? $this->owner : $this->staff;
        $input ??= match ($action) {
            'publish' => ['title' => 'Fictional recovery enrollment agreement',
                'body' => "Fictional complete private terms.\nNo registration or charge is created by signing.",
                'consent' => 'Fictional electronic-record consent and browser access requirements.',
                'paper_instructions' => 'Contact the fictional registrar for paper or alternative signing.',
                'active' => true],
            'sign' => ['name' => 'Fictional Recovery Student', 'consented' => true,
                'intended' => true, 'copy_acknowledged' => true],
            default => [],
        };
        $review = $s->agreements()->review(
            $action,
            isset($record['id']) ? new EntityId($record['id']) : null,
            $record['version'] ?? 0,
            $input,
            $mode === 'owner' ? null : 'Fictional verified agreement decision.',
            $mode
        );
        return ['mode' => $mode, 'command' => $review['command']];
    }

    private function assigned(): array
    {
        $published = $this->commands->run('confirm_agreement', $this->agreement('publish'));
        $s = $this->recovery->sis;
        $command = $this->agreement('assign', input: [
            'student_id' => $this->student->value, 'term_id' => $s->term->value,
            'template_id' => $published['id'], 'deadline' => null, 'replaces_id' => null,
        ]);
        return $this->commands->run('confirm_agreement', $command);
    }

    private function online(string $action): array
    {
        $s = $this->recovery->sis;
        $s->access->actor = $this->owner;
        $view = DirectoryPrivacyFixture::owner($s)->view();
        return array_intersect_key($view, array_flip([
            'person_id', 'student_id', 'identity_version', 'version', 'operation_id', 'legacy_revision',
        ])) + ['action' => $action, 'confirmed' => true];
    }

    private function received(string $action, ?EntityId $source = null, ?EntityId $target = null): array
    {
        $s = $this->recovery->sis;
        $s->access->actor = $this->staff;
        $service = DirectoryPrivacyFixture::staff($s);
        $context = $service->context($this->student);
        $input = array_intersect_key($context, array_flip([
            'person_id', 'student_id', 'identity_version', 'version', 'operation_id', 'revision',
        ])) + ['action' => $action, 'received_on' => str_ends_with($action, 'voided') ? null : $context['today'],
            'target_operation_id' => $target?->value ?? ($action === 'voided' ? $context['external']['operation_id'] : null),
            'method' => 'paper', 'evidence_reference' => 'Fictional private retained request evidence.',
            'policy_reference' => 'Fictional institutional privacy notice.',
            'reason' => 'Fictional verified request or correction evidence.', 'verified' => true,
            ...($source === null ? [] : [
                'legacy_restriction_id' => $source->value,
                'legacy_restriction_revision' => $context['legacy_restriction_revisions'][$source->value],
            ])];
        return ['student_id' => $this->student->value] + $service->review(
            $this->student,
            ReceivedDirectoryPrivacyRequest::from($input)
        );
    }

    private function interrupted(
        string $action,
        #[\SensitiveParameter] array $command,
        string $audit,
        bool $committed
    ): void {
        $r = $this->recovery;
        $before = $r->facts();
        $worker = $r->start($action, $command, $committed ? null : $audit, $committed);
        $r->send($worker, 'go');
        $r->await($worker, $committed ? 'committed' : 'staged');
        if (!$committed) {
            self::assertSame($before, $r->facts(), 'An independent connection saw uncommitted workflow facts.');
        }
        $r->kill($worker);
        if (!$committed) {
            self::assertSame(
                $before,
                $r->facts(),
                'Process loss left a partial event, projection, document or receipt.'
            );
        }
    }

    public static function replyLoss(): array
    {
        return ['uncommitted process loss' => [false], 'accepted reply loss' => [true]];
    }

    #[DataProvider('replyLoss')]
    public function testAgreementSignatureAndOriginalCopiesSurviveProcessLossAndLaterWithdrawal(bool $committed): void
    {
        $r = $this->recovery;
        $s = $r->sis;
        $assigned = $this->assigned();
        $command = $this->agreement('sign', $assigned);
        $this->interrupted('confirm_agreement', $command, 'agreement.sign', $committed);
        $receipt = $this->commands->run('confirm_agreement', $command);
        self::assertSame('signed', $receipt['status']);
        $id = new EntityId($receipt['id']);
        $html = $s->agreements()->copy($id, 'html', 'owner');
        $pdf = $s->agreements()->copy($id, 'pdf', 'owner');
        self::assertStringContainsString('Fictional Recovery Student', $html);
        self::assertStringStartsWith('%PDF-', $pdf);
        $parts = $s->sql->rows('sis_agreement_documents');
        self::assertNotEmpty($parts);
        self::assertStringNotContainsString('Fictional Recovery Student', json_encode($parts));
        $s->access->actor = $this->staff;
        $record = $s->agreements()->show($id);
        $publication = $record['definition']['template'];
        $changed = $publication['definition'];
        $changed['body'] = 'Fictional later terms do not replace the original signed agreement.';
        $this->commands->run('confirm_agreement', $this->agreement('publish', $publication, $changed));
        $this->commands->run('confirm_agreement', $this->agreement('withdraw', $receipt));
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $s->access->actor = $this->owner;
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('confirm_agreement', $command));
        self::assertSame('withdrawn', $s->agreements()->show($id, 'owner')['definition']['status']);
        self::assertSame($html, $s->agreements()->copy($id, 'html', 'owner'));
        self::assertSame($pdf, $s->agreements()->copy($id, 'pdf', 'owner'));
        self::assertSame($parts, $s->sql->rows('sis_agreement_documents'));
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    #[DataProvider('replyLoss')]
    public function testAgreementPublicationAndRetirementPreserveOriginalReceiptAfterProcessLoss(bool $committed): void
    {
        $s = $this->recovery->sis;
        $command = $this->agreement('publish');
        $this->interrupted('confirm_agreement', $command, 'agreement.publish', $committed);
        $receipt = $this->commands->run('confirm_agreement', $command);
        $definition = $command['command']['input'];
        $definition['active'] = false;
        $later = $this->commands->run('confirm_agreement', $this->agreement('publish', $receipt, $definition));
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('confirm_agreement', $command));
        $current = $s->agreements()->template(new EntityId($receipt['id']));
        self::assertFalse($current['definition']['active']);
        self::assertSame($later['version'], $current['version']);
        self::assertSame([], $s->sql->rows('sis_agreement_documents'));
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    #[DataProvider('replyLoss')]
    public function testAssignmentReplacementPreservesOriginalReceiptAfterProcessLoss(bool $committed): void
    {
        $s = $this->recovery->sis;
        $publication = $this->commands->run('confirm_agreement', $this->agreement('publish'));
        $input = ['student_id' => $this->student->value, 'term_id' => $s->term->value,
            'template_id' => $publication['id'], 'deadline' => null, 'replaces_id' => null];
        $command = $this->agreement('assign', input: $input);
        $this->interrupted('confirm_agreement', $command, 'agreement.assign', $committed);
        $receipt = $this->commands->run('confirm_agreement', $command);
        $this->commands->run('confirm_agreement', $this->agreement('withdraw', $receipt));
        $input['replaces_id'] = $receipt['id'];
        $replacement = $this->commands->run('confirm_agreement', $this->agreement('assign', input: $input));
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('confirm_agreement', $command));
        self::assertSame('withdrawn', $s->agreements()->show(new EntityId($receipt['id']))['definition']['status']);
        $current = $s->agreements()->show(new EntityId($replacement['id']));
        self::assertSame('pending', $current['definition']['status']);
        self::assertNull($current['definition']['signature']);
        self::assertSame($receipt['id'], $current['definition']['replaces_id']);
        self::assertCount(2, $s->sql->rows('sis_student_agreements'));
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    public static function ownerChoices(): array
    {
        return ['request rollback' => ['requested', false], 'request lost reply' => ['requested', true],
            'rescission rollback' => ['rescinded', false], 'rescission lost reply' => ['rescinded', true]];
    }

    #[DataProvider('ownerChoices')]
    public function testOnlinePrivacyChoicesPreserveLaterChoicesAndSeparateReceivedRestriction(
        string $action,
        bool $committed,
    ): void {
        $s = $this->recovery->sis;
        $external = $this->commands->run('confirm_received_privacy', $this->received('requested'));
        if ($action === 'rescinded') {
            $this->commands->run('choose_directory_privacy', $this->online('requested'));
        }
        $command = $this->online($action);
        $this->interrupted('choose_directory_privacy', $command, 'student.directory_privacy_' . $action, $committed);
        $receipt = $this->commands->run('choose_directory_privacy', $command);
        $laterAction = $action === 'requested' ? 'rescinded' : 'requested';
        $this->commands->run('choose_directory_privacy', $this->online($laterAction));
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('choose_directory_privacy', $command));
        $view = DirectoryPrivacyFixture::owner($s)->view();
        self::assertSame($laterAction, $view['choice']);
        self::assertSame('requested', $view['external_status']);
        $s->access->actor = $this->staff;
        self::assertSame($external['operation_id'], DirectoryPrivacyFixture::staff($s)
            ->context($this->student)['external']['operation_id']);
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    public static function receivedChoices(): array
    {
        return ['request rollback' => ['requested', false], 'request lost reply' => ['requested', true],
            'rescission rollback' => ['rescinded', false], 'rescission lost reply' => ['rescinded', true],
            'void rollback' => ['voided', false], 'void lost reply' => ['voided', true]];
    }

    #[DataProvider('receivedChoices')]
    public function testReceivedPrivacyDecisionsPreserveLaterCorrectionsAndIndependentOnlineChoice(
        string $action,
        bool $committed,
    ): void {
        $s = $this->recovery->sis;
        $this->commands->run('choose_directory_privacy', $this->online('requested'));
        if ($action !== 'requested') {
            $this->commands->run('confirm_received_privacy', $this->received('requested'));
        }
        if ($action === 'voided') {
            $this->commands->run('confirm_received_privacy', $this->received('rescinded'));
        }
        $command = $this->received($action);
        $this->interrupted('confirm_received_privacy', $command, 'student.directory_received_' . $action, $committed);
        $receipt = $this->commands->run('confirm_received_privacy', $command);
        $laterAction = $action === 'rescinded' ? 'voided' : 'rescinded';
        $later = $this->commands->run('confirm_received_privacy', $this->received($laterAction));
        $expected = DirectoryPrivacyFixture::staff($s)->context($this->student)['external'];
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('confirm_received_privacy', $command));
        self::assertSame($laterAction, $later['action']);
        self::assertSame($expected, DirectoryPrivacyFixture::staff($s)->context($this->student)['external']);
        $s->access->actor = $this->owner;
        self::assertSame('requested', DirectoryPrivacyFixture::owner($s)->view()['choice']);
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    public function testLegacyHoldVerificationAndVoidSurviveALostReply(): void
    {
        $s = $this->recovery->sis;
        $person = $s->admissions->student($this->student)->personId;
        $source = EntityId::generate();
        new SqlRestrictionRepository($s->sql)->add(new Restriction(
            $source,
            $person,
            'FERPA',
            0,
            new DateRange($s->clock->now()->modify('-1 day')),
        ));
        $holds = $s->sql->rows('sis_restrictions');
        $service = DirectoryPrivacyFixture::staff($s);
        self::assertSame([$source->value], $service->context($this->student)['pending_legacy_holds']);
        $command = $this->received('hold_verified', $source);
        $digest = \EventStoreFixture::historyDigest($s->sql);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->with(
            $this->staff,
            'student.directory_received_hold_verified',
            $this->student,
        )->willReturnCallback(static function () use ($s, $source): void {
            new SqlRestrictionRepository($s->sql)->setEnd($source, $s->clock->now()->format('Y-m-d'));
        });
        try {
            $this->commands->run('confirm_received_privacy', $command, $audit);
            self::fail('A changed legacy hold escaped the final evidence check.');
        } catch (ConcurrentModificationException) {
            self::assertSame($digest, \EventStoreFixture::historyDigest($s->sql));
            self::assertSame($holds, $s->sql->rows('sis_restrictions'));
            self::assertSame([$source->value], $service->context($this->student)['pending_legacy_holds']);
        }
        $this->interrupted('confirm_received_privacy', $command, 'student.directory_received_hold_verified', true);
        $verified = $this->commands->run('confirm_received_privacy', $command);
        $confirmed = $service->context($this->student);
        self::assertSame([], $confirmed['pending_legacy_holds']);
        self::assertNull($confirmed['external']);
        self::assertSame($source->value, $verified['legacy_restriction_id']);
        $reference = new EntityId($verified['operation_id']);
        $original = $service->decisionReceipt($this->student, $reference);
        $void = $this->received('hold_voided', $source, $reference);
        $this->interrupted('confirm_received_privacy', $void, 'student.directory_received_hold_voided', true);
        $voided = $this->commands->run('confirm_received_privacy', $void);
        self::assertSame('hold_voided', $voided['action']);
        self::assertSame([$source->value], $service->context($this->student)['pending_legacy_holds']);
        self::assertSame($original, $service->decisionReceipt($this->student, $reference));
        self::assertSame($holds, $s->sql->rows('sis_restrictions'));
        self::assertSame($this->academic, $this->academicFacts());
    }

    public static function firstOutcomes(): array
    {
        return ['first commits' => [true], 'first loses its process' => [false]];
    }

    private function compete(
        #[\SensitiveParameter] array $first,
        #[\SensitiveParameter] array $second,
        bool $commit
    ): array {
        $r = $this->recovery;
        $one = $r->start($first['action'], $first['command'], $first['audit']);
        $r->sis->access->actor = $second['actor'];
        $two = $r->start($second['action'], $second['command']);
        // Prepare both connections before holding a decision; qualify command locks, not fixture bootstrap.
        $r->send($one, 'go');
        $r->await($one, 'staged');
        $r->send($two, 'go');
        $r->await($two, 'running');
        $r->awaitLock($two);
        if ($commit) {
            $r->send($one, 'continue');
            $accepted = $r->result($one);
            self::assertSame('accepted', $accepted['state']);
        } else {
            $r->kill($one);
            $accepted = null;
        }
        $result = $r->result($two);
        if ($result['state'] === 'retryable_storage_conflict') {
            if ($r->sis->connection->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
                throw new \LogicException('Only a refused SQLite upgrade permits this explicit fixture retry.');
            }
            // Neither command nor proof changes after a refused SQLite upgrade. Native lock cases must wait.
            try {
                $result = ['state' => 'accepted', 'result' => $this->commands->run(
                    $second['action'],
                    $second['command']
                )];
            } catch (\DomainException | ConcurrentModificationException | ValidationException) {
                $result = ['state' => 'rejected'];
            }
        }
        return [$accepted, $result];
    }

    #[DataProvider('firstOutcomes')]
    public function testConcurrentSignatureRetriesProduceOneOriginalDocumentSet(bool $commit): void
    {
        $s = $this->recovery->sis;
        $command = $this->agreement('sign', $this->assigned());
        [$first, $second] = $this->compete(
            ['action' => 'confirm_agreement', 'command' => $command, 'audit' => 'agreement.sign'],
            ['action' => 'confirm_agreement', 'command' => $command, 'actor' => $this->owner],
            $commit
        );
        self::assertSame('accepted', $second['state']);
        if ($commit) {
            self::assertSame($first, $second);
        }
        $receipt = $second['result'];
        self::assertSame(2, $receipt['version']);
        $parts = $s->sql->rows('sis_agreement_documents');
        $before = $this->businessFacts();
        self::assertSame($receipt, $this->commands->run('confirm_agreement', $command));
        self::assertSame($parts, $s->sql->rows('sis_agreement_documents'));
        self::assertStringStartsWith('%PDF-', $s->agreements()->copy(new EntityId($receipt['id']), 'pdf', 'owner'));
        self::assertSame($before, $this->businessFacts());
        self::assertSame($this->academic, $this->academicFacts());
    }

    #[DataProvider('firstOutcomes')]
    public function testSignatureAndDeclineSerializeWithoutAnUnsignedDecisionOrOrphanedCopies(bool $commit): void
    {
        $s = $this->recovery->sis;
        $assigned = $this->assigned();
        $sign = $this->agreement('sign', $assigned);
        $decline = $this->agreement('decline', $assigned);
        [, $second] = $this->compete(
            ['action' => 'confirm_agreement', 'command' => $sign, 'audit' => 'agreement.sign'],
            ['action' => 'confirm_agreement', 'command' => $decline, 'actor' => $this->owner],
            $commit
        );
        self::assertSame($commit ? 'rejected' : 'accepted', $second['state']);
        $view = $s->agreements()->show(new EntityId($assigned['id']), 'owner');
        self::assertSame($commit ? 'signed' : 'declined', $view['definition']['status']);
        self::assertSame(2, $view['version']);
        self::assertSame($commit, $view['definition']['signature'] !== null);
        self::assertSame($commit, $s->sql->rows('sis_agreement_documents') !== []);
        self::assertSame($this->academic, $this->academicFacts());
    }

    #[DataProvider('firstOutcomes')]
    public function testOnlineAndReceivedPrivacyDecisionsShareOneSerializedVersionChain(bool $commit): void
    {
        $s = $this->recovery->sis;
        $this->commands->run('confirm_received_privacy', $this->received('requested'));
        $received = $this->received('rescinded');
        $online = $this->online('requested');
        [, $second] = $this->compete(
            ['action' => 'choose_directory_privacy', 'command' => $online,
                'audit' => 'student.directory_privacy_requested'],
            ['action' => 'confirm_received_privacy', 'command' => $received, 'actor' => $this->staff],
            $commit
        );
        self::assertSame($commit ? 'rejected' : 'accepted', $second['state']);
        $view = DirectoryPrivacyFixture::staff($s)->context($this->student);
        self::assertSame(2, $view['version']);
        self::assertSame($commit ? 'requested' : 'none_recorded', $view['online_status']);
        self::assertSame($commit ? 'requested' : 'rescinded', $view['external']['action']);
        self::assertSame($this->academic, $this->academicFacts());
    }
}
