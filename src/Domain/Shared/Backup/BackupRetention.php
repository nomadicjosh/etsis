<?php

declare(strict_types=1);

namespace Domain\Shared\Backup;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Grandfather-father-son selection over complete bundles: the newest bundle of each of the latest N days, ISO weeks
 * and months (UTC) is kept, the newest bundle always, and held bundles never leave. Whole bundles only.
 */
final readonly class BackupRetention
{
    public function __construct(
        public int $daily = 7,
        public int $weekly = 4,
        public int $monthly = 12,
    ) {
        if (
            $daily < 0 || $daily > 1000 || $weekly < 0 || $weekly > 520 ||
            $monthly < 0 || $monthly > 600 || $daily + $weekly + $monthly < 1
        ) {
            throw new \InvalidArgumentException("Use bounded backup retention counts.");
        }
    }

    /**
     * @param list<array{bundle:string,time:DateTimeImmutable,held:bool}> $complete
     * @return list<string> bundles to keep
     */
    public function keep(array $complete): array
    {
        usort(
            $complete,
            static fn(array $a, array $b): int => $b["time"] <=> $a["time"] ?: strcmp($b["bundle"], $a["bundle"]),
        );
        $keep = [];
        if ($complete !== []) {
            $keep[$complete[0]["bundle"]] = true;
        }
        $utc = new DateTimeZone("UTC");
        foreach ([[$this->daily, "Y-m-d"], [$this->weekly, "o-W"], [$this->monthly, "Y-m"]] as [$count, $format]) {
            $seen = [];
            foreach ($complete as $bundle) {
                if (count($seen) >= $count) {
                    break;
                }
                $bucket = $bundle["time"]->setTimezone($utc)->format($format);
                if (!isset($seen[$bucket])) {
                    $seen[$bucket] = true;
                    $keep[$bundle["bundle"]] = true;
                }
            }
        }
        foreach ($complete as $bundle) {
            if ($bundle["held"]) {
                $keep[$bundle["bundle"]] = true;
            }
        }
        return array_keys($keep);
    }
}
