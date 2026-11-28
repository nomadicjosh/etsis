<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Tuition\Repository\PaymentPlanRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPaymentPlanRepository implements PaymentPlanRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    private function table(string $kind): string
    {
        return match ($kind) {
            "templates" => "sis_payment_plan_templates",
            "assignments" => "sis_payment_plan_assignments",
            "plans" => "sis_account_payment_plans",
            "requests" => "sis_payment_plan_requests",
            default => throw new \InvalidArgumentException(),
        };
    }
    public function find(string $kind, EntityId $id): ?array
    {
        return $this->sql->rows(
            $this->table($kind),
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function save(
        string $kind,
        EntityId $id,
        array $data,
        int $expected,
    ): void {
        if ($expected === 0) {
            $this->sql->insert(
                $this->table($kind),
                ["id" => $id->value] + $data,
            );
        } elseif (
            $this->sql->update($this->table($kind), $data, [
                "id" => $id->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function requests(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q($this->table("requests")) .
                " WHERE " .
                $q("status") .
                " = ?" .
                ($after === null ? "" : " AND " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null ? ["pending"] : ["pending", $after->value],
            21,
        );
    }
    public function templates(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q($this->table("templates")) .
                ($after === null ? "" : " WHERE " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null ? [] : [$after->value],
            21,
        );
    }
}
