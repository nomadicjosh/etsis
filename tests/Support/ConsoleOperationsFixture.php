<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Operations\ConsoleLauncher;
use Domain\Shared\Operations\ConsoleOperationService;
use Domain\Shared\Operations\ConsoleOperationWorker;
use Domain\Shared\Operations\ConsolePolicy;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Operations\FileMaintenanceMode;
use Infrastructure\Operations\PrivateConsoleReceipts;
use Infrastructure\Persistence\Repository\SqlAccessRepository;

final class ConsoleOperationsFixture
{
    public \HistoryVerificationFixture $history;
    public \SisFixture $sis;
    public string $root;
    public PrivateConsoleReceipts $receipts;
    public FileMaintenanceMode $maintenance;
    public SqlAccessRepository $permissions;
    public ConsoleLauncher $launcher;
    public ConsoleOperationWorker $worker;
    public ConsoleOperationService $service;

    public function __construct()
    {
        require_once __DIR__ . '/HistoryVerificationFixture.php';
        $this->history = new \HistoryVerificationFixture();
        $this->sis = $s = $this->history->sis;
        $this->root = '/tmp/etsis-operation-test-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        $this->receipts = new PrivateConsoleReceipts($s->dropCipher, $this->root . '/receipts');
        $this->maintenance = new FileMaintenanceMode($this->root . '/maintenance', $s->clock);
        $this->permissions = new SqlAccessRepository($s->sql);
        $this->grant($s->access->actor);
        $this->launcher = new class implements ConsoleLauncher {
            public int $calls = 0;
            public ?ConsoleOperationWorker $worker = null;
            public ?\Closure $before = null;
            public function ready(): bool
            {
                return true;
            }
            public function launch(EntityId $operation): void
            {
                $this->calls++;
                ($this->before ?? static fn() => null)($operation);
                $this->worker->run($operation);
            }
        };
        $this->worker = $this->makeWorker();
        $this->launcher->worker = $this->worker;
        $this->service = $this->makeService();
    }

    public function grant(EntityId $actor): void
    {
        $role = $this->sis->sql->one('sis_access_roles', ['name' => 'super', 'is_system' => 1]);
        $this->sis->sql->insert('sis_access_user_roles', [
            'id' => EntityId::generate()->value, 'role_id' => $role['id'], 'user_id' => $actor->value,
        ]);
    }

    public function makeWorker(?AuditTrail $audit = null): ConsoleOperationWorker
    {
        $s = $this->sis;
        return new ConsoleOperationWorker(
            new ConsolePolicy(true),
            $this->receipts,
            $this->maintenance,
            $this->permissions,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $this->history->verifier,
            new PrivateAdmissionDocumentStorage($s->dropCipher, $this->root . '/documents')
        );
    }

    public function makeService(?AuditTrail $audit = null, bool $enabled = true): ConsoleOperationService
    {
        $s = $this->sis;
        return new ConsoleOperationService(
            new ConsolePolicy($enabled),
            $this->receipts,
            $this->launcher,
            $this->maintenance,
            $this->permissions,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $s->clock
        );
    }

    public function cleanup(): void
    {
        foreach (
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $this->root,
                \FilesystemIterator::SKIP_DOTS
            ), \RecursiveIteratorIterator::CHILD_FIRST) as $entry
        ) {
            if ($entry->isLink() || !$entry->isDir()) {
                unlink($entry->getPathname());
            } else {
                rmdir($entry->getPathname());
            }
        }
        rmdir($this->root);
    }
}
