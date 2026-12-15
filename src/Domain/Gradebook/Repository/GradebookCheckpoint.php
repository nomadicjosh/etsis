<?php

declare(strict_types=1);

namespace Domain\Gradebook\Repository;

interface GradebookCheckpoint
{
    public function capture(string $path, string $keyPath, string $scope, int $rowLimit): void;

    public function matches(string $path, string $keyPath, string $scope, int $rowLimit): bool;
}
