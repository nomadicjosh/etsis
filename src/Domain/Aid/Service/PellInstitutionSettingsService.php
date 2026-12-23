<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Access\Repository\AccessRepository;
use Domain\Aid\PellInstitutionSettings;
use Domain\Aid\ValueObject\SapRules;
use Domain\Aid\ValueObject\PellAwardYearCatalog;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class PellInstitutionSettingsService
{
    public const string PERMISSION = "sis:aid:configure";

    public function __construct(
        private PellInstitutionSettingsLedger $ledger,
        private FederalTransportCatalog $transports,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        if (
            !$this->roles->allows($actor->value, self::PERMISSION) ||
            ($expected !== null && $actor->value !== $expected->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public static function defaults(int $year): array
    {
        PellInstitutionSettingsLedger::id($year);
        return [
            "year" => $year,
            "source_kind" => "School",
            "source_routing_id" => "",
            "reporting_routing_id" => "",
            "attended_routing_id" => "",
            "enrollment_school_code" => "",
            "participation_reference" => "",
            "transport" => "saig",
        ];
    }

    public function show(
        int $year,
        ?int $version = null,
        int $before = 65,
    ): array {
        return $this->transactions->run(function () use (
            $year,
            $version,
            $before,
        ): array {
            $this->roles->lock();
            $actor = $this->authorize();
            if ($before < 1 || $before > 65) {
                throw new \InvalidArgumentException();
            }
            $r = $this->ledger->load($year);
            $selected = $version ?? $r["version"];
            if (
                $selected < 0 ||
                $selected > $r["version"] ||
                ($selected === 0 && $r["version"] !== 0)
            ) {
                throw new \Domain\Shared\Exception\RecordNotFoundException();
            }
            $d =
                $selected === 0
                    ? null
                    : $r["history"][$selected - 1]["definition"];
            $history = array_values(
                array_filter(
                    array_reverse($r["history"]),
                    static fn(array $item): bool => $item["version"] < $before,
                ),
            );
            $more = count($history) > 10;
            $history = array_slice($history, 0, 10);
            $providers = $this->transports->available();
            $this->audit->record(
                $actor,
                "pell_institution_settings.read",
                new EntityId($r["id"]),
            );
            $this->authorize($actor);
            if (
                $r["version"] !== $this->ledger->load($year)["version"] ||
                $providers !== $this->transports->available()
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "id" => $r["id"],
                "year" => $year,
                'years' => PellAwardYearCatalog::years(),
                'readiness' => PellAwardYearCatalog::forYear($year),
                "version" => $r["version"],
                "selected_version" => $selected,
                "enabled" => $d["enabled"] ?? false,
                "settings" => $d["settings"] ?? self::defaults($year),
                "providers" => $providers,
                "history" => array_map(
                    static fn(array $item): array => array_intersect_key(
                        $item,
                        array_flip([
                            "version",
                            "definition",
                            "actor_id",
                            "reason",
                            "recorded_at",
                        ]),
                    ),
                    $history,
                ),
                "next_before" => $more
                    ? $history[count($history) - 1]["version"]
                    : null,
            ];
        });
    }

    private function proposal(
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        LedgerSchema::keys($input, ["enabled", "settings", "qualified"]);
        SapRules::text($reason, 1000, multiline: true);
        $r = $this->ledger->load($year);
        if ($version < 0 || $version >= 64 || $r["version"] !== $version) {
            throw new ConcurrentModificationException();
        }
        $d = [
            "year" => $year,
            ...$input,
            "action_on" => $this->clock->now()->format("Y-m-d"),
        ];
        PellInstitutionSettings::definition($d);
        if (
            !in_array(
                $d["settings"]["transport"],
                $this->transports->available(),
                true,
            ) &&
            ($d["enabled"] ||
                $r["definition"] === null ||
                $d["settings"]["transport"] !==
                    $r["definition"]["settings"]["transport"])
        ) {
            throw new \InvalidArgumentException(
                trans("Select an installed federal exchange provider."),
            );
        }
        return [
            "id" => $r["id"],
            "version" => $version,
            "definition" => $d,
            "reason" => $reason,
            "input_hash" => LedgerSchema::hash($input),
        ];
    }

    public function review(
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        return $this->transactions->run(function () use (
            $year,
            $version,
            $input,
            $reason,
        ): array {
            $this->roles->lock();
            $actor = $this->authorize();
            $p = $this->proposal($year, $version, $input, $reason);
            $operation = EntityId::generate();
            $this->audit->record(
                $actor,
                "pell_institution_settings.reviewed",
                new EntityId($p["id"]),
            );
            $this->authorize($actor);
            if (
                LedgerSchema::hash($p) !==
                LedgerSchema::hash(
                    $this->proposal($year, $version, $input, $reason),
                )
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "proposal" => $p,
                "operation_id" => $operation->value,
                "review_token" => $this->proof->issue(
                    "pell_institution_settings",
                    "configure",
                    new EntityId($p["id"]),
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                ),
            ];
        });
    }

    public function confirm(
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($year, $version, $input, $reason, $operation, $token, false);
    }

    /** Reads back a confirmed operation by its id; records no new fact and throws when none was recorded. */
    public function confirmed(
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($year, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        int $year,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $year,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $this->roles->lock();
            $actor = $this->authorize();
            $r = $this->ledger->load($year);
            foreach ($r["history"] as $item) {
                if ($item["operation_id"] !== $operation->value) {
                    continue;
                }
                if (
                    $item["actor_id"] !== $actor->value ||
                    $item["version"] !== $version + 1 ||
                    $item["input_hash"] !== LedgerSchema::hash($input) ||
                    $item["reason"] !== $reason
                ) {
                    throw new AccessDeniedException();
                }
                $p = [
                    "id" => $r["id"],
                    "version" => $version,
                    "definition" => $item["definition"],
                    "reason" => $reason,
                    "input_hash" => $item["input_hash"],
                ];
                $this->proof->validate(
                    $token,
                    "pell_institution_settings",
                    "configure",
                    new EntityId($r["id"]),
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true,
                );
                $this->authorize($actor);
                return [
                    "id" => $r["id"],
                    "version" => $item["version"],
                    "event_id" => $item["event_id"],
                ];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $p = $this->proposal($year, $version, $input, $reason);
            $this->proof->validate(
                $token,
                "pell_institution_settings",
                "configure",
                new EntityId($p["id"]),
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $saved = $this->ledger->record(
                $year,
                $p["definition"],
                $version,
                $p["input_hash"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            $this->audit->record(
                $actor,
                "pell_institution_settings.recorded",
                new EntityId($p["id"]),
            );
            $this->authorize($actor);
            $this->proof->validate(
                $token,
                "pell_institution_settings",
                "configure",
                new EntityId($p["id"]),
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $after = $this->ledger->load($year);
            if (
                $after["version"] !== $saved["version"] ||
                LedgerSchema::hash($after["definition"]) !==
                    LedgerSchema::hash($p["definition"]) ||
                $p["definition"]["action_on"] !==
                    $this->clock->now()->format("Y-m-d") ||
                ($p["definition"]["enabled"] &&
                    !in_array(
                        $p["definition"]["settings"]["transport"],
                        $this->transports->available(),
                        true,
                    ))
            ) {
                throw new ConcurrentModificationException();
            }
            return $saved;
        });
    }
}
