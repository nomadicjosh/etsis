<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\ServiceFee\Repository\ServiceFeeRepository;
use Domain\ServiceFee\ServiceFee;
use Domain\ServiceFee\ValueObject\FeePolicy;
use Domain\ServiceFee\ValueObject\FeeSchema;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlFinanceRecoveryCopies;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlServiceFeeRepository implements ServiceFeeRepository
{
    public function __construct(private SqlRecords $sql, private SqlFinanceRecoveryCopies $copies)
    {
    }
    public function policy(string $purpose): FeePolicy
    {
        FeeSchema::purpose($purpose);
        $r =
        $this->sql->rows(
            "sis_service_fee_policies",
            ["purpose" => $purpose],
            1,
        )[0] ?? null;
        $this->copies->assertPolicyAvailable(self::policyId($purpose), $r);
        return $r === null
        ? new FeePolicy(0, 0, "USD", true)
        : new FeePolicy(
            (int) $r["version"],
            (int) $r["amount_minor"],
            $r["currency"],
            match ($r['allow_waivers']) {
                true, 1, '1', 't' => true,
                false, 0, '0', 'f' => false,
                default => throw new \LogicException('Invalid stored waiver policy.'),
            },
        );
    }
    public static function policyId(string $purpose): EntityId
    {
        FeeSchema::purpose($purpose);
        return \Domain\Gradebook\ValueObject\PublishedGradeId::forVersion(
            new EntityId("00000000000000000000000001"),
            "fee.policy." . $purpose,
        );
    }

    public function lockPolicy(string $purpose): void
    {
        $this->sql->lock('sis_service_fee_policies', self::policyId($purpose)->value, 'id');
    }

    public function savePolicy(string $purpose, FeePolicy $policy, int $expected): void
    {
        $id = self::policyId($purpose);
        $data = [
            "version" => $policy->revision,
            "amount_minor" => $policy->minor,
            "currency" => $policy->currency,
            "allow_waivers" => (int) $policy->waivers,
        ];
        if ($expected === 0) {
            try {
                $this->copies->insert("policy", ["id" => $id->value, "purpose" => $purpose] + $data);
            } catch (\PDOException $error) {
                if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                    throw new ConcurrentModificationException('The fee policy changed. Reload it.');
                }
                throw $error;
            }
        } elseif ($this->copies->update("policy", $id, $data, ["purpose" => $purpose, "version" => $expected]) !== 1) {
            throw new ConcurrentModificationException("The fee policy changed. Reload it.");
        }
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_service_fees",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function active(
        EntityId $person,
        EntityId $owner,
        string $purpose,
        array $target,
    ): ?array {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_service_fees") .
                " WHERE " .
                $q("person_id") .
                " = ? AND " .
                $q("owner_user_id") .
                " = ? AND " .
                $q("purpose") .
                " = ? AND " .
                $q("target_hash") .
                " = ? AND " .
                $q("applied_to") .
                " IS NULL ORDER BY " .
                $q("id") .
                " DESC",
            [$person->value, $owner->value, $purpose, FeeSchema::hash($target)],
            1,
        )[0] ?? null;
    }
    public static function projection(ServiceFee $root): array
    {
        $s = $root->state();
        $a = $s["assessment"];
        return [
            "id" => (string) $root->aggregateId(),
            "person_id" => $a["person_id"],
            "owner_user_id" => $a["owner_id"],
            "purpose" => $a["purpose"],
            "target_hash" => FeeSchema::hash($a["target"]),
            "version" => $root->playhead(),
            "source_hash" => FeeSchema::hash($s),
            "applied_to" => $s["applied_to"],
        ];
    }
    public function save(ServiceFee $root, int $expected): void
    {
        $r = self::projection($root);
        if ($expected === 0) {
            $this->sql->insert("sis_service_fees", $r);
        } elseif (
            $this->sql->update("sis_service_fees", $r, [
                "id" => $r["id"],
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException(
                "This fee changed. Review it again.",
            );
        }
    }
    public function creditAccounts(EntityId $student, string $currency): array
    {
        $q = $this->sql->quote(...);
        return array_map(static fn(array $row): array => [
            'id' => (string) $row['id'],
            'term_id' => (string) $row['term_id'],
            'term_code' => (string) $row['term_code'],
        ], $this->sql->fetch(
            'SELECT a.' . $q('id') . ', a.' . $q('term_id') . ', t.' . $q('code') . ' AS ' . $q('term_code')
            . ' FROM ' . $q('sis_student_accounts') . ' a JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id')
            . ' = a.' . $q('term_id') . ' WHERE a.' . $q('student_id') . ' = ? AND a.' . $q('currency') . ' = ?'
            . ' ORDER BY a.' . $q('id') . ' DESC',
            [$student->value, $currency],
            25,
        ));
    }

    public function serviceEnded(string $purpose, EntityId $target): ?string
    {
        FeeSchema::purpose($purpose);
        $row = $this->sql->rows(
            $purpose === 'application' ? 'sis_applications' : 'sis_transcript_requests',
            ['id' => $target->value],
            1,
        )[0] ?? null;
        return match ([$purpose, $row['status'] ?? null]) {
            ['application', 'withdrawn'] => 'withdrawn',
            ['transcript', 'cancelled'] => 'cancelled',
            default => null,
        };
    }

    public function page(
        EntityId $person,
        ?EntityId $owner,
        ?EntityId $after = null,
        ?string $purpose = null,
    ): array {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_service_fees") .
                " WHERE " .
                $q("person_id") .
                " = ?" .
                ($owner === null
                    ? ""
                    : " AND " . $q("owner_user_id") . " = ?") .
                ($purpose === null ? "" : " AND " . $q("purpose") . " = ?") .
                ($after === null ? "" : " AND " . $q("id") . " < ?") .
                " ORDER BY " .
                $q("id") .
                " DESC",
            [
                $person->value,
                ...$owner === null ? [] : [$owner->value],
                ...$purpose === null ? [] : [$purpose],
                ...$after === null ? [] : [$after->value],
            ],
            11,
        );
    }
}
