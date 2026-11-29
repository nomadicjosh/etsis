<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

/** Exact related-source positions and the material case basis; no live repository or clock dependency. */
final class IsirCoordinationSnapshot
{
    public static function schema(array $snapshot): void
    {
        LedgerSchema::keys($snapshot, ['person_id', 'target_id', 'sources']);
        new EntityId($snapshot['person_id']);
        new EntityId($snapshot['target_id']);
        if (
            !is_array($snapshot['sources']) || !array_is_list($snapshot['sources']) ||
            count($snapshot['sources']) > 40
        ) {
            throw new \InvalidArgumentException();
        }
        $last = '';
        foreach ($snapshot['sources'] as $source) {
            LedgerSchema::keys($source, ['id', 'version', 'event_id', 'source_hash']);
            new EntityId($source['id']);
            new EntityId($source['event_id']);
            if (
                strcmp($source['id'], $last) <= 0 || $source['id'] === $snapshot['target_id'] ||
                !is_int($source['version']) || $source['version'] < 1 || $source['version'] > 300 ||
                !is_string($source['source_hash']) || preg_match('/^[a-f0-9]{64}$/D', $source['source_hash']) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
            $last = $source['id'];
        }
    }

    public static function basis(array $state): string
    {
        return LedgerSchema::hash([
            'transactions' => $state['transactions'], 'latest' => $state['latest'], 'person' => $state['person'],
            'issues' => $state['resolution']['issues'] ?? [],
            ...(isset($state['verification']) ? ['verification' => $state['verification']] : []),
            ...(isset($state['exclusions']) ? ['exclusions' => $state['exclusions']] : []),
        ]);
    }
}
