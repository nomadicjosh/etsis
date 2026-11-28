<?php

declare(strict_types=1);

namespace Domain\Payments\Repository;

use Domain\Shared\ValueObject\EntityId;

interface PaymentSharingRepository
{
    public function termLabel(EntityId $term): string;
    public function ownerEmail(EntityId $owner): string;
    public function link(EntityId $account): ?array;
    public function saveLink(
        EntityId $account,
        array $data,
        int $expected,
    ): void;
    public function checkout(EntityId $payment): ?array;
    public function addCheckout(EntityId $payment, array $data): void;
    public function receipt(EntityId $id): ?array;
    public function receipts(EntityId $payment): array;
    public function addReceipt(EntityId $id, array $data): void;
    public function saveReceipt(
        EntityId $id,
        array $changes,
        int $expected,
    ): void;
    public function claimReceipt(int $now): ?array;
}
