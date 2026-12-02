<?php

declare(strict_types=1);

namespace Domain\Aid;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\Aid\ValueObject\EligibilityRules;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

final class PellInstitutionSettings extends EventSourcedAggregate
{
    public const array FIELDS = [
        "definition",
        "operation_id",
        "input_hash",
        "intent",
    ];

    public static function definition(array $d): void
    {
        LedgerSchema::keys($d, [
            "year",
            "enabled",
            "settings",
            "qualified",
            "action_on",
        ]);
        PellAwardYearCatalog::forYear($d["year"]);
        PellAwardRules::institution($d["settings"], published: false);
        EligibilityRules::date($d["action_on"]);
        if (
            $d["settings"]["year"] !== $d["year"] ||
            !is_bool($d["enabled"]) ||
            $d["qualified"] !== true
        ) {
            throw new \InvalidArgumentException();
        }
        if ($d['enabled']) {
            PellAwardYearCatalog::requireAuthorization($d['year']);
        }
    }

    public static function validate(array $payload): void
    {
        LedgerSchema::keys($payload, self::FIELDS);
        self::definition($payload["definition"]);
        new EntityId($payload["operation_id"]);
        foreach (["input_hash", "intent"] as $key) {
            if (
                !is_string($payload[$key]) ||
                preg_match('/^[a-f0-9]{64}$/D', $payload[$key]) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }
}
