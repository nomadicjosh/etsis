<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Aid\PellFeature;
use Application\Http\Middleware\PellEnabledMiddleware;
use Codefy\Framework\Auth\Gate;
use Domain\Access\Enum\GrantKind;
use Domain\Aid\Command\ChangePellParticipationCommand;
use Domain\Aid\Command\ChangePellParticipationCommandHandler;
use Domain\Aid\Query\PellParticipationQuery;
use Domain\Aid\Query\PellParticipationQueryHandler;
use Domain\Aid\Service\PellParticipationAuthority;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\SqlPellParticipationRepository;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Security\GateStudentAccess;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Qubus\Routing\Exceptions\NotFoundHttpException;
use SisFixture;

final class PellParticipationTest extends TestCase
{
    private SisFixture $sis;
    private SqlPellParticipationRepository $records;
    private SqlAccessRepository $permissions;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        $this->sis = new SisFixture();
        $this->records = new SqlPellParticipationRepository($this->sis->sql);
        $this->permissions = new SqlAccessRepository($this->sis->sql);
        $this->permissions->assign(
            GrantKind::UserRole,
            $this->sis->access->actor,
            $this->permissions->roleNamed('super')->id,
            true,
        );
    }

    /** Drives the Pell screen's command and query handlers the way the buses do. */
    private function service(): object
    {
        $s = $this->sis;
        $authority = new PellParticipationAuthority($this->permissions, $s->access);
        $command = new ChangePellParticipationCommandHandler(
            $this->records,
            $authority,
            $s->transactions,
            $s->audit,
            $s->clock
        );
        $query = new PellParticipationQueryHandler($this->records, $authority, $s->transactions, $s->audit);
        return new class ($command, $query) {
            public function __construct(
                private ChangePellParticipationCommandHandler $command,
                private PellParticipationQueryHandler $query,
            ) {
            }

            public function view(): array
            {
                return $this->query->handle(new PellParticipationQuery());
            }

            public function change(int $version, bool $enabled, string $reason): array
            {
                $this->command->handle(new ChangePellParticipationCommand($version, $enabled, $reason));
                return $this->view();
            }
        };
    }

    private function recordPellWork(): void
    {
        // A stream head is what marks recorded Pell work; its events are not needed for this rule.
        $this->sis->sql->insert('sis_history_streams', ['id' => EntityId::generate()->value,
            'stream_type' => 'pell_award', 'aggregate_id' => EntityId::generate()->value, 'version' => 1,
            'head_hash' => str_repeat('0', 64), 'sealed_anchor' => 'fictional']);
    }

    public function testANewInstallationStartsWithPellOffAndAnAdministratorCanTurnItOnAndOff(): void
    {
        $view = $this->service()->view();
        self::assertFalse($view['enabled']);
        self::assertSame(0, $view['version']);
        self::assertFalse($view['recorded']);

        $on = $this->service()->change(0, true, 'Fictional: the institution joined Pell.');
        self::assertTrue($on['enabled']);
        self::assertTrue($this->records->enabled());
        self::assertTrue($on['can_turn_off']);
        $off = $this->service()->change(1, false, 'Fictional: set up by mistake.');
        self::assertFalse($off['enabled']);
        self::assertSame(
            ['Fictional: set up by mistake.', 'Fictional: the institution joined Pell.'],
            array_column($off['changes'], 'reason')
        );
        $changes = $this->sis->sql->rows('sis_pell_participation_changes');
        self::assertCount(2, $changes);
        $actors = array_values(array_unique(array_column($changes, 'actor_id')));
        self::assertSame([$this->sis->access->actor->value], $actors);
    }

    public function testPellStaysOnOnceItsWorkIsRecorded(): void
    {
        $this->service()->change(0, true, 'Fictional: the institution joined Pell.');
        $this->recordPellWork();
        $view = $this->service()->view();
        self::assertTrue($view['recorded']);
        self::assertFalse($view['can_turn_off']);
        try {
            $this->service()->change(1, false, 'Fictional: attempt to turn off.');
            self::fail('Pell was turned off after its work was recorded.');
        } catch (ValidationException $e) {
            self::assertSame('recorded', $e->errors[0]['code']);
        }
        self::assertTrue($this->records->enabled());
        self::assertCount(1, $this->sis->sql->rows('sis_pell_participation_changes'));
    }

    public function testOnlyTheSuperRoleHoldsThePellDuty(): void
    {
        $sql = $this->sis->sql;
        $duty = $sql->rows('sis_access_permissions', ['name' => PellParticipationAuthority::PERMISSION], 1)[0];
        self::assertSame([], $sql->rows('sis_access_role_permissions', ['permission_id' => $duty['id']]));
        self::assertSame([], $sql->rows('sis_access_user_permissions', ['permission_id' => $duty['id']]));
        // Only its own identity edge: no broader duty implies it.
        $edges = $sql->rows('sis_access_implications', ['descendant_id' => $duty['id']]);
        self::assertSame([$duty['id']], array_column($edges, 'ancestor_id'));
    }

    public function testStaleVersionsUnchangedStateShortReasonsAndMissingDutyAreRefused(): void
    {
        try {
            $this->service()->change(0, false, 'Fictional: already off.');
            self::fail('An unchanged state was accepted.');
        } catch (ValidationException $e) {
            self::assertSame('unchanged', $e->errors[0]['code']);
        }
        try {
            $this->service()->change(0, true, 'no');
            self::fail('A short reason was accepted.');
        } catch (ValidationException $e) {
            self::assertSame('reason', $e->errors[0]['field']);
        }
        $this->service()->change(0, true, 'Fictional: the institution joined Pell.');
        $this->expectException(ConcurrentModificationException::class);
        try {
            $this->service()->change(0, false, 'Fictional: stale screen.');
        } finally {
            $this->sis->access->staff = false;
            try {
                $this->service()->view();
                self::fail('The Pell setting was readable without its duty.');
            } catch (AccessDeniedException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheGateAndRoutesFollowTheRecordedDecision(): void
    {
        $actor = EntityId::generate();
        $gate = $this->createStub(Gate::class);
        $gate->method('current')->willReturn((object) ['user_id' => $actor->value]);
        $gate->method('can')->willReturn(true);
        $feature = new PellFeature($this->records);
        $access = new GateStudentAccess($gate, $feature);
        $middleware = new PellEnabledMiddleware($feature);
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new EmptyResponse(204);
            }
        };
        $request = new ServerRequest([], [], '/sis/pell-awards/', 'GET');

        // Shared aid duties are untouched; Pell-only duties are closed to holders and owners while off.
        self::assertSame($actor->value, $access->requirePermission('sis:aid:disburse')->value);
        foreach (['sis:aid:configure', 'sis:aid:exchange:read'] as $duty) {
            $calls = [
                fn() => $access->requirePermission($duty),
                fn() => $access->requireOwnerOrPermission($actor, $duty),
            ];
            foreach ($calls as $call) {
                try {
                    $call();
                    self::fail('A Pell duty was granted while Pell is off: ' . $duty);
                } catch (AccessDeniedException) {
                    self::addToAssertionCount(1);
                }
            }
        }
        try {
            $middleware->process($request, $handler);
            self::fail('A Pell route answered while Pell is off.');
        } catch (NotFoundHttpException) {
            self::addToAssertionCount(1);
        }

        $this->service()->change(0, true, 'Fictional: the institution joined Pell.');
        self::assertSame($actor->value, $access->requirePermission('sis:aid:configure')->value);
        self::assertSame($actor->value, $access->requireOwnerOrPermission($actor, 'sis:aid:exchange:read')->value);
        self::assertSame(204, $middleware->process($request, $handler)->getStatusCode());
    }

    public function testAnInstallationWithRecordedPellWorkUpgradesWithPellOn(): void
    {
        $this->sis->sql->execute('DELETE FROM sis_pell_participation', []);
        $this->recordPellWork();
        $migration = new \CreateSisPellParticipation('1');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new \Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter(
                $this->sis->connection,
                'test_migrations',
            ),
        ]));
        $migration->up();
        self::assertTrue($this->records->enabled());
        self::assertTrue($this->records->participation()->recorded);
        self::assertCount(1, $this->sis->sql->rows('sis_access_permissions', ['name' => 'admin:pell:configure']));
    }

    /** Boots the real application: every Pell and federal exchange route, and only those, is guarded. */
    public function testTheApplicationGuardsExactlyThePellRoutes(): void
    {
        $process = new \Symfony\Component\Process\Process(
            [PHP_BINARY, '-d', 'xdebug.mode=off', dirname(__DIR__) . '/Support/PellRouteGuardChecks.php'],
            dirname(__DIR__, 2),
            ['XDEBUG_MODE' => 'off'],
        );
        $process->setTimeout(60);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    public function testPellOwnsOnlyItsSettingsAndFederalExchangeDuties(): void
    {
        self::assertTrue(PellFeature::owns('sis:aid:configure'));
        self::assertTrue(PellFeature::owns('sis:aid:exchange:submit'));
        $shared = ['sis:aid:read', 'sis:aid:disburse', 'sis:aid:sap:read', 'sis:isir:import', 'admin:pell:configure'];
        foreach ($shared as $p) {
            self::assertFalse(PellFeature::owns($p), $p);
        }
    }
}
