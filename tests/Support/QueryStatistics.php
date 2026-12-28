<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOStatement;

/** Counts prepared statement executions by statement text; the text never carries bound values. */
final class QueryStatistics extends PDOStatement
{
    public static int $count = 0;
    /** @var array<string, array{0:int,1:float}> */
    public static array $byText = [];

    protected function __construct()
    {
    }

    public static function install(PDO $pdo): void
    {
        $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [self::class, []]);
    }

    public static function reset(): void
    {
        self::$count = 0;
        self::$byText = [];
    }

    public function execute(?array $params = null): bool
    {
        $start = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            ++self::$count;
            $key = substr(preg_replace('/\s+/', ' ', $this->queryString) ?? "", 0, 160);
            self::$byText[$key][0] = (self::$byText[$key][0] ?? 0) + 1;
            self::$byText[$key][1] = (self::$byText[$key][1] ?? 0.0) + (hrtime(true) - $start) / 1e9;
        }
    }

    public static function seconds(): float
    {
        return array_sum(array_column(self::$byText, 1));
    }

    /** @return list<string> */
    public static function top(int $limit): array
    {
        $rows = self::$byText;
        uasort($rows, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
        $lines = [];
        foreach (array_slice($rows, 0, $limit, true) as $text => [$count, $seconds]) {
            $lines[] = $count . "x " . round($seconds, 2) . "s " . $text;
        }
        return $lines;
    }
}
