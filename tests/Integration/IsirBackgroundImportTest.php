<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\Service\IsirInbox;
use Domain\Aid\Service\IsirService;
use Domain\Import\Service\ImportQueueService;
use Domain\Import\Service\ImportWorker;
use Domain\Import\Service\PersonImportService;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\IsirIntake;
use Infrastructure\Import\IsirImportProcessor;
use Infrastructure\Import\LeaguePersonCsvMapper;
use Infrastructure\Import\ReviewedImportBatchProcessor;
use Infrastructure\Persistence\Repository\SqlImportQueueRepository;
use Infrastructure\Persistence\Repository\SqlPersonImportRepository;
use Infrastructure\Security\SqlLoginAccountStateReader;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;

final class IsirBackgroundImportTest extends TestCase
{
    private function context(): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        require_once dirname(__DIR__) . '/Support/PhotoFixture.php';
        require_once dirname(__DIR__) . '/Support/NoRemoteImports.php';
        $f = new IsirFixture();
        $s = $f->sis;
        $inbox = new class implements IsirInbox {
            public array $records = [];
            public bool $enabled = true;
            public function authorize(): void
            {
                if (!$this->enabled) {
                    throw new \RuntimeException('Fictional intake is disabled.');
                }
            }
            public function admit(array $source): void
            {
                $this->authorize();
            }
            public function extract(string $file, string $reference): array
            {
                return $this->records;
            }
        };
        $accounts = new SqlLoginAccountStateReader($s->sql);
        $people = new PersonImportService(
            new LeaguePersonCsvMapper(),
            new SqlPersonImportRepository($s->sql, $s->admissions),
            $s->registrationService(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock
        );
        $ordinary = new ReviewedImportBatchProcessor(
            $s->imports(),
            $people,
            $f->roles,
            $accounts,
            \Tests\Support\PhotoFixture::imports($s)
        );
        $processor = new IsirImportProcessor($ordinary, $f->service, $f->roles, $accounts, $inbox);
        $repo = new SqlImportQueueRepository($s->sql);
        $queue = new ImportQueueService($repo, $s->access, $s->transactions, $s->audit, $s->dropCipher, $s->clock);
        $worker = new ImportWorker(
            $repo,
            $processor,
            $f->roles,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock,
            new \Tests\Support\NoRemoteImports()
        );
        $intake = new IsirIntake($inbox, $queue, $f->roles, $accounts);
        return [$f, $inbox, $repo, $queue, $worker, $intake, $processor];
    }

    public function testServerIntakeQueuesEncryptedMinimizedRecordsAndWorkerFinishesWithExistingNotice(): void
    {
        [$f, $inbox, $repo, $queue, $worker, $intake] = $this->context();
        $inbox->records = array_map($f::source(...), range(1, 21));
        $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL.BATCH');
        $id = new EntityId($r['id']);
        self::assertSame('queued', $r['state']);
        self::assertSame([], $f->sis->sql->rows('sis_isir_applications'));
        $artifact = $repo->artifact($id);
        self::assertStringNotContainsString('Fictional', $artifact['encrypted_payload']);
        self::assertStringNotContainsString('2005-03-19', $artifact['encrypted_payload']);
        self::assertStringNotContainsString('fictional/private', json_encode($repo->job($id), JSON_THROW_ON_ERROR));
        self::assertSame('processed', $worker->runOne());
        self::assertSame(20, $queue->status($id)['processed']);
        self::assertSame('completed', $worker->runOne());
        self::assertSame(21, $queue->status($id)['imported']);
        self::assertNull($repo->artifact($id));
        self::assertCount(1, $repo->notices($f->sis->access->actor, false));
        self::assertSame('idle', $worker->runOne());
        self::assertCount(21, $f->service->show(\Domain\Aid\ValueObject\IsirSchema::id($f::source()))['history']);
    }

    public function testCancellationStopsUnprocessedRowsAndKeepsGenuineAcceptedHistory(): void
    {
        [$f, $inbox, $repo, $queue, $worker, $intake] = $this->context();
        $inbox->records = array_map($f::source(...), range(1, 21));
        $job = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL');
        $id = new EntityId($job['id']);
        self::assertSame('processed', $worker->runOne());
        $queue->cancel($id);
        self::assertSame('cancelled', $repo->job($id)['state']);
        self::assertNull($repo->artifact($id));
        self::assertSame('idle', $worker->runOne());
        self::assertCount(20, $f->service->show(\Domain\Aid\ValueObject\IsirSchema::id($f::source()))['history']);
    }

    public function testPolicyLossOrDutyLossBeforeExecutionPostsNoSourceEvents(): void
    {
        foreach (['policy', 'duty'] as $loss) {
            [$f, $inbox, $repo, $queue, $worker, $intake] = $this->context();
            $inbox->records = [$f::source()];
            $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL');
            if ($loss === 'policy') {
                $inbox->enabled = false;
            } else {
                $p = $f->sis->sql->one('sis_access_permissions', ['name' => IsirService::IMPORT]);
                $f->roles->assign(
                    \Domain\Access\Enum\GrantKind::UserPermission,
                    $f->sis->access->actor,
                    new EntityId($p['id']),
                    false
                );
            }
            self::assertSame('needs_attention', $worker->runOne());
            self::assertSame(0, (int) $repo->job(new EntityId($r['id']))['processed']);
            self::assertSame([], $f->sis->sql->rows('sis_isir_applications'));
            self::assertCount(1, $repo->notices($f->sis->access->actor, false));
        }
    }

    public function testAConflictingBatchRollsBackAllRowsInItsChunkAndCanBeCancelled(): void
    {
        [$f, $inbox, $repo, $queue, $worker, $intake] = $this->context();
        $changed = $f::source();
        $changed['sai'] = 100;
        $inbox->records = [$f::source(), $changed];
        $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL');
        self::assertSame('needs_attention', $worker->runOne());
        self::assertSame([], $f->sis->sql->rows('sis_isir_applications'));
        $id = new EntityId($r['id']);
        $queue->cancel($id);
        self::assertNull($repo->artifact($id));
    }
}
