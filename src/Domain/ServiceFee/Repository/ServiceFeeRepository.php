<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Repository;

use Domain\ServiceFee\ServiceFee;
use Domain\ServiceFee\ValueObject\FeePolicy;
use Domain\Shared\ValueObject\EntityId;

interface ServiceFeeRepository
{
    public function policy(string $purpose): FeePolicy;
    public function lockPolicy(string $purpose): void;
    public function savePolicy(
        string $purpose,
        FeePolicy $policy,
        int $expected,
    ): void;
    public function find(EntityId $id): ?array;
    public function active(
        EntityId $person,
        EntityId $owner,
        string $purpose,
        array $target,
    ): ?array;
    public function save(ServiceFee $root, int $expected): void;

    /**
     * Up to 25 of the student's accounts in one currency, newest term first, to receive fee credit.
     *
     * @return list<array{id:string,term_id:string,term_code:string}>
     */
    public function creditAccounts(EntityId $student, string $currency): array;

    /** Whether the application or transcript request a fee paid for was later withdrawn or cancelled. */
    public function serviceEnded(string $purpose, EntityId $target): ?string;
    public function page(
        EntityId $person,
        ?EntityId $owner,
        ?EntityId $after = null,
        ?string $purpose = null,
    ): array;
}
