<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

use Domain\Shared\EventSourcing\HistoricalIntegrityVerifier;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use Throwable;

/**
 * Read-only, bounded incident triage across every event-backed area. It checks stream chains one stream at a time
 * (so one damaged stream never hides the rest), counts the public key identifiers recorded events need, and
 * classifies the incident as healthy, isolated or shared. It needs no application logs and reports no record
 * contents or identifiers other than stream support references for the operator.
 */
final readonly class SqlHistoryTriage
{
    private const array OUTCOMES = ['verified', 'limited', 'changed', 'journal_integrity', 'key_unavailable',
        'envelope_authentication'];
    private const int FAILING_LIMIT = 50;
    private const int ISOLATED_STREAMS = 5;

    public function __construct(
        private SqlRecords $sql,
        private HistoricalIntegrityVerifier $verifier,
        private ProtectedEventCodec $codec,
    ) {
    }

    /** @return array<string,mixed> */
    public function triage(
        #[\SensitiveParameter] ?string $cursor = null,
        int $streamLimit = 50,
        int $eventLimit = 2000,
    ): array {
        if ($streamLimit < 1 || $streamLimit > 500 || $eventLimit < 1 || $eventLimit > 20000) {
            throw new InvalidArgumentException('Use --streams=1..500 and --events=1..20000.');
        }
        $state = $this->state($cursor);
        $q = $this->sql->quote(...);
        $begin = hrtime(true);
        $visited = $events = 0;
        while ($visited < $streamLimit && $events < $eventLimit && hrtime(true) - $begin < 20_000_000_000) {
            $head = $this->sql->fetch(
                'SELECT ' . implode(', ', array_map($q, ['id', 'stream_type', 'version'])) . ' FROM '
                    . $q('sis_history_streams') . ($state['after'] === null ? '' : ' WHERE ' . $q('id') . ' > ?')
                    . ' ORDER BY ' . $q('id'),
                $state['after'] === null ? [] : [$state['after']],
                1,
            )[0] ?? null;
            if ($head === null) {
                $state['complete'] = true;
                break;
            }
            $allowance = max(1, min(2000, $eventLimit - $events));
            $outcome = $this->check((string) $head['id'], $allowance);
            $events += min($allowance, (int) $head['version']);
            $this->keys((string) $head['id'], $allowance, $state);
            $type = (string) $head['stream_type'];
            $state['types'][$type] ??= array_fill_keys(self::OUTCOMES, 0);
            $state['types'][$type][$outcome]++;
            $partial = in_array($outcome, ['limited', 'changed'], true);
            if ($outcome !== 'verified' && !$partial && count($state['failing']) < self::FAILING_LIMIT) {
                $state['failing'][] = ['stream_reference' => (string) $head['id'], 'stream_type' => $type,
                    'failure' => $outcome];
            } elseif ($partial && count($state['partial']) < self::FAILING_LIMIT) {
                // A stream longer than the allowance, or one that changed during the check, is not proven healthy.
                $state['partial'][] = ['stream_reference' => (string) $head['id'], 'stream_type' => $type,
                    'outcome' => $outcome];
            }
            $state['after'] = (string) $head['id'];
            $visited++;
        }
        if (
            !$state['complete'] && $this->sql->fetch(
                'SELECT ' . $q('id') . ' FROM ' . $q('sis_history_streams') . ' WHERE ' . $q('id') . ' > ? ORDER BY '
                . $q('id'),
                [(string) $state['after']],
                1,
            ) === []
        ) {
            $state['complete'] = true;
        }
        return $this->describe($state, $visited);
    }

    private function check(string $stream, int $allowance): string
    {
        try {
            return match ($status = (string) $this->verifier->verifyStream(new EntityId($stream), $allowance)['status']) {
                'verified', 'limited', 'changed' => $status,
                default => 'journal_integrity',
            };
        } catch (HistoryVerificationFailedException $failure) {
            return $failure->kind->value;
        } catch (Throwable) {
            return 'journal_integrity';
        }
    }

    /** Count the public key identifiers this stream's recorded events were sealed with; never opens them. */
    private function keys(string $stream, int $allowance, array &$state): void
    {
        $q = $this->sql->quote(...);
        foreach (
            $this->sql->fetch(
                'SELECT ' . $q('sealed_event') . ' FROM ' . $q('sis_history_events') . ' WHERE ' . $q('stream_id')
                    . ' = ? ORDER BY ' . $q('position'),
                [$stream],
                min(1000, $allowance),
            ) as $row
        ) {
            $id = ProtectedEventCodec::keyId((string) $row['sealed_event']) ?? 'unreadable';
            if (!isset($state['keys'][$id]) && count($state['keys']) >= 64) {
                $id = 'unreadable';
            }
            $state['keys'][$id] = ($state['keys'][$id] ?? 0) + 1;
        }
    }

    /** @return array<string,mixed> */
    private function describe(array $state, int $visited): array
    {
        $domains = [];
        $failingDomains = [];
        $failingStreams = 0;
        $partialStreams = 0;
        foreach ($state['types'] as $type => $counts) {
            $area = HistoryDomains::of($type);
            $domains[$area] ??= ['streams' => 0] + array_fill_keys(self::OUTCOMES, 0);
            foreach ($counts as $outcome => $count) {
                $domains[$area][$outcome] += $count;
                $domains[$area]['streams'] += $count;
                if (!in_array($outcome, ['verified', 'limited', 'changed'], true) && $count > 0) {
                    $failingDomains[$area] = true;
                    $failingStreams += $count;
                } elseif ($outcome !== 'verified') {
                    $partialStreams += $count;
                }
            }
        }
        ksort($domains);
        $keys = [];
        $missing = [];
        foreach ($state['keys'] as $id => $count) {
            $available = $id !== 'unreadable' && $this->codec->hasKey((string) $id);
            $keys[] = ['key_id' => (string) $id, 'events' => $count, 'available' => $available];
            if (!$available && $id !== 'unreadable') {
                $missing[] = (string) $id;
            }
        }
        $classification = match (true) {
            $missing !== [] => 'shared_key',
            !$state['complete'] && $failingStreams === 0 => 'incomplete',
            $failingStreams === 0 && $partialStreams > 0 => 'limited',
            $failingStreams === 0 => 'healthy_journal',
            count($failingDomains) === 1 && $failingStreams <= self::ISOLATED_STREAMS => 'isolated',
            default => 'shared',
        };
        return [
            'scope' => 'history_triage',
            'complete' => $state['complete'],
            'streams_checked_this_batch' => $visited,
            'streams_checked' => array_sum(array_map('array_sum', $state['types'])),
            'classification' => $classification,
            'next_step' => self::nextStep($classification),
            'domains' => $domains,
            'stream_types' => $state['types'],
            'keys' => $keys,
            'missing_key_ids' => $missing,
            'failing_streams' => $state['failing'],
            'partially_checked_streams' => $state['partial'],
            'contained_streams' => $this->containedCount(),
            'records_changed' => false,
            'cursor' => $state['complete'] ? null : $this->codec->seal('history.triage.v1', $state),
        ];
    }

    private function containedCount(): int
    {
        if (!$this->sql->tableExists('sis_history_containments')) {
            return 0;
        }
        $q = $this->sql->quote(...);
        return (int) ($this->sql->fetch('SELECT COUNT(*) AS ' . $q('n') . ' FROM ' . $q('sis_history_containments'))
            [0]['n'] ?? 0);
    }

    public static function nextStep(string $classification): string
    {
        return match ($classification) {
            'shared_key' => 'Restore the original keyring entries named in missing_key_ids from custody, then rerun '
            . 'triage. Never generate replacement keys; use maintenance mode if writes are failing.',
            'shared' => 'Enter maintenance mode, preserve evidence and recover from a verified isolated restore.',
            'isolated' => 'Contain the failing streams with sis:history:contain, keep the rest of the system open, '
            . 'and recover them from a verified isolated restore before releasing.',
            'healthy_journal' => 'Stored history verified. If a screen still fails, run the selected subject check '
            . '(sis:history:verify --person=..., --account=..., --student=...) and use its selected repair.',
            'limited' => 'Some streams are longer than the triage allowance or changed while being checked, so '
            . 'they are not proven healthy. Check each one in partially_checked_streams with sis:history:verify '
            . '--stream-reference=... --events=2000, or its selected subject check, before deciding.',
            default => 'More history remains. Rerun with --cursor to finish triage before deciding.',
        };
    }

    /** @return array{after:?string,complete:bool,types:array,keys:array,failing:list<array>,partial:list<array>} */
    private function state(#[\SensitiveParameter] ?string $cursor): array
    {
        $empty = ['after' => null, 'complete' => false, 'types' => [], 'keys' => [], 'failing' => [], 'partial' => []];
        if ($cursor === null) {
            return $empty;
        }
        try {
            $state = $this->codec->open('history.triage.v1', $cursor);
        } catch (Throwable) {
            throw new InvalidArgumentException('Use a triage cursor from an earlier batch.');
        }
        if (
            !is_string($state['after'] ?? null) || !is_array($state['types'] ?? null) ||
            !is_array($state['keys'] ?? null) || !is_array($state['failing'] ?? null)
        ) {
            throw new InvalidArgumentException('Use a triage cursor from an earlier batch.');
        }
        return ['after' => $state['after'], 'complete' => false, 'types' => $state['types'],
            'keys' => $state['keys'], 'failing' => array_values($state['failing']),
            'partial' => is_array($state['partial'] ?? null) ? array_values($state['partial']) : []];
    }

    public function __debugInfo(): array
    {
        return ['history_triage' => '[read-only incident triage]'];
    }
}
