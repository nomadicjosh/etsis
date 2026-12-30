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
    private function context(?IsirInbox $provided = null): array
    {
        require_once dirname(__DIR__) . '/Support/IsirFixture.php';
        require_once dirname(__DIR__) . '/Support/PhotoFixture.php';
        require_once dirname(__DIR__) . '/Support/NoRemoteImports.php';
        $f = new IsirFixture();
        $s = $f->sis;
        $inbox = $provided ?? new class implements IsirInbox {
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
            public function extract(string $file, string $reference, int $awardYear): array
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
            \Tests\Support\PhotoFixture::imports($s),
            $s->studentImports(),
            $s->courseHistoryImports(),
            $s->openingBalanceImports(),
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
        $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL.BATCH', 2026);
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
        $job = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL', 2026);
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
            $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL', 2026);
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
        $r = $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL', 2026);
        self::assertSame('needs_attention', $worker->runOne());
        self::assertSame([], $f->sis->sql->rows('sis_isir_applications'));
        $id = new EntityId($r['id']);
        $queue->cancel($id);
        self::assertNull($repo->artifact($id));
    }

    public function testRealParserQueuesAndProcessesBothAwardYearsWithoutCreatingPeopleOrTaxArtifacts(): void
    {
        require_once dirname(__DIR__) . '/Support/FictionalIsirRecords.php';
        $root = sys_get_temp_dir() . '/etsis-multi-year-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $config = \Qubus\Config\Collection::factory([]);
        $config->setConfigKey('isir', ['enabled' => true, 'school_code' => '012345', 'inbox' => $root]);
        $reader = new \Infrastructure\Aid\FixedWidthIsirInbox($config);
        [$f, , $repo, $queue, $worker, $intake] = $this->context($reader);
        $people = count($f->sis->sql->rows('sis_persons'));
        $known = $f::source();
        $known['pell'] = array_fill_keys(['eligible', 'maximum', 'minimum', 'iasg', 'cfh', 'version'], '');
        $f->service->receive($known);
        $existingId = \Domain\Aid\ValueObject\IsirSchema::id($f::source());
        $existing = $f->service->show($existingId);
        try {
            foreach ([2026, 2027] as $year) {
                $file = $root . '/' . $year . '.dat';
                file_put_contents($file, \Tests\Support\FictionalIsirRecords::record($year));
                chmod($file, 0600);
                $r = $intake->queue($f->sis->access->actor, $file, 'FICTIONAL.' . $year, $year);
                self::assertSame('queued', $r['state']);
                $job = new EntityId($r['id']);
                $artifact = $repo->artifact($job);
                self::assertStringNotContainsString('Fictional', $artifact['encrypted_payload']);
                self::assertStringNotContainsString('999001234', $artifact['encrypted_payload']);
                self::assertSame('completed', $worker->runOne());
                self::assertNull($repo->artifact($job));
                self::assertSame($year === 2026 ? 0 : 1, $queue->status($job)['imported']);
                self::assertSame($year === 2026 ? 1 : 0, $queue->status($job)['skipped']);
                $source = $f::source();
                $source['year'] = $year;
                $record = $f->service->show(\Domain\Aid\ValueObject\IsirSchema::id($source));
                $received = $record['state']['transactions'][1];
                self::assertSame($year, $received['year']);
                self::assertSame(-1500, $received['sai']);
                if ($year === 2027) {
                    self::assertSame('2026-08-09T14:34:56-05:00', $received['processed_at']);
                    self::assertEquals(['eligible' => 'Y', 'maximum' => '1', 'minimum' => '',
                        'iasg' => '', 'cfh' => '', 'version' => '1.0'], $received['pell']);
                } else {
                    self::assertArrayNotHasKey('processed_at', $received);
                }
                self::assertStringNotContainsString('FICTIONAL-TAX', json_encode($record, JSON_THROW_ON_ERROR));
            }
            self::assertCount(2, $f->service->page()['items']);
            self::assertSame($existing, $f->service->show($existingId));
            self::assertCount(2, $repo->notices($f->sis->access->actor, false));
            self::assertSame($people, count($f->sis->sql->rows('sis_persons')));
        } finally {
            foreach (glob($root . '/*') as $file) {
                unlink($file);
            }
            rmdir($root);
        }
    }

    public function testAnExtractorCannotSubstituteADifferentYearBeforeStaging(): void
    {
        [$f, $inbox, $repo, $queue, $worker, $intake] = $this->context();
        $inbox->records = [$f::source()];
        try {
            $intake->queue($f->sis->access->actor, '/fictional/private/inbox.dat', 'FICTIONAL', 2027);
            self::fail('A source from a different selected year was staged.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $f->sis->sql->rows('sis_isir_applications'));
            self::assertSame([], $queue->page()['items']);
        }
    }
}
