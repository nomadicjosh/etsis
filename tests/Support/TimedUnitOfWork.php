<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Domain\Shared\Persistence\UnitOfWork;

/** Times each section transaction of a run and counts the statements it executes. */
final class TimedUnitOfWork implements UnitOfWork
{
    /** @var list<float> */
    public array $durations = [];
    /** @var list<int> */
    public array $queries = [];

    public function __construct(private readonly UnitOfWork $inner)
    {
    }

    public function run(Closure $operation): mixed
    {
        $count = QueryStatistics::$count;
        $start = hrtime(true);
        try {
            return $this->inner->run($operation);
        } finally {
            $this->durations[] = (hrtime(true) - $start) / 1e9;
            $this->queries[] = QueryStatistics::$count - $count;
        }
    }
}
