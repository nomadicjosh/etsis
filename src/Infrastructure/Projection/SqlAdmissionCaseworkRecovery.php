<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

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
            $before = $this->sql->rows($table, $key, 1)[0] ?? null;
            if ($before === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->sql->lock($table, $before['id'], 'version');
                if (($this->sql->rows($table, $key, 1)[0] ?? null) !== $before) {
                    throw new ConcurrentModificationException();
                }
            }
            if ($preset) {
                $definition = $this->casework->retainedPreset($id, $before)['preset'];
                $wanted = ['name' => $definition->name, 'program_id' => $definition->program?->value,
                    'enabled' => (int) $definition->enabled];
            } else {
                $case = $this->casework->retainedCase($id, $before)['case'];
                $wanted = ['assigned_to' => $case->assignedTo?->value, 'office' => $case->values['office'],
                    'work_status' => $case->values['work_status'], 'next_due_on' => $case->nextDueOn()];
            }
            $actual = array_intersect_key($before, $wanted);
            if ($preset) {
                $actual['enabled'] = (int) $actual['enabled'];
            }
            $changed = array_replace($wanted, $actual) !== $wanted;
            if ($apply && $changed && $this->sql->update($table, $wanted, ['id' => $before['id']]) !== 1) {
                throw new ConcurrentModificationException();
            }
            $after = $this->sql->rows($table, $key, 1)[0] ?? null;
            if (
                ($apply && $changed && ($after === null || $after != array_replace($before, $wanted))) ||
                ((!$apply || !$changed) && $after !== $before) ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }
}
