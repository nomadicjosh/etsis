<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\ValueObject\ClassificationSnapshot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptCalculationLedger;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;
use Domain\Transcript\ValueObject\TranscriptCalculationDefinition;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use SisFixture;

final class TranscriptCalculationPolicyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function ledger(SisFixture $fixture): TranscriptCalculationLedger
    {
        return new TranscriptCalculationLedger(EventStoreFixture::history($fixture->connection->queryBuilder()));
    }

    private function service(SisFixture $f, ?AuditTrail $audit = null): TranscriptCalculationPolicyService
    {
        return new TranscriptCalculationPolicyService(
            $this->ledger($f),
            $f->access,
            new SqlAccessRepository($f->sql),
            new SqlClassificationRepository($f->sql),
            $f->transactions,
            $audit ?? $f->audit,
            $f->clock,
            new ReviewProof($f->dropCipher, $f->clock),
        );
    }

    private function profile(): array
    {
        return [
            'id' => EntityId::generate()->value, 'code' => 'FICTIONAL', 'label' => 'Fictional institutional policy',
            'active' => true, 'levels' => [], 'repeat_credit' => 'highest_earned',
            'repeat_gpa' => 'highest_grade', 'transfer_gpa' => 'exclude', 'attempt_order' => 'academic_period',
        ];
    }

    private function confirm(TranscriptCalculationPolicyService $service, array $review): array
    {
        return $service->confirm(
            new EntityId($review['operation_id']),
            $review['version'],
            $review['definition'],
            $review['reason'],
            $review['revision'],
            $review['review_token']
        );
    }

    private function facts(SisFixture $f): array
    {
        $tables = $f->connection->listTables();
        sort($tables);
        return array_map($f->sql->rows(...), $tables);
    }

    public function testBusPublicationReadsBackWithoutRecording(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $review = $service->review(0, [$this->profile()], 'Fictional institution-approved calculation choices.');
        $args = [
            new EntityId($review['operation_id']),
            $review['version'],
            $review['definition'],
            $review['reason'],
            $review['revision'],
            $review['review_token'],
        ];
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $buses = new \ServiceBuses($service);
        $before = $this->facts($f);
        try {
            $buses->queries()->execute(
                new \Domain\Transcript\Query\PublishedTranscriptCalculationPolicyQuery(...$args),
            );
            self::fail('An unpublished policy must not read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        self::assertSame($before, $this->facts($f));
        $buses->commands()->execute(
            new \Domain\Transcript\Command\PublishTranscriptCalculationPolicyCommand(...$args),
        );
        $after = $this->facts($f);
        $read = $buses->queries()->execute(
            new \Domain\Transcript\Query\PublishedTranscriptCalculationPolicyQuery(...$args),
        );
        self::assertSame(['publication_id' => $review['operation_id'], 'version' => 1], $read);
        self::assertSame($after, $this->facts($f));
        $changed = $args;
        $changed[3] = 'Fictional different reason.';
        $this->expectException(\Domain\Shared\Exception\ConcurrentModificationException::class);
        $service->confirmed(...$changed);
    }

    public function testPublicationUsesTheSoleJournalWithoutCreatingStudentFactsOrAnotherTable(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $tables = $f->connection->listTables();
        $academics = [$f->sql->rows('users'), $f->sql->rows('sis_persons'), $f->sql->rows('sis_academic_credits')];
        self::assertSame(['version' => 0, 'publication_id' => null, 'definition' => []], $service->current());
        $profile = $this->profile();
        $review = $service->review(0, [$profile], 'Fictional institution-approved calculation choices.');
        self::assertSame([], $f->sql->rows('sis_history_events'));
        $receipt = $this->confirm($service, $review);
        self::assertSame(1, $receipt['version']);
        self::assertSame($review['operation_id'], $service->current()['publication_id']);
        self::assertEquals([$profile], $service->current()['definition']);
        self::assertCount(1, $f->sql->rows('sis_history_events'));
        self::assertSame($tables, $f->connection->listTables());
        self::assertSame($academics, [
            $f->sql->rows('users'), $f->sql->rows('sis_persons'), $f->sql->rows('sis_academic_credits'),
        ]);
        self::assertArrayNotHasKey('operations', $service->current());
    }

    public function testOriginalPublicationRetryAfterLaterPolicyAndExpiryKeepsTheOriginalReceipt(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $profile = $this->profile();
        $first = $service->review(0, [$profile], 'Fictional first accepted policy.');
        $receipt = $this->confirm($service, $first);
        $profile['repeat_gpa'] = 'latest_eligible';
        $profile['attempt_order'] = 'completion_date';
        $second = $service->review(1, [$profile], 'Fictional subsequently revised policy.');
        $this->confirm($service, $second);
        $f->clock->time = $f->clock->time->modify('+1 hour');
        $before = $this->facts($f);
        self::assertSame($receipt, $this->confirm($service, $first));
        self::assertSame($before, $this->facts($f));
        self::assertSame(2, $service->current()['version']);
        $first['definition'][0]['transfer_gpa'] = 'include_eligible';
        try {
            $this->confirm($service, $first);
            self::fail('A changed original instruction reused an accepted policy publication.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testUnsupportedChoicesAndChangedProfileIdentityCannotPublish(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $profile = $this->profile();
        $profile['repeat_gpa'] = 'FICTIONAL_UNSUPPORTED';
        $before = $this->facts($f);
        try {
            $service->review(0, [$profile], 'Fictional unsupported selection.');
            self::fail('An unsupported transcript calculation choice was accepted.');
        } catch (ValidationException) {
            self::assertSame($before, $this->facts($f));
        }
        $profile['repeat_gpa'] = 'highest_grade';
        $this->confirm($service, $service->review(0, [$profile], 'Fictional original identity.'));
        $profile['code'] = 'DIFFERENT';
        $before = $this->facts($f);
        try {
            $service->review(1, [$profile], 'Fictional identity reuse attempt.');
            self::fail('An existing policy profile acquired a different identity.');
        } catch (ValidationException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testSavedPublicationComparesExactOriginalWithCurrentAndProtectsBothOperations(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $first = $this->profile();
        $original = $this->confirm($service, $service->review(0, [$first], 'Fictional original private reason.'));
        $latest = array_replace($first, ['active' => false, 'repeat_gpa' => 'latest_eligible']);
        $current = $this->confirm($service, $service->review(1, [$latest], 'Fictional later private reason.'));
        $reference = new EntityId($original['publication_id']);
        $saved = $service->publicationReceipt($reference);
        self::assertSame($original, array_intersect_key($saved, $original));
        self::assertEquals([$first], $saved['definition']);
        self::assertEquals($current + ['definition' => [$latest]], $saved['current']);
        self::assertArrayNotHasKey('reason', $saved);
        self::assertArrayNotHasKey('actor_id', $saved);
        $before = $this->facts($f);
        foreach ([$original, $current] as $operation) {
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(static function () use ($f, $operation): void {
                $f->sql->update('sis_history_operations', ['sealed_receipt' => 'Fictional damaged receipt'], [
                    'id' => $operation['publication_id'],
                ]);
            });
            try {
                $this->service($f, $audit)->publicationReceipt($reference);
                self::fail('A damaged comparison returned a saved publication.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $this->facts($f));
            }
        }
        $f->access->actor = $f->user();
        $this->expectException(RecordNotFoundException::class);
        $service->publicationReceipt($reference);
    }

    public function testPolicyPermissionDoesNotReplaceIndependentTranscriptAndStudentReadDuties(): void
    {
        $f = new SisFixture();
        $f->access->staff = false;
        $f->access->grants = ['sis:transcript:policy', 'sis:transcript:manage'];
        $before = $this->facts($f);
        try {
            $this->service($f)->review(0, [$this->profile()], 'Fictional denied policy review.');
            self::fail('Policy setup bypassed its independent student-read boundary.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testAChangedPolicyDuringRequiredAuditRollsBackBothDecisions(): void
    {
        $f = new SisFixture();
        $original = $this->service($f);
        $profile = $this->profile();
        $review = $original->review(0, [$profile], 'Fictional outer publication.');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($f, $profile): void {
            $changed = $profile;
            $changed['repeat_gpa'] = 'all_eligible';
            $service = $this->service($f);
            $this->confirm($service, $service->review(1, [$changed], 'Fictional genuine intervening policy.'));
        });
        $before = $this->facts($f);
        try {
            $this->confirm($this->service($f, $audit), $review);
            self::fail('A superseded publication returned successful completion.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testReceiptDamageDuringAuditCannotPublishAndHistoryHasFiniteReplay(): void
    {
        $f = new SisFixture();
        $service = $this->service($f);
        $profile = $this->profile();
        $review = $service->review(0, [$profile], 'Fictional protected publication.');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($f, $review): void {
            $f->sql->update('sis_history_operations', ['sealed_receipt' => 'Fictional damaged receipt'], [
                'id' => $review['operation_id'],
            ]);
        });
        $before = $this->facts($f);
        try {
            $this->confirm($this->service($f, $audit), $review);
            self::fail('A damaged publication receipt returned successful completion.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $this->facts($f));
        }
        $this->confirm($service, $review);
        $profile['repeat_gpa'] = 'all_eligible';
        $this->confirm($service, $service->review(1, [$profile], 'Fictional second policy.'));
        $before = $this->facts($f);
        try {
            $this->ledger($f)->state(new HistoryReadBudget(maximumEvents: 1));
            self::fail('Policy history replay ignored its finite allowance.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public function testScopedProfilesRequireCurrentLevelsButRetirementPreservesTheirOriginalReferences(): void
    {
        $f = new SisFixture();
        $levels = new SqlClassificationRepository($f->sql);
        $level = new ClassificationSnapshot(EntityId::generate(), 'FICT', 'Fictional academic level');
        $levels->save(ClassificationKind::AcademicLevel, $level, true, true);
        $profile = $this->profile();
        $profile['levels'] = [$level->id->value];
        $service = $this->service($f);
        $first = $service->review(0, [$profile], 'Fictional scoped policy approval.');
        $this->confirm($service, $first);
        $levels->save(ClassificationKind::AcademicLevel, $level, false, false);
        $before = $this->facts($f);
        try {
            $service->review(1, [$profile], 'Fictional unavailable level.');
            self::fail('An unavailable level authorized a new active policy publication.');
        } catch (ValidationException) {
            self::assertSame($before, $this->facts($f));
        }
        $profile['active'] = false;
        $retire = $service->review(1, [$profile], 'Fictional reasoned policy retirement.');
        $this->confirm($service, $retire);
        self::assertSame([$level->id->value], $service->current()['definition'][0]['levels']);
        self::assertFalse($service->editor()['level_labels'][0]['active']);
        $before = $this->facts($f);
        self::assertSame(1, $this->confirm($service, $first)['version']);
        self::assertSame($before, $this->facts($f));
        self::assertFalse($service->current()['definition'][0]['active']);
    }

    public function testPagedLevelChoicesAreCuratedAndMissingReferencesAreCorrectableValidation(): void
    {
        $f = new SisFixture();
        $levels = new SqlClassificationRepository($f->sql);
        for ($i = 0; $i < 22; $i++) {
            $levels->save(ClassificationKind::AcademicLevel, new ClassificationSnapshot(
                EntityId::generate(),
                'FICT' . $i,
                'Fictional academic level ' . $i
            ), true, true);
        }
        $service = $this->service($f);
        $page = $service->levels(' FICT ');
        $next = $service->levels('FICT', new EntityId($page['next_after']));
        self::assertSame('FICT', $page['search']);
        self::assertNull($page['after']);
        self::assertSame($page['next_after'], $next['after']);
        self::assertCount(20, $page['items']);
        self::assertCount(2, $next['items']);
        self::assertNull($next['next_after']);
        self::assertCount(22, array_unique(array_column([...$page['items'], ...$next['items']], 'id')));
        foreach ($page['items'] as $item) {
            self::assertSame(['id', 'code', 'title', 'active'], array_keys($item));
        }
        $profile = $this->profile();
        $profile['levels'] = [EntityId::generate()->value];
        $before = $this->facts($f);
        try {
            $service->review(0, [$profile], 'Fictional missing academic-level reference.');
            self::fail('An unknown level authorized a policy publication.');
        } catch (ValidationException $error) {
            self::assertSame('levels', $error->errors[0]['field']);
            self::assertSame($before, $this->facts($f));
        }
    }

    public static function finalChanges(): iterable
    {
        yield 'independent publication duty revoked' => ['authority', AccessDeniedException::class];
        yield 'signed-in actor changed' => ['actor', AccessDeniedException::class];
        yield 'review expired during audit' => ['expiry', ConcurrentModificationException::class];
        yield 'academic level retired during audit' => ['level', ValidationException::class];
    }

    #[DataProvider('finalChanges')]
    public function testCompletionRechecksAuthorityExpiryAndScopeAfterRequiredAudit(
        string $change,
        string $exception,
    ): void {
        $f = new SisFixture();
        $f->access->staff = false;
        $f->access->grants = ['sis:transcript:manage', 'sis:transcript:policy', 'sis:student:read'];
        $level = new ClassificationSnapshot(EntityId::generate(), 'FICT', 'Fictional academic level');
        (new SqlClassificationRepository($f->sql))->save(ClassificationKind::AcademicLevel, $level, true, true);
        $profile = $this->profile();
        $profile['levels'] = [$level->id->value];
        $review = $this->service($f)->review(0, [$profile], 'Fictional source-bound policy review.');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function () use ($f, $change, $level): void {
            match ($change) {
                'authority' => $f->access->grants = ['sis:transcript:manage', 'sis:student:read'],
                'actor' => $f->access->actor = EntityId::generate(),
                'expiry' => $f->clock->time = $f->clock->time->modify('+20 minutes'),
                'level' => (new SqlClassificationRepository($f->sql))->save(
                    ClassificationKind::AcademicLevel,
                    $level,
                    false,
                    false
                ),
            };
        });
        $before = $this->facts($f);
        try {
            $this->confirm($this->service($f, $audit), $review);
            self::fail('A changed completion boundary returned a successful policy publication.');
        } catch (AccessDeniedException | ConcurrentModificationException | ValidationException $error) {
            self::assertInstanceOf($exception, $error);
            self::assertSame($before, $this->facts($f));
        }
    }

    public static function malformedDefinitions(): iterable
    {
        yield 'unknown policy choice' => [['repeat_credit' => 'invented']];
        yield 'unknown GPA choice' => [['repeat_gpa' => 'invented']];
        yield 'unknown transfer choice' => [['transfer_gpa' => 'invented']];
        yield 'unknown chronology choice' => [['attempt_order' => 'invented']];
        yield 'nonboolean availability' => [['active' => 'true']];
        yield 'untrimmed label' => [['label' => ' Fictional policy']];
        yield 'control in label' => [['label' => "Fictional\npolicy"]];
        yield 'lowercase code' => [['code' => 'fictional']];
        yield 'nested reference' => [['levels' => [['id' => 'fictional']]]];
        yield 'duplicate references' => [['levels' => ['01K00000000000000000000001', '01K00000000000000000000001']]];
        yield 'unknown field' => [['invented' => true]];
    }

    #[DataProvider('malformedDefinitions')]
    public function testProfileDefinitionsRejectMalformedOrInferredChoices(array $changes): void
    {
        $this->expectException(ValidationException::class);
        TranscriptCalculationDefinition::validate([array_replace($this->profile(), $changes)]);
    }
}
