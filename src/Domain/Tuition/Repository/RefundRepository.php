<?php

declare(strict_types=1);

namespace Domain\Tuition\Repository;

use Domain\Shared\ValueObject\EntityId;

interface RefundRepository
{
    public function find(string $kind, EntityId $id): ?array;
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void;
    public function page(
        string $kind,
        ?EntityId $after = null,
        ?EntityId $bill = null,
    ): array;
    public function case(EntityId $id, EntityId $bill, array $data): void;

    /**
     * Refund cases still awaiting a finance decision on these students' bills, oldest first, at most 21 rows.
     *
     * @param list<EntityId> $students
     * @return list<array{id:string,bill_id:string,status:string,student_id:string}>
     */
    public function pendingForStudents(array $students): array;
}
