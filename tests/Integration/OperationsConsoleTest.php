<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\ConsoleOperationsFixture;

final class OperationsConsoleTest extends TestCase
{
    private array $fixtures = [];
    private function fixture(): ConsoleOperationsFixture
    {
        require_once dirname(__DIR__) . '/Support/ConsoleOperationsFixture.php';
        return $this->fixtures[] = new ConsoleOperationsFixture();
    }
    protected function tearDown(): void
    {
        foreach ($this->fixtures as $f) {
            $f->cleanup();
        }
    }
    public function testMaintenanceChangesAreReviewedPrivateAndOriginalRetriesNeverRepeatAnEffect(): void
    {
        $f = $this->fixture();
        $before = \EventStoreFixture::historyDigest($f->sis->sql);
        $review = $f->service->review('maintenance_down', 'Fictional deployment window.', 120);
        self::assertSame('up', $f->maintenance->status()->status);
        self::assertSame([], $f->service->listing()['items']);
        $r = $f->service->execute($review['review_token']);
        self::assertSame('completed', $r['status']);
        self::assertSame('down', $f->maintenance->status()->status);
        self::assertSame(120, $f->maintenance->status()->retryAfter);
        $file = $f->root . '/receipts/' . $r['id'] . '.protected';
        self::assertSame(0600, fileperms($file) & 0777);
        self::assertStringNotContainsString('Fictional deployment', file_get_contents($file));
        $up = $f->service->review('maintenance_up', 'Fictional maintenance completed.');
        $f->service->execute($up['review_token']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 days');
        self::assertSame($r, $f->service->execute($review['review_token']));
        self::assertSame('up', $f->maintenance->status()->status);
        self::assertSame(2, $f->launcher->calls);
        self::assertSame($before, \EventStoreFixture::historyDigest($f->sis->sql));
        self::assertCount(2, $f->service->listing()['items']);
    }
    public function testCurrentSuperRoleAndEnabledAccountAreRequiredEvenWithBroadWorkspaceAccess(): void
    {
        $f = $this->fixture();
        foreach (['disabled_console', 'disabled_account', 'text_role'] as $case) {
            if ($case === 'disabled_account') {
                $f->sis->sql->update('users', ['sign_in_enabled' => 0], ['user_id' => $f->sis->access->actor->value]);
            } elseif ($case === 'text_role') {
                $f->sis->sql->update(
                    'users',
                    ['sign_in_enabled' => 1, 'role' => 'super'],
                    ['user_id' => $f->sis->access->actor->value]
                );
                $f->sis->sql->execute(
                    'DELETE FROM sis_access_user_roles WHERE user_id = ?',
                    [$f->sis->access->actor->value]
                );
            }
            $service = $f->makeService(enabled: $case !== 'disabled_console');
            self::assertFalse($service->available());
            try {
                $service->review('maintenance_down', 'Fictional unauthorized action.');
                self::fail('An unavailable or non-super account opened the console.');
            } catch (AccessDeniedException) {
                self::assertSame('up', $f->maintenance->status()->status);
                self::assertSame(0, $f->launcher->calls);
            }
        }
    }
    public function testAnotherSuperCannotReadOrUseAnOwnersReceiptOrReview(): void
    {
        $f = $this->fixture();
        $review = $f->service->review('documents_verify', 'Fictional backup preparation.');
        $r = $f->service->execute($review['review_token']);
        $other = $f->sis->user();
        $f->grant($other);
        $f->sis->access->actor = $other;
        self::assertSame([], $f->service->listing()['items']);
        foreach (
            [fn() => $f->service->show(new EntityId($r['id'])),
            fn() => $f->service->execute($review['review_token'])] as $work
        ) {
            try {
                $work();
                self::fail('Another account accessed a private operation.');
            } catch (AccessDeniedException) {
                self::assertSame(1, $f->launcher->calls);
            }
        }
    }
    public function testExpiredChangedAndForgedReviewsCannotLaunchAProcess(): void
    {
        foreach (['expired', 'changed', 'forged', 'purpose'] as $case) {
            $f = $this->fixture();
            $review = $f->service->review('maintenance_down', 'Fictional review context.');
            if ($case === 'expired') {
                $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes');
            } elseif ($case === 'changed') {
                $f->maintenance->down();
            } elseif ($case === 'forged') {
                $review['review_token'] .= 'substitution';
            } else {
                $wrong = json_decode(
                    $f->sis->dropCipher->open($review['review_token']),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                );
                $wrong['kind'] = 'another_protected_purpose';
                $review['review_token'] = $f->sis->dropCipher->seal(json_encode($wrong, JSON_THROW_ON_ERROR));
            }
            try {
                $f->service->execute($review['review_token']);
                self::fail('An invalid review started work.');
            } catch (AccessDeniedException | ConcurrentModificationException) {
                self::assertSame(0, $f->launcher->calls);
                self::assertSame([], $f->service->listing()['items']);
            }
        }
    }
    public function testRequiredAuditFailurePreventsAcceptanceAndMaintenanceMutation(): void
    {
        $f = $this->fixture();
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')->willThrowException(
            new \RuntimeException('FICTIONAL.PRIVATE.AUDIT'),
        );
        $service = $f->makeService($audit);
        $review = $service->review('maintenance_down', 'Fictional failed required audit.');
        try {
            $service->execute($review['review_token']);
            self::fail('An unaudited operation was accepted.');
        } catch (\RuntimeException) {
            self::assertSame('up', $f->maintenance->status()->status);
            self::assertSame(0, $f->launcher->calls);
            self::assertSame([], $service->listing()['items']);
        }
    }
    public function testWorkerRechecksRevokedAuthorityAndTheAcceptedContextBeforeChangingAnything(): void
    {
        foreach (['role', 'context'] as $case) {
            $f = $this->fixture();
            $owner = $f->sis->access->actor;
            $review = $f->service->review('maintenance_down', 'Fictional server authority fence.');
            $f->launcher->before = static function () use ($f, $case, $owner): void {
                if ($case === 'role') {
                    $f->sis->sql->execute('DELETE FROM sis_access_user_roles WHERE user_id = ?', [$owner->value]);
                } else {
                    $f->maintenance->down(400);
                }
            };
            try {
                $r = $f->service->execute($review['review_token']);
                self::assertSame('failed', $r['status']);
            } catch (AccessDeniedException) {
                self::assertSame('role', $case);
                $f->grant($owner);
                self::assertSame('failed', $f->service->execute($review['review_token'])['status']);
            }
            self::assertSame($case === 'role' ? 'up' : 'down', $f->maintenance->status()->status);
            self::assertSame(1, $f->launcher->calls);
        }
    }
    public function testAnInterruptedStartedOperationIsUncertainAndNeverAutomaticallyRerun(): void
    {
        $f = $this->fixture();
        $f->launcher->before = static function (EntityId $id) use ($f): void {
            $f->receipts->exclusively(function () use ($f, $id): void {
                $r = $f->receipts->find($id);
                $r['status'] = 'running';
                $f->receipts->save($r);
            });
            throw new \RuntimeException('FICTIONAL.PRIVATE.PROCESS.OUTPUT');
        };
        $review = $f->service->review('maintenance_down', 'Fictional interrupted process.');
        $r = $f->service->execute($review['review_token']);
        self::assertSame('uncertain', $r['status']);
        self::assertStringNotContainsString('PRIVATE', json_encode($r));
        self::assertSame($r, $f->service->execute($review['review_token']));
        self::assertSame(1, $f->launcher->calls);
    }
    public function testMaximumUnicodeReasonFitsTheProtectedReviewAndRoundTripsExactly(): void
    {
        $f = $this->fixture();
        $reason = str_repeat("\u{1F642}", 500);
        $review = $f->service->review('documents_verify', $reason);
        self::assertLessThanOrEqual(8192, strlen($review['review_token']));
        $r = $f->service->execute($review['review_token']);
        self::assertSame('completed', $r['status']);
        self::assertSame($reason, $r['reason']);
    }

    public function testClosedCatalogAndBoundedReviewFieldsNeverReachTheRunner(): void
    {
        $f = $this->fixture();
        foreach (
            [['history_verify; echo PRIVATE', 'Fictional purpose.', 300],
            ['maintenance_down', '', 300], ['maintenance_down', str_repeat('x', 501), 300],
            ['maintenance_down', 'Fictional purpose.', 29], ['maintenance_up', 'Fictional purpose.', 600]] as $args
        ) {
            try {
                $f->service->review(...$args);
                self::fail('Arbitrary operation text or invalid bounds were accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $f->launcher->calls);
            }
        }
    }

    public function testLateRequiredAuditFailureAndLostRunningReceiptCannotRepeatMaintenance(): void
    {
        $f = $this->fixture();
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method('record')->willThrowException(
            new \RuntimeException('PRIVATE.START.ERROR'),
        );
        $f->launcher->worker = $f->makeWorker($audit);
        $review = $f->service->review('maintenance_down', 'Fictional final start audit.');
        $r = $f->service->execute($review['review_token']);
        self::assertSame('failed', $r['status']);
        self::assertSame('up', $f->maintenance->status()->status);
        self::assertStringNotContainsString('PRIVATE.START', json_encode($r));
        $f->receipts->exclusively(function () use ($f, $r): void {
            $stored = $f->receipts->find(new EntityId($r['id']));
            $stored['status'] = 'running';
            $stored['result'] = null;
            $f->receipts->save($stored);
        });
        $f->sis->clock->time = $f->sis->clock->time->modify('+2 minutes');
        self::assertSame('uncertain', $f->service->show(new EntityId($r['id']))['status']);
        self::assertSame('uncertain', $f->service->execute($review['review_token'])['status']);
        self::assertSame(1, $f->launcher->calls);
    }

    public function testRealHistoryBatchesUsePrivateServerContinuationsAndPreserveEveryOriginalFact(): void
    {
        $f = $this->fixture();
        $stream = $f->history->stream(140);
        $before = \EventStoreFixture::historyDigest($f->sis->sql);
        $previous = null;
        $events = 0;
        for ($batch = 0; $batch < 8; $batch++) {
            $review = $f->service->review('history_verify', 'Fictional bounded inventory.', previous: $previous);
            $r = $f->service->execute($review['review_token']);
            self::assertSame('completed', $r['status']);
            self::assertArrayNotHasKey('next_cursor', $r['result']);
            self::assertStringNotContainsString($stream->aggregateId->__toString(), json_encode($r));
            $events += $r['result']['events_checked'];
            if (!$r['can_continue']) {
                break;
            }
            $previous = new EntityId($r['id']);
        }
        self::assertFalse($r['can_continue']);
        self::assertSame(140, $events);
        self::assertSame($before, \EventStoreFixture::historyDigest($f->sis->sql));
    }

    public function testExecutedReadBackMatchesTheExecutionForItsOwnerAndLaunchesNothing(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = $this->fixture();
        $buses = new \ServiceBuses($f->service);
        $review = $buses->queries()->execute(new \Domain\Workspace\Query\ReviewConsoleOperationQuery(
            'documents_verify',
            'Fictional bus read-back.',
            300,
        ));
        $read = new \Domain\Workspace\Query\ExecutedConsoleOperationQuery($review['review_token']);
        try {
            $buses->queries()->execute($read);
            self::fail('An unexecuted review was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertSame(0, $f->launcher->calls);
        }
        $buses->commands()->execute(
            new \Domain\Workspace\Command\ExecuteConsoleOperationCommand($review['review_token']),
        );
        $files = glob($f->root . '/receipts/*') ?: [];
        $audit = $f->sis->sql->fetch('SELECT COUNT(*) AS c FROM sis_audit')[0]['c'];
        $r = $buses->queries()->execute($read);
        self::assertSame($r, $f->service->execute($review['review_token']));
        self::assertSame(1, $f->launcher->calls);
        self::assertStringNotContainsString($review['review_token'], json_encode($r, JSON_THROW_ON_ERROR));
        $buses->queries()->execute($read);
        self::assertSame($files, glob($f->root . '/receipts/*') ?: []);
        self::assertSame($audit, $f->sis->sql->fetch('SELECT COUNT(*) AS c FROM sis_audit')[0]['c']);
        $other = $f->sis->user();
        $f->grant($other);
        $f->sis->access->actor = $other;
        $this->expectException(AccessDeniedException::class);
        $buses->queries()->execute($read);
    }
}
