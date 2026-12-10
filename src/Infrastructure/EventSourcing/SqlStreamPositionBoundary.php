<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryChainCheck;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final class SqlStreamPositionBoundary
{
    /** One indexed statement compares against the currently committed head, allowing concurrent atomic appends. */
    public static function assertCommitted(SqlRecords $sql, EntityId $stream): void
    {
        $q = $sql->quote(...);
        $conditions = [
            "< 1",
            "> (SELECT " .
            $q("version") .
            " FROM " .
            $q("sis_history_streams") .
            " WHERE " .
            $q("id") .
            " = ?)",
        ];
        foreach ($conditions as $condition) {
            $parameters = [$stream->value];
            if ($condition !== "< 1") {
                $parameters[] = $stream->value;
            }
            $rows = $sql->fetch(
                "SELECT " .
                    $q("position") .
                    " FROM " .
                    $q("sis_history_events") .
                    " WHERE " .
                    $q("stream_id") .
                    " = ? AND " .
                    $q("position") .
                    " " .
                    $condition .
                    " ORDER BY " .
                    $q("position"),
                $parameters,
                1,
            );
            if ($rows !== []) {
                throw new CorruptHistoryException(chainCheck: HistoryChainCheck::ChainContinuity);
            }
        }
    }
}
