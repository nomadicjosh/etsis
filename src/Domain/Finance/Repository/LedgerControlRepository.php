<?php

declare(strict_types=1);

namespace Domain\Finance\Repository;

interface LedgerControlRepository
{
    public function lock(): void;
    public function book(string $currency): ?array;
    public function period(string $id): ?array;
    public function account(string $id): array;
    public function renameReceivable(array $account): void;
    public function hasEarlierPostings(string $currency): bool;
    public function saveBook(
        string $id,
        string $currency,
        int $position,
        int $expected,
    ): void;
    public function savePeriod(
        string $id,
        array $definition,
        int $position,
        int $expected,
    ): void;
    public function addMovement(array $row): void;
    public function movements(string $period, int $after, int $through): array;
    public function sourceJournal(string $account, string $operation): ?string;
    public function openingAccounts(string $currency, ?string $after = null, int $limit = 20): array;
    public function openingAccountCount(string $currency): int;
    public function assertOpeningPopulation(string $currency): void;
    public function opening(string $account): ?array;
    public function openings(string $book, ?string $after = null): array;
    public function openingLabel(string $account, string $student, string $term): array;
    public function saveOpening(array $row): void;
    public function verifyOpeningAccount(\Domain\Finance\StudentAccount $account, array $events): void;
}
