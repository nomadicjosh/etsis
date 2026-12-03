<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Closure;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalAttemptRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlInstitutionalAttemptRepository implements InstitutionalAttemptRepository
{
    public function __construct(private SqlRecords $sql, private UnitOfWork $transactions)
    {
    }

    public function independently(Closure $operation): mixed
    {
        if ($this->sql->inTransaction()) {
            throw new \LogicException('Institutional attempt consumption requires its own committed transaction.');
        }
        return $this->transactions->run($operation);
    }

    public function add(#[\SensitiveParameter] array $row): void
    {
        $this->sql->insert('sis_sso_attempts', $row);
    }

    public function forState(#[\SensitiveParameter] string $hash): ?array
    {
        return $this->normalize($this->sql->rows('sis_sso_attempts', ['state_hash' => $hash], 1)[0] ?? null);
    }

    public function forBrowser(#[\SensitiveParameter] string $hash): ?array
    {
        return $this->normalize($this->sql->rows('sis_sso_attempts', ['browser_hash' => $hash], 1)[0] ?? null);
    }

    public function remove(EntityId $id): bool
    {
        return $this->sql->execute('DELETE FROM ' . $this->sql->quote('sis_sso_attempts')
            . ' WHERE ' . $this->sql->quote('id') . ' = ?', [$id->value]) === 1;
    }

    public function consume(#[\SensitiveParameter] array $row, #[\SensitiveParameter] string $expectedData): void
    {
        if (
            $this->sql->update('sis_sso_attempts', ['consumed' => 1, 'protected_data' => $row['protected_data']], [
            'id' => $row['id'], 'consumed' => 0, 'protected_data' => $expectedData,
            ]) !== 1
        ) {
            throw new \Domain\User\Service\InstitutionalSignInException();
        }
    }

    public function countBounded(): int
    {
        $id = $this->sql->quote('id');
        $table = $this->sql->quote('sis_sso_attempts');
        $after = null;
        $count = 0;
        do {
            $rows = $this->sql->fetch(
                'SELECT ' . $id . ' FROM ' . $table
                . ($after === null ? '' : ' WHERE ' . $id . ' > ?') . ' ORDER BY ' . $id,
                $after === null ? [] : [$after],
                1000
            );
            $count += count($rows);
            $after = $rows === [] ? null : $rows[array_key_last($rows)]['id'];
        } while ($count < 10000 && count($rows) === 1000);
        return $count;
    }

    public function expired(string $cutoff, int $limit): array
    {
        $q = $this->sql->quote(...);
        return array_map($this->normalize(...), $this->sql->fetch('SELECT * FROM ' . $q('sis_sso_attempts') . ' WHERE '
            . $q('expires_at') . ' <= ? ORDER BY ' . $q('expires_at') . ', ' . $q('id'), [$cutoff], $limit));
    }

    private function normalize(?array $row): ?array
    {
        if ($row !== null && in_array($row['consumed'], ['0', '1'], true)) {
            $row['consumed'] = (int) $row['consumed'];
        }
        return $row;
    }
}
