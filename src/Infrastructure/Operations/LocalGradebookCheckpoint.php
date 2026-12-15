<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Closure;
use Domain\Gradebook\Repository\GradebookCheckpoint;
use Infrastructure\Persistence\OrderedRowInventory;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use Qubus\Config\ConfigContainer;
use RuntimeException;

/** Working records are independent of the protected academic journal. Never reconstruct a mark here. */
final readonly class LocalGradebookCheckpoint implements GradebookCheckpoint
{
    use PrivateCheckpointFiles;

    private const string PURPOSE = 'gradebook.working.v1';

    /** @param Closure(): SqlRecords $records */
    public function __construct(
        private ConfigContainer $config,
        private string $publicDirectory,
        private Closure $records,
    ) {
    }

    public function capture(string $path, string $keyPath, string $scope, int $rowLimit): void
    {
        $this->seal($path, $keyPath, $this->snapshot($scope, $rowLimit));
    }

    public function matches(string $path, string $keyPath, string $scope, int $rowLimit): bool
    {
        $saved = $this->unseal($path, $keyPath);
        if (($saved['scope'] ?? null) !== $scope) {
            return false;
        }
        $current = $this->snapshot($scope, $rowLimit);
        if (!is_string($saved['digest'] ?? null) || $current['counts'] !== ($saved['counts'] ?? null)) {
            return false;
        }
        return hash_equals($current['digest'], $saved['digest']);
    }

    private function snapshot(string $scope, int $rowLimit): array
    {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:-]{0,63}$/D', $scope) !== 1) {
            throw new InvalidArgumentException('Use a stable installation scope.');
        }
        $sql = ($this->records)();
        $inventory = new OrderedRowInventory($sql);
        $read = static function () use ($sql, $inventory, $rowLimit): array {
            $tables = ['assignments' => 'sis_assignments', 'calculations' => 'sis_gradebook_calculations'];
            foreach (['attendance', 'scores'] as $kind) {
                $table = 'sis_' . $kind;
                // A legacy or interrupted upgrade must fail even if the source has no rows.
                $sql->fetch(
                    'SELECT m.' . $sql->quote('enrollment_id') . ' FROM ' . $sql->quote($table) . ' m WHERE 1=0',
                );
                $tables[$kind] = $table;
                if ($sql->tableExists($table . '_unassigned')) {
                    $tables[$kind . '_unassigned'] = $table . '_unassigned';
                }
            }
            return $inventory->fingerprint($tables, $rowLimit);
        };
        $counts = $read();
        if ($counts !== $read()) {
            throw new RuntimeException('Working records changed during the comparison.');
        }
        $digest = $counts['digest'];
        unset($counts['digest']);
        ksort($counts, SORT_STRING);
        return ['scope' => $scope, 'counts' => $counts, 'digest' => $digest];
    }
}
