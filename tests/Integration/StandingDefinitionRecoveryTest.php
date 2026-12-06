<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentStandingRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class StandingDefinitionRecoveryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function facts(SisFixture $s): array
    {
        $result = [];
        foreach (
            ['sis_standing_definitions', 'sis_standing_definition_saves', 'sis_history_events',
            'sis_history_streams', 'sis_history_operations', 'sis_student_standing'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }

    public function testOriginalCreationAndUpdateReceiptsPreserveLaterRetirementWithoutAcademicEvents(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $create = EntityId::generate();
        $first = $service->saveDefinition(null, 'good', 'Fictional original', true, null, $create);
        $id = new EntityId($first['id']);
        $change = EntityId::generate();
        $second = $service->saveDefinition($id, 'GOOD', 'Fictional renamed', true, 1, $change);
        $third = $service->saveDefinition($id, 'GOOD', 'Fictional retired', false, 2, EntityId::generate());
        $s->clock->time = $s->clock->time->modify('+40 days');
        $before = $this->facts($s);
        self::assertSame($first, $service->saveDefinition(
            null,
            'GOOD',
            'Fictional original',
            true,
            null,
            $create,
        ));
        self::assertSame($second, $service->saveDefinition($id, 'GOOD', 'Fictional renamed', true, 1, $change));
        self::assertSame($third, $service->definition($id));
        self::assertSame($before, $this->facts($s));
        self::assertSame([], $service->definitions(setup: false)['items']);
        self::assertCount(1, $service->definitions(setup: true)['items']);
        self::assertSame([], $s->sql->rows('sis_history_events'));
        $stored = $s->sql->rows('sis_standing_definition_saves');
        self::assertCount(3, $stored);
        self::assertStringNotContainsString('Fictional original', $stored[0]['protected_data']);
    }

    public function testChangedInstructionCannotReuseAnAcceptedOperation(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $operation = EntityId::generate();
        $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation);
        $before = $this->facts($s);
        try {
            $service->saveDefinition(null, 'GOOD', 'Fictional changed', false, null, $operation);
            self::fail('A different instruction reused the original receipt.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testAnotherActorAndLostCurrentConfigurationDutyCannotReadTheReceipt(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $operation = EntityId::generate();
        $originalActor = $s->access->actor;
        $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation);
        $before = $this->facts($s);
        $s->access->actor = $s->user();
        try {
            $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation);
            self::fail('A different actor read the original receipt.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
        $s->access->actor = $originalActor;
        $s->access->staff = false;
        $s->access->grants = ['sis:standing:manage', 'sis:student:read'];
        try {
            $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation);
            self::fail('Management duty implied definition configuration.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testAnAuditFailureRollsBackCreationAndItsReceiptTogether(): void
    {
        $s = new SisFixture();
        $before = $this->facts($s);
        $audit = new class implements AuditTrail {
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $record): void
            {
                throw new \RuntimeException('Fictional audit failure.');
            }
        };
        try {
            $s->standingService($audit)->saveDefinition(
                null,
                'GOOD',
                'Fictional original',
                true,
                null,
                EntityId::generate(),
            );
            self::fail('A required failed audit accepted a definition.');
        } catch (\RuntimeException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testFinalAuditAuthorityLossRollsBackBothNewRecords(): void
    {
        $s = new SisFixture();
        $before = $this->facts($s);
        $audit = new class ($s) implements AuditTrail {
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function __construct(private SisFixture $s)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $record): void
            {
                $this->s->access->staff = false;
                $this->s->access->grants = [];
            }
        };
        try {
            $s->standingService($audit)->saveDefinition(
                null,
                'GOOD',
                'Fictional original',
                true,
                null,
                EntityId::generate(),
            );
            self::fail('Lost completion-time authority accepted a definition.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testFinalAuditChangesToTheDefinitionAndReceiptAreRolledBack(): void
    {
        foreach (['definition', 'receipt'] as $target) {
            $s = new SisFixture();
            $operation = EntityId::generate();
            $before = $this->facts($s);
            $audit = new class ($s, $operation, $target) implements AuditTrail {
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function __construct(private SisFixture $s, private EntityId $operation, private string $target)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $record): void
                {
                    if ($this->target === 'definition') {
                        $this->s->sql->update(
                            'sis_standing_definitions',
                            ['title' => 'Fictional coupled change'],
                            ['id' => $record->value]
                        );
                    } else {
                        $this->s->sql->update(
                            'sis_standing_definition_saves',
                            ['protected_data' => 'damaged'],
                            ['id' => $this->operation->value]
                        );
                    }
                }
            };
            try {
                $s->standingService($audit)->saveDefinition(
                    null,
                    'GOOD',
                    'Fictional original',
                    true,
                    null,
                    $operation,
                );
                self::fail('A coupled source or receipt change committed.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $this->facts($s));
            }
        }
    }

    public function testMovedCiphertextCannotAuthenticateAnotherOperationHeader(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $first = EntityId::generate();
        $second = EntityId::generate();
        $service->saveDefinition(null, 'GOOD', 'Fictional first', true, null, $first);
        $service->saveDefinition(null, 'REVIEW', 'Fictional second', true, null, $second);
        $saved = $s->sql->one('sis_standing_definition_saves', ['id' => $first->value]);
        $s->sql->update(
            'sis_standing_definition_saves',
            ['protected_data' => $saved['protected_data']],
            ['id' => $second->value]
        );
        $before = $this->facts($s);
        try {
            $service->saveDefinition(null, 'REVIEW', 'Fictional second', true, null, $second);
            self::fail('A different protected routing header was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testStaleNewOperationCreatesNoReceiptAndCurrentDefinitionReadRechecksAuthority(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $row = $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, EntityId::generate());
        $id = new EntityId($row['id']);
        $service->saveDefinition($id, 'GOOD', 'Fictional later', false, 1, EntityId::generate());
        $before = $this->facts($s);
        try {
            $service->saveDefinition($id, 'GOOD', 'Fictional stale', true, 1, EntityId::generate());
            self::fail('A stale source was overwritten.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($s));
        }
        $records = $this->createMock(StudentStandingRepository::class);
        $records->expects(self::once())->method('definition')->willReturnCallback(function () use ($s, $row): array {
            $s->access->staff = false;
            return $row;
        });
        try {
            $s->standingService(records: $records)->definition($id);
            self::fail('Current read authority was not rechecked.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $this->facts($s));
        }
    }
    public function testAcceptedSaveReceiptPreventsDeletingItsRetainedDefinition(): void
    {
        $s = new SisFixture();
        $row = $s->standingService()->saveDefinition(
            null,
            'GOOD',
            'Fictional retained definition',
            true,
            null,
            EntityId::generate()
        );
        $before = $this->facts($s);
        try {
            $s->sql->execute('DELETE FROM sis_standing_definitions WHERE id = ?', [$row['id']]);
            self::fail('An accepted save reference was deleted.');
        } catch (\PDOException $failure) {
            self::assertStringStartsWith('23', (string) $failure->getCode());
            self::assertSame($before, $this->facts($s));
        }
    }

    public function testOriginalCreationRemainsBoundToItsIdentityAfterItsCodeIsReused(): void
    {
        $s = new SisFixture();
        $service = $s->standingService();
        $operation = EntityId::generate();
        $original = $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation);
        $renamed = $service->saveDefinition(
            new EntityId($original['id']),
            'RENAMED',
            'Fictional later label',
            false,
            1,
            EntityId::generate()
        );
        $other = $service->saveDefinition(null, 'GOOD', 'Fictional other identity', true, null, EntityId::generate());
        $before = $this->facts($s);
        self::assertSame(
            $original,
            $service->saveDefinition(null, 'GOOD', 'Fictional original', true, null, $operation)
        );
        self::assertNotSame($original['id'], $other['id']);
        self::assertSame($renamed, $service->definition(new EntityId($original['id'])));
        self::assertSame($other, $service->definition(new EntityId($other['id'])));
        self::assertSame($before, $this->facts($s));
    }
}
