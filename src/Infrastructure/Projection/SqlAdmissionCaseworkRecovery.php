<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdmissionCaseworkRecovery
{
    public function __construct(
        private SqlRecords $sql,
        private SqlAdmissionCaseworkRepository $casework,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(
        EntityId $id,
        bool $apply,
        bool $preset = false,
        bool $rebuildCopy = false,
        bool $repairVersion = false,
    ): string {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($id, $apply, $preset, $window, $rebuildCopy, $repairVersion): string {
            $table = $preset ? 'sis_admission_checklists' : 'sis_admission_cases';
            $key = [$preset ? 'id' : 'application_id' => $id->value];
            $scope = $preset ? SqlAdmissionCaseworkRepository::PRESET_COPIES
                : SqlAdmissionCaseworkRepository::CASE_COPIES;
            $copyKey = ['id' => $id->value];
            $copy = $this->sql->rows($scope, $copyKey, 1)[0] ?? null;
            $before = $this->sql->rows($table, $key, 1)[0] ?? null;
            if ($before === null && ($copy === null || $rebuildCopy)) {
                return 'not_found';
            }
            if (!$preset && $this->sql->rows('sis_applications', $copyKey, 1) === []) {
                throw new CorruptHistoryException();
            }
            if ($apply) {
                if (!$preset) {
                    $this->sql->lock('sis_applications', $id->value, 'id');
                }
                if ($before !== null) {
                    $this->sql->lock($table, $before['id'], 'version');
                }
                if (
                    ($this->sql->rows($table, $key, 1)[0] ?? null) !== $before ||
                    ($this->sql->rows($scope, $copyKey, 1)[0] ?? null) !== $copy
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $source = $copy === null || $rebuildCopy ? $before : $this->casework->openRecoveryCopy($scope, $id, $copy);
            if (
                ($source[$preset ? 'id' : 'application_id'] ?? null) !== $id->value ||
                ($before !== null && $source['id'] !== $before['id']) ||
                ($before === null && $this->sql->rows($table, ['id' => $source['id']], 1) !== [])
            ) {
                throw new CorruptHistoryException();
            }
            $recoverLiveVersion = $repairVersion && ($copy === null || $rebuildCopy);
            if ($preset) {
                $definition = $this->casework->retainedPreset($id, $source, !$recoverLiveVersion)['preset'];
                $source['version'] = $definition->version;
                if ($definition->program !== null) {
                    $this->casework->requireProgram($definition->program);
                }
                $routing = ['name' => $definition->name, 'program_id' => $definition->program?->value,
                    'enabled' => (int) $definition->enabled];
            } else {
                $case = $this->casework->retainedCase($id, $source, !$recoverLiveVersion)['case'];
                $source['version'] = $case->version;
                $routing = ['assigned_to' => $case->assignedTo?->value, 'office' => $case->values['office'],
                    'work_status' => $case->values['work_status'], 'next_due_on' => $case->nextDueOn()];
            }
            $this->verifySaveAudit($id, $preset, $source);
            if ($before !== null && (int) $source['version'] !== (int) $before['version']) {
                if (!$repairVersion) {
                    throw new CorruptHistoryException();
                }
                $this->assertNoConflictingPayload($id, $preset, $before, $source);
            }
            $wanted = array_replace($source, $routing);
            if ($rebuildCopy) {
                if (!$repairVersion && !$this->same($before, $wanted)) {
                    throw new CorruptHistoryException();
                }
                $readable = null;
                if ($copy !== null) {
                    try {
                        $readable = $this->casework->openRecoveryCopy($scope, $id, $copy);
                    } catch (WrongKeyOrModifiedCiphertextException) {
                        // The live envelope and save audits have already been verified.
                    }
                }
                if ($readable !== null && !$this->same($readable, $wanted)) {
                    throw new CorruptHistoryException();
                }
                if ($readable === null) {
                    if ($apply) {
                        $this->casework->rebuildRecoveryCopy($scope, $id, $wanted, $copy);
                        $copy = $this->sql->rows($scope, $copyKey, 1)[0] ?? throw new ConcurrentModificationException();
                        if (!$this->same($this->casework->openRecoveryCopy($scope, $id, $copy), $wanted)) {
                            throw new ConcurrentModificationException();
                        }
                    }
                    $status = $apply ? 'applied' : 'needs_reconciliation';
                }
            }
            $changed = !$this->same($before, $wanted);
            if ($apply && $changed) {
                if ($before === null) {
                    $this->sql->insert($table, $wanted);
                } elseif ($this->sql->update($table, $wanted, ['id' => $before['id']]) !== 1) {
                    throw new ConcurrentModificationException();
                }
            }
            $after = $this->sql->rows($table, $key, 1)[0] ?? null;
            if (
                ($apply ? !$this->same($after, $wanted) : $after !== $before) ||
                ($this->sql->rows($scope, $copyKey, 1)[0] ?? null) !== $copy ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $status ?? ($changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready');
        });
    }

    private function assertNoConflictingPayload(EntityId $id, bool $preset, array $live, array $source): void
    {
        $column = $preset ? 'encrypted_definition' : 'encrypted_payload';
        if ($live[$column] === $source[$column]) {
            return;
        }
        $live['version'] = $source['version'];
        try {
            if ($preset) {
                $this->casework->retainedPreset($id, $live);
            } else {
                $this->casework->retainedCase($id, $live);
            }
        } catch (WrongKeyOrModifiedCiphertextException) {
            return;
        }
        throw new CorruptHistoryException();
    }

    private function verifySaveAudit(EntityId $id, bool $preset, array $row): void
    {
        $q = $this->sql->quote(...);
        $actor = $q('actor_id');
        $count = $q('save_count');
        $latest = $q('latest_at');
        $other = $q('latest_other_actor_at');
        $audit = $this->sql->fetch(
            "SELECT SUM($count) AS $count, MAX($latest) AS $latest, "
            . "MAX(CASE WHEN $actor <> ? THEN $latest END) AS $other FROM ("
            . "SELECT $actor, COUNT(*) AS $count, MAX(" . $q('recorded_at') . ") AS $latest FROM "
            . $q('sis_audit') . ' WHERE ' . $q('subject_id') . ' = ? AND ' . $q('action')
            . " = ? GROUP BY $actor) audit_by_actor",
            [
                $row['updated_by'],
                $id->value,
                $preset ? 'admissions.checklist_preset_updated' : 'admissions.casework_updated',
            ],
            1,
        )[0];
        if (
            $audit['latest_at'] === null || (int) $audit['save_count'] !== (int) $row['version'] ||
            $audit['latest_other_actor_at'] === $audit['latest_at']
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function same(?array $row, array $wanted): bool
    {
        if ($row === null) {
            return false;
        }
        foreach (array_intersect_key($wanted, ['version' => true, 'enabled' => true]) as $key => $value) {
            $row[$key] = (int) $row[$key];
            $wanted[$key] = (int) $value;
        }
        return array_replace($wanted, $row) === $wanted && count($row) === count($wanted);
    }
}
