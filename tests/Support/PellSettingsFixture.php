<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\Service\FederalTransportCatalog;
use Domain\Aid\Service\PellInstitutionSettingsLedger;
use Domain\Aid\Service\PellInstitutionSettingsService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAccessRepository;

final class PellSettingsFixture
{
    public \SisFixture $sis;
    public SqlAccessRepository $roles;
    public PellInstitutionSettingsLedger $ledger;
    public FederalTransportCatalog $providers;

    public function __construct(?\SisFixture $sis = null)
    {
        require_once __DIR__ . "/SisFixture.php";
        $this->sis = $sis ?? new \SisFixture();
        $this->roles = new SqlAccessRepository($this->sis->sql);
        $this->grant(true);
        $this->ledger = new PellInstitutionSettingsLedger(
            \EventStoreFixture::history($this->sis->connection->queryBuilder()),
        );
        $this->providers = new class implements FederalTransportCatalog {
            public array $names = ["saig"];
            public function available(): array
            {
                return $this->names;
            }
        };
    }

    public function grant(bool $allowed): void
    {
        $permission = $this->sis->sql->one("sis_access_permissions", [
            "name" => PellInstitutionSettingsService::PERMISSION,
        ]);
        $this->roles->assign(
            GrantKind::UserPermission,
            $this->sis->access->actor,
            new EntityId($permission["id"]),
            $allowed,
        );
    }

    public function service(
        ?AuditTrail $audit = null,
    ): PellInstitutionSettingsService {
        $s = $this->sis;
        return new PellInstitutionSettingsService(
            $this->ledger,
            $this->providers,
            $this->roles,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
        );
    }

    public function input(bool $enabled = true, int $year = 2026): array
    {
        return [
            "enabled" => $enabled,
            "qualified" => true,
            "settings" => [
                "year" => $year,
                "source_kind" => "School",
                "source_routing_id" => "11111111",
                "reporting_routing_id" => "11111111",
                "attended_routing_id" => "22222222",
                "enrollment_school_code" => "00111111",
                "participation_reference" => "FICTIONAL.PRIVATE.PARTICIPATION",
                "transport" => "saig",
            ],
        ];
    }

    public function save(int $version = 0, ?array $input = null): array
    {
        $input ??= $this->input();
        $year = $input['settings']['year'];
        $service = $this->service();
        $r = $service->review(
            $year,
            $version,
            $input,
            "Fictional institution configuration.",
        );
        return $service->confirm(
            $year,
            $version,
            $input,
            "Fictional institution configuration.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }
}
