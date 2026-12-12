<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Payments\Repository\PaymentSharingRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlFinanceRecoveryCopies;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPaymentSharingRepository implements PaymentSharingRepository
{
    public function __construct(private SqlRecords $sql, private SqlFinanceRecoveryCopies $copies)
    {
    }
    public function termLabel(EntityId $term): string
    {
        $row =
        $this->sql->rows("sis_terms", ["id" => $term->value], 1)[0] ??
        throw new \DomainException();
        return $row["code"];
    }
    public function ownerEmail(EntityId $owner): string
    {
        $row =
        $this->sql->rows("users", ["user_id" => $owner->value], 1)[0] ??
        throw new \DomainException("The account recipient is unavailable.");
        \Domain\Payments\ValueObject\PayerSchema::email($row["email"]);
        if ($row["email"] === null) {
            throw new \DomainException("The account recipient is unavailable.");
        }
        return $row["email"];
    }
    public function link(EntityId $account): ?array
    {
        return $this->sql->rows(
            "sis_payer_links",
            ["id" => $account->value],
            1,
        )[0] ?? null;
    }
    public function saveLink(
        EntityId $account,
        array $data,
        int $expected,
    ): void {
        if ($expected === 0) {
            $this->sql->insert(
                "sis_payer_links",
                ["id" => $account->value] + $data,
            );
        } elseif (
            $this->sql->update("sis_payer_links", $data, [
                "id" => $account->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function checkout(EntityId $payment): ?array
    {
        return $this->sql->rows(
            "sis_payment_checkouts",
            ["id" => $payment->value],
            1,
        )[0] ?? null;
    }
    public function addCheckout(EntityId $payment, array $data): void
    {
        $this->sql->insert(
            "sis_payment_checkouts",
            ["id" => $payment->value] + $data,
        );
    }
    public function receipt(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_payment_receipts",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function receipts(EntityId $payment): array
    {
        return $this->sql->rows(
            "sis_payment_receipts",
            ["payment_id" => $payment->value],
            2,
        );
    }
    public function addReceipt(EntityId $id, array $data): void
    {
        $this->copies->insert(
            "receipt",
            ["id" => $id->value] + $data,
        );
    }
    public function saveReceipt(
        EntityId $id,
        array $changes,
        int $expected,
    ): void {
        if (
            $this->copies->update(
                "receipt",
                $id,
                ["version" => $expected + 1] + $changes,
                ["id" => $id->value, "version" => $expected],
            ) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function claimReceipt(int $now): ?array
    {
        $q = $this->sql->quote(...);
        $row =
        $this->sql->fetch(
            "SELECT * FROM " .
                    $q("sis_payment_receipts") .
                    " WHERE (" .
                    $q("status") .
                    " = ? AND " .
                    $q("due_at") .
                    " <= ?) OR (" .
                    $q("status") .
                    " = ? AND " .
                    $q("lease_until") .
                    " <= ?) ORDER BY " .
                    $q("due_at") .
                    ", " .
                    $q("id"),
            ["queued", $now, "sending", $now],
            1,
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        $change =
        $row["status"] === "sending"
        ? ["status" => "uncertain", "lease_until" => 0]
        : [
                    "status" => "sending",
                    "lease_until" => $now + 90,
                    "attempts" => (int) $row["attempts"] + 1,
                ];
        $this->saveReceipt(
            new EntityId($row["id"]),
            $change,
            (int) $row["version"],
        );
        return array_replace($row, $change, [
            "version" => (int) $row["version"] + 1,
        ]);
    }
}
