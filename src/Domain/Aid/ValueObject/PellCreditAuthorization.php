<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/** The genuine authorization used by an actual credit, independent of later award decisions. */
final class PellCreditAuthorization
{
    public static function capture(#[\SensitiveParameter] array $award, string $source): array
    {
        $last = $award['history'][count($award['history']) - 1] ?? throw new InvalidArgumentException();
        if ($last['version'] !== $award['version']) {
            throw new InvalidArgumentException();
        }
        $period = array_find($award['definition']['periods'], static fn(array $p): bool =>
            $p['source']['id'] === $source) ?? throw new InvalidArgumentException();
        $snapshot = ['award' => ['id' => $award['id'], 'version' => $award['version'],
            'event_id' => $last['event_id'], 'source_hash' => LedgerSchema::hash($award['definition'])],
            'award_minor' => $award['definition']['total_minor'], 'period' => $period];
        self::validate($snapshot);
        return $snapshot;
    }

    public static function validate(#[\SensitiveParameter] array $snapshot): void
    {
        LedgerSchema::keys($snapshot, ['award', 'award_minor', 'period']);
        $position = $snapshot['award'];
        LedgerSchema::keys($position, ['id', 'version', 'event_id', 'source_hash']);
        new EntityId($position['id']);
        new EntityId($position['event_id']);
        if (
            !is_int($position['version']) || $position['version'] < 1 || $position['version'] > 63 ||
            !is_string($position['source_hash']) || preg_match('/^[a-f0-9]{64}$/D', $position['source_hash']) !== 1 ||
            !is_int($snapshot['award_minor']) || $snapshot['award_minor'] < 1 ||
            $snapshot['award_minor'] > 99999999 ||
            PellAwardRules::total([$snapshot['period']]) > $snapshot['award_minor']
        ) {
            throw new InvalidArgumentException();
        }
    }

    public static function matches(
        #[\SensitiveParameter] array $action,
        #[\SensitiveParameter] array $award
    ): bool {
        return LedgerSchema::hash($action['authorization']) ===
        LedgerSchema::hash(self::capture($award, $action['source_id']));
    }
}
