<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlLedgerControlRepository implements LedgerControlRepository
{
    public const string GATE = "01K00000000000000000000G40";

    public function __construct(private SqlRecords $sql)
    {
    }

    public function lock(): void
    {
        $this->sql->lock("sis_gl_gate", self::GATE, "revision");
    }

    public function book(string $currency): ?array
    {
        return $this->sql->rows(
            "sis_gl_books",
            ["currency" => $currency],
            1,
        )[0] ?? null;
    }

    public function period(string $id): ?array
    {
        return $this->sql->rows("sis_gl_periods", ["id" => $id], 1)[0] ?? null;
    }

    public function account(string $id): array
    {
        return $this->sql->one("sis_ledger_accounts", ["id" => $id]);
    }

    public function hasEarlierPostings(string $currency): bool
    {
        $q = $this->sql->quote(...);
        foreach (['student_account' => 'sis_student_accounts', 'journal' => 'sis_journals'] as $type => $table) {
            $unrouted = $this->sql->fetch('SELECT s.' . $q('id') . ' FROM ' . $q('sis_history_streams') . ' s'
                . ' LEFT JOIN ' . $q($table) . ' r ON r.' . $q('id') . ' = s.' . $q('aggregate_id')
                . ' WHERE s.' . $q('stream_type') . ' = ? AND r.' . $q('id') . ' IS NULL', [$type], 1);
            if ($unrouted !== []) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
        }
        if ($this->sql->rows('sis_student_accounts', ['currency' => $currency], 1) !== []) {
            return true;
        }
        return $this->sql->rows(
            "sis_account_entries",
            ["currency" => $currency],
            1,
        ) !== [] ||
        $this->sql->rows("sis_journals", ["currency" => $currency], 1) !==
        [];
    }

    public function renameReceivable(array $account): void
    {
        $this->sql->update(
            "sis_ledger_accounts",
            ["code" => $account["code"], "title" => $account["title"]],
            ["id" => $account["id"]],
        );
    }

    public function saveBook(
        string $id,
        string $currency,
        int $position,
        int $expected,
    ): void {
        if ($expected === 0) {
            $this->sql->insert("sis_gl_books", [
                "id" => $id,
                "currency" => $currency,
                "position" => $position,
            ]);
        } elseif (
            $this->sql->update(
                "sis_gl_books",
                ["position" => $position],
                ["id" => $id, "position" => $expected],
            ) !== 1
        ) {
            throw new ConcurrentModificationException(
                "The ledger mapping changed.",
            );
        }
    }

    public function savePeriod(
        string $id,
        array $definition,
        int $position,
        int $expected,
    ): void {
        $row = [
            "book_id" => $definition["book_id"],
            "starts_on" => $definition["starts_on"],
            "ends_on" => $definition["ends_on"],
            "position" => $position,
        ];
        if ($expected === 0) {
            $this->sql->insert("sis_gl_periods", ["id" => $id] + $row);
        } elseif (
            $this->sql->update("sis_gl_periods", $row, [
                "id" => $id,
                "position" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException(
                "The accounting period changed.",
            );
        }
    }

    public function addMovement(array $row): void
    {
        $this->sql->insert("sis_gl_movements", ["source_key" => self::movementSourceKey($row)] + $row);
    }

    public static function movementSourceKey(array $row): string
    {
        return $row["entry_operation"] === null
        ? hash("sha256", "movement:" . $row["id"])
        : hash("sha256", "source:" . $row["account_id"] . ":" . $row["entry_operation"]);
    }

    public function movements(string $period, int $after, int $through): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_gl_movements") .
                " WHERE " .
                $q("period_id") .
                " = ? AND " .
                $q("ordinal") .
                " > ? AND " .
                $q("ordinal") .
                " <= ? ORDER BY " .
                $q("ordinal"),
            [$period, $after, $through],
            20,
        );
    }

    public function sourceJournal(string $account, string $operation): ?string
    {
        $rows = $this->sql->rows(
            "sis_gl_movements",
            ["account_id" => $account, "entry_operation" => $operation],
            2,
        );
        if (
            count($rows) > 1 ||
            ($rows !== [] &&
                $rows[0]["source_key"] !==
                    hash("sha256", "source:" . $account . ":" . $operation))
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        return $rows[0]["journal_id"] ?? null;
    }

    public function openingAccounts(string $currency, ?string $after = null, int $limit = 20): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new \InvalidArgumentException('Use an opening-position page of one to twenty accounts.');
        }
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_student_accounts')
            . ' WHERE ' . $q('currency') . ' = ?'
            . ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [$currency] : [$currency, $after],
            $limit
        );
    }

    public function openingAccountCount(string $currency): int
    {
        $q = $this->sql->quote(...);
        return (int) $this->sql->fetch('SELECT COUNT(*) AS ' . $q('total') . ' FROM '
            . $q('sis_student_accounts') . ' WHERE ' . $q('currency') . ' = ?', [$currency], 1)[0]['total'];
    }

    public function assertOpeningPopulation(string $currency): void
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch('SELECT a.' . $q('id') . ' FROM ' . $q('sis_student_accounts')
            . ' a LEFT JOIN ' . $q('sis_history_streams') . ' h ON h.' . $q('aggregate_id') . ' = a.' . $q('id')
            . ' AND h.' . $q('stream_type') . ' = ? LEFT JOIN ' . $q('sis_account_balances')
            . ' b ON b.' . $q('id') . ' = a.' . $q('id') . ' WHERE a.' . $q('currency') . ' = ? AND (h.'
            . $q('id') . ' IS NULL OR b.' . $q('id') . ' IS NULL OR h.' . $q('version') . ' <> b.'
            . $q('position') . ')', ['student_account', $currency], 1);
        if ($rows !== []) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $journals = $this->sql->fetch('SELECT j.' . $q('id') . ' FROM ' . $q('sis_journals')
            . ' j LEFT JOIN ' . $q('sis_history_streams') . ' h ON h.' . $q('aggregate_id') . ' = j.' . $q('id')
            . ' AND h.' . $q('stream_type') . ' = ? WHERE j.' . $q('currency') . ' = ? AND h.'
            . $q('id') . ' IS NULL', ['journal', $currency], 1);
        if ($journals !== []) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
    }

    public function opening(string $account): ?array
    {
        return $this->sql->current('sis_gl_openings', $account);
    }

    public function openings(string $book, ?string $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_gl_openings') . ' WHERE ' . $q('book_id') . ' = ?'
            . ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [$book] : [$book, $after],
            21
        );
    }

    public function openingLabel(string $account, string $student, string $term): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT p.' . $q('given_name') . ', p.' . $q('family_name')
            . ', i.' . $q('institutional_id') . ', t.' . $q('code') . ' AS ' . $q('term_code')
            . ' FROM ' . $q('sis_student_accounts') . ' a LEFT JOIN ' . $q('sis_students') . ' s ON s.'
            . $q('id') . ' = a.' . $q('student_id') . ' LEFT JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id')
            . ' = s.' . $q('person_id') . ' LEFT JOIN ' . $q('sis_person_identifiers') . ' i ON i.' . $q('person_id')
            . ' = p.' . $q('id') . ' LEFT JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = a.' . $q('term_id')
            . ' WHERE a.' . $q('id') . ' = ? AND a.' . $q('student_id') . ' = ? AND a.' . $q('term_id') . ' = ?',
            [$account, $student, $term],
            1
        );
        $row = $rows[0] ?? throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        return ['label' => trim(($row['given_name'] ?? '') . ' ' . ($row['family_name'] ?? '') . ' · '
            . ($row['institutional_id'] ?? '')), 'term_code' => $row['term_code'] ?? ''];
    }

    public function saveOpening(array $row): void
    {
        $this->sql->insert('sis_gl_openings', $row);
    }

    public function verifyOpeningAccount(\Domain\Finance\StudentAccount $account, array $events): void
    {
        $row = $this->sql->one('sis_student_accounts', ['id' => (string) $account->aggregateId()]);
        if (
            $row['student_id'] !== $account->studentId()->value || $row['term_id'] !== $account->termId()->value
            || $row['currency'] !== $account->balance()->currency
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        new \Infrastructure\Projection\SqlAccountBalanceProjection($this->sql)->verify($account);
        new \Infrastructure\Projection\SqlAccountEntryProjection($this->sql)->verify($account, $events);
    }
}
