<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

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

    public function run(EntityId $id, bool $apply, bool $preset = false): string
    {
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        return $this->transactions->run(function () use ($id, $apply, $preset, $window): string {
            $table = $preset ? 'sis_admission_checklists' : 'sis_admission_cases';
            $key = [$preset ? 'id' : 'application_id' => $id->value];
            $scope = $preset ? SqlAdmissionCaseworkRepository::PRESET_COPIES
                : SqlAdmissionCaseworkRepository::CASE_COPIES;
            $copyKey = ['id' => $id->value];
            $copy = $this->sql->rows($scope, $copyKey, 1)[0] ?? null;
            $before = $this->sql->rows($table, $key, 1)[0] ?? null;
            if ($before === null && $copy === null) {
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
            $source = $copy === null ? $before : $this->casework->openRecoveryCopy($scope, $id, $copy);
            if (
                ($source[$preset ? 'id' : 'application_id'] ?? null) !== $id->value ||
                ($before !== null && (
                    $source['id'] !== $before['id'] || (int) $source['version'] !== (int) $before['version']
                )) ||
                ($before === null && $this->sql->rows($table, ['id' => $source['id']], 1) !== [])
            ) {
                throw new CorruptHistoryException();
            }
            if ($preset) {
                $definition = $this->casework->retainedPreset($id, $source)['preset'];
                if ($definition->program !== null) {
                    $this->casework->requireProgram($definition->program);
                }
                $routing = ['name' => $definition->name, 'program_id' => $definition->program?->value,
                    'enabled' => (int) $definition->enabled];
            } else {
                $case = $this->casework->retainedCase($id, $source)['case'];
                $routing = ['assigned_to' => $case->assignedTo?->value, 'office' => $case->values['office'],
                    'work_status' => $case->values['work_status'], 'next_due_on' => $case->nextDueOn()];
            }
            $wanted = array_replace($source, $routing);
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
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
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
