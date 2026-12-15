<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use Infrastructure\EventSourcing\ProtectedEventCodec;
use InvalidArgumentException;
use RuntimeException;

final readonly class OrderedRowInventory
{
    public function __construct(private SqlRecords $sql)
    {
    }

    /** @param array<string, string> $tables Fixed application-owned names keyed by inventory label. */
    public function fingerprint(array $tables, int $rowLimit): array
    {
        if ($rowLimit < 1 || $rowLimit > 10000) {
            throw new InvalidArgumentException('Use an inventory row limit from 1 through 10000.');
        }
        $hash = hash_init('sha256');
        $counts = array_fill_keys(array_keys($tables), 0);
        $rowsSeen = $bytes = 0;
        $deadline = hrtime(true) + 5_000_000_000;
        foreach ($tables as $kind => $name) {
            $table = $this->sql->quote($name);
            $id = $this->sql->quote('id');
            hash_update($hash, $kind . "\n");
            $after = null;
            do {
                $rows = $this->sql->fetch(
                    'SELECT * FROM ' . $table . ($after === null ? '' : ' WHERE ' . $id . ' > ?') . ' ORDER BY ' . $id,
                    $after === null ? [] : [$after],
                    min(10, $rowLimit - $rowsSeen + 1),
                );
                foreach ($rows as $row) {
                    if (++$rowsSeen > $rowLimit || hrtime(true) >= $deadline) {
                        throw new RuntimeException('The complete inventory exceeds its row or time allowance.');
                    }
                    // Normalize PDO scalar representations; ciphertext and all persisted columns remain exact.
                    $values = [];
                    foreach ($row as $column => $value) {
                        if ($value !== null && !is_scalar($value)) {
                            throw new RuntimeException('The inventory driver representation is unsupported.');
                        }
                        $values[$column] = $value === null ? null : (string) $value;
                    }
                    $content = ProtectedEventCodec::canonical($values) . "\n";
                    $bytes += strlen($content);
                    if ($bytes > 16777216) {
                        throw new RuntimeException('The complete inventory exceeds its byte allowance.');
                    }
                    hash_update($hash, $content);
                    $counts[$kind]++;
                    $after = $row['id'];
                }
            } while ($rows !== []);
        }
        return [...$counts, 'digest' => hash_final($hash)];
    }
}
