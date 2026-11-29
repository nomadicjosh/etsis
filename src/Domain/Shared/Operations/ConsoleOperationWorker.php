<?php

declare(strict_types=1);

namespace Domain\Shared\Operations;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Service\AdmissionDocumentArchive;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\EventSourcing\HistoricalIntegrityVerifier;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

/** Server-only execution. No session impersonation, shell arguments, output collector or event replay. */
final readonly class ConsoleOperationWorker
{
    public function __construct(
        private ConsolePolicy $policy,
        private ConsoleReceiptStorage $receipts,
        private MaintenanceMode $maintenance,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private HistoricalIntegrityVerifier $history,
        private AdmissionDocumentArchive $documents,
    ) {
    }

    private function authorize(EntityId $actor): void
    {
        if (
            !$this->policy->enabled || !$this->permissions->isSuper($actor->value)
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
        ) {
            throw new AccessDeniedException();
        }
    }

    public function run(EntityId $id): bool
    {
        if (!$this->policy->enabled) {
            throw new AccessDeniedException();
        }
        return $this->receipts->exclusively(function () use ($id): bool {
            $r = $this->receipts->find($id);
            if ($r === null) {
                throw new AccessDeniedException();
            }
            if ($r['status'] !== 'prepared') {
                return $r['status'] === 'completed';
            }
            $started = false;
            try {
                $actor = new EntityId($r['actor']);
                $this->authorize($actor);
                if (
                    ($r['kind'] ?? null) !== 'browser_operation'
                    || !in_array($r['action'], ConsolePolicy::ACTIONS, true)
                ) {
                    throw new AccessDeniedException();
                }
                $age = $this->clock->now()->getTimestamp() - $r['created_at'];
                if (
                    $age < 0 || $age >= 1200
                    || $r['revision'] !== ConsolePolicy::revision($this->maintenance->status())
                ) {
                    throw new AccessDeniedException();
                }
                $r['status'] = 'running';
                $this->receipts->save($r);
                $cursor = null;
                if ($r['previous'] !== null) {
                    $previous = $this->receipts->find(new EntityId($r['previous']));
                    if (
                        $previous === null || $previous['actor'] !== $r['actor']
                        || $r['action'] !== 'history_verify' || !ConsolePolicy::describe($previous)['can_continue']
                    ) {
                        throw new AccessDeniedException();
                    }
                    $cursor = $previous['result']['next_cursor'];
                }
                $this->transactions->run(function () use ($actor, $id, &$r, &$started): void {
                    $this->permissions->lock();
                    $this->authorize($actor);
                    $this->audit->record($actor, 'operations.console_started', $id);
                    $this->authorize($actor);
                    if (in_array($r['action'], ['maintenance_down', 'maintenance_up'], true)) {
                        $started = true;
                        $s = $r['action'] === 'maintenance_down'
                            ? $this->maintenance->down($r['retry_after'], $r['revision'])
                            : $this->maintenance->up($r['revision']);
                        $r['result'] = ['status' => $s->status, 'retry_after' => $s->retryAfter];
                    }
                });
                if ($r['action'] === 'history_verify') {
                    $this->authorize($actor);
                    $r['result'] = $this->history->verify($cursor, 1, 100)->describe();
                } elseif ($r['action'] === 'documents_verify') {
                    $this->authorize($actor);
                    $this->documents->assertBackupReady(new BackupBudget(3, 67108864, 1000));
                    $r['result'] = ['status' => 'ready'];
                }
                $r['status'] = 'completed';
                $this->receipts->save($r);
                return true;
            } catch (Throwable $error) {
                $r['status'] = $started && !($error instanceof \Domain\Shared\Exception\ConcurrentModificationException)
                    ? 'uncertain' : 'failed';
                $r['result'] = ['status' => 'not_verified'];
                $this->receipts->save($r);
                return false;
            }
        });
    }
    public function __debugInfo(): array
    {
        return ['operations' => '[private reviewed server operations]'];
    }
}
