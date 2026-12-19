<?php

declare(strict_types=1);

namespace Infrastructure\Aid;

use DateTimeImmutable;
use Domain\Aid\Repository\PellParticipationRepository;
use Domain\Aid\ValueObject\PellParticipation;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPellParticipationRepository implements PellParticipationRepository
{
    private const string TABLE = 'sis_pell_participation';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function enabled(): bool
    {
        return (int) ($this->row()['enabled'] ?? 0) === 1;
    }

    public function participation(): PellParticipation
    {
        $row = $this->row() ?? throw new RecordNotFoundException('Pell participation is not installed.');
        $row = $this->sql->current(self::TABLE, (string) $row['id']) ?? throw new RecordNotFoundException();
        $types = PellParticipation::USE_STREAMS;
        // The stream head index leads with stream_type, so this stops at the first Pell stream.
        $placeholders = implode(', ', array_fill(0, count($types), '?'));
        $recorded = $this->sql->fetch(
            'SELECT ' . $this->sql->quote('id') . ' FROM ' . $this->sql->quote('sis_history_streams')
            . ' WHERE ' . $this->sql->quote('stream_type') . ' IN (' . $placeholders . ')',
            $types,
            1,
        ) !== [];
        return new PellParticipation(
            id: (string) $row['id'],
            enabled: (int) $row['enabled'] === 1,
            version: (int) $row['version'],
            recorded: $recorded,
        );
    }

    public function change(
        bool $enabled,
        int $expectedVersion,
        EntityId $actor,
        string $reason,
        DateTimeImmutable $at,
    ): void {
        $row = $this->row() ?? throw new RecordNotFoundException('Pell participation is not installed.');
        $updated = $this->sql->update(
            self::TABLE,
            ['enabled' => $enabled ? 1 : 0, 'version' => $expectedVersion + 1],
            ['id' => $row['id'], 'version' => $expectedVersion],
        );
        if ($updated !== 1) {
            throw new ConcurrentModificationException('The Pell setting changed. Refresh it and try again.');
        }
        $this->sql->insert('sis_pell_participation_changes', [
            'id' => EntityId::generate()->value,
            'participation_id' => $row['id'],
            'version' => $expectedVersion + 1,
            'enabled' => $enabled ? 1 : 0,
            'actor_id' => $actor->value,
            'changed_at' => $at->format('Y-m-d\TH:i:sP'),
            'reason' => $reason,
        ]);
    }

    public function changes(int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('enabled') . ', ' . $q('version') . ', ' . $q('changed_at') . ', ' . $q('reason') . ', '
            . $q('actor_id') . ' FROM ' . $q('sis_pell_participation_changes') . ' ORDER BY ' . $q('version') . ' DESC',
            [],
            max(1, min($limit, 50)),
        );
        return array_map(static fn(array $r): array => [
            'enabled' => (int) $r['enabled'] === 1,
            'version' => (int) $r['version'],
            'changed_at' => (string) $r['changed_at'],
            'reason' => (string) $r['reason'],
            'actor_id' => (string) $r['actor_id'],
        ], $rows);
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        return $this->sql->rows(self::TABLE, ['program' => 'pell'], 1)[0] ?? null;
    }
}
