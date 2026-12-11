<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\Exception\ConcurrentModificationException;
use Infrastructure\Persistence\SqlRecords;

/** Applies a caller-verified plan inside its existing recovery transaction. */
final readonly class SqlProjectionRowRepair
{
    public function __construct(private SqlRecords $sql, private SqlProjectionRecoveryEvidence $evidence)
    {
    }

    public function changed(array $plan): bool
    {
        foreach ($plan as $item) {
            if (!$this->same($item['before'], $item['wanted'])) {
                return true;
            }
        }
        return false;
    }

    public function apply(array $plan): void
    {
        foreach ($plan as $table => $item) {
            $before = $item['before'];
            $wanted = $item['wanted'];
            $id = $wanted['id'];
            if ($this->evidence->row($table, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($before === null) {
                $this->sql->insert($table, $wanted);
            } elseif (!$this->same($before, $wanted) && $this->sql->update($table, $wanted, ['id' => $id]) !== 1) {
                throw new ConcurrentModificationException();
            }
            if (!$this->same($this->evidence->row($table, $id), $wanted)) {
                throw new ConcurrentModificationException();
            }
        }
    }

    private function same(?array $actual, array $wanted): bool
    {
        if ($actual === null || count($actual) !== count($wanted)) {
            return false;
        }
        foreach ($wanted as $key => $value) {
            if (is_int($value) ? (string) $value !== (string) $actual[$key] : $value !== $actual[$key]) {
                return false;
            }
        }
        return true;
    }
}
