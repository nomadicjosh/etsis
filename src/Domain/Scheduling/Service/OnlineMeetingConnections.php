<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Scheduling\OnlineMeetingPolicy;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Editable named provider connections. Saved secrets are never returned to a browser. */
final readonly class OnlineMeetingConnections
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingGateways $gateways,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }
    public function authorize(): EntityId
    {
        $actor = $this->access->requirePermission("sis:scheduling:manage");
        if (
            $this->access->requirePermission("sis:scheduling:online")->value !==
                $actor->value ||
            !$this->permissions->allows(
                $actor->value,
                "sis:scheduling:manage",
            ) ||
            !$this->permissions->allows(
                $actor->value,
                "sis:scheduling:online",
            ) ||
            $actor->value !== $this->access->authenticatedUserId()->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    public function private(EntityId $id, bool $lock = false): array
    {
        $row =
        $this->repository->connection($id, $lock) ??
        throw new OnlineMeetingException();
        return [$row, $this->data->open($row)];
    }
    public function gateway(
        EntityId $id,
        string $hash,
        bool $creating,
    ): OnlineMeetingGateway {
        [$row, $d] = $this->private($id);
        if (
            !hash_equals($d["account_hash"], $hash) ||
            ($creating && !$d["enabled"])
        ) {
            throw new OnlineMeetingException();
        }
        $gateway = $this->gateways->make($row["provider"], $d["credentials"]);
        if (!hash_equals($hash, $gateway->accountHash())) {
            throw new OnlineMeetingException();
        }
        return $gateway;
    }
    public function describe(array $row): array
    {
        $d = $this->data->open($row);
        return [
            "id" => $row["id"],
            "provider" => $row["provider"],
            "version" => (int) $row["version"],
            "label" => $d["label"],
            "enabled" => $d["enabled"],
            "join_before_minutes" => $d["join_before_minutes"],
            "has_credentials" => true,
            "server_url" => $d["credentials"]["server_url"] ?? "",
            "server_address" => $d["credentials"]["server_address"] ?? "",
            "prepare_before_minutes" =>
                $d["credentials"]["prepare_before_minutes"] ?? null,
            "workspace_domain" => $d["credentials"]["workspace_domain"] ?? "",
        ];
    }
    public function removalAt(EntityId $id, string $ends): \DateTimeImmutable
    {
        [$row] = $this->private($id);
        $date = new \DateTimeImmutable($ends);
        return $row["provider"] === "bbb" ? $date : $date->modify("+1 day");
    }
    public function listing(): array
    {
        $actor = $this->authorize();
        $rows = $this->repository->connections();
        $items = array_map($this->describe(...), $rows);
        if ($this->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "items" => $items,
            "operation_id" => EntityId::generate()->value,
        ];
    }
    public function save(
        ?EntityId $id,
        int $version,
        EntityId $operation,
        string $provider,
        string $label,
        bool $enabled,
        int $joinBefore,
        #[\SensitiveParameter] array $input,
        string $reason,
    ): array {
        $actor = $this->authorize();
        $label = trim($label);
        $reason = trim($reason);
        new OnlineMeetingPolicy($enabled, $joinBefore);
        if (
            !in_array($provider, ["zoom", "google", "bbb"], true) ||
            $version < 0 ||
            $label === "" ||
            $reason === "" ||
            !mb_check_encoding($label . $reason, "UTF-8") ||
            mb_strlen($label) > 80 ||
            mb_strlen($reason) > 500 ||
            preg_match('/[\x00-\x1f\x7f]/', $label . $reason)
        ) {
            throw new InvalidArgumentException(
                trans("Use valid connection details and a reason."),
            );
        }
        return $this->transactions->run(function () use (
            $id,
            $version,
            $operation,
            $provider,
            $label,
            $enabled,
            $joinBefore,
            $input,
            $reason,
            $actor,
        ): array {
            $this->permissions->lock();
            $this->authorize();
            $existing =
                $id === null ? null : $this->repository->connection($id, true);
            if ($id === null) {
                foreach ($this->repository->connections() as $r) {
                    if ($r["created_operation_id"] === $operation->value) {
                        $existing = $r;
                        break;
                    }
                }
            }
            $old = $existing === null ? null : $this->data->open($existing);
            if (
                $existing !== null &&
                ($existing["provider"] !== $provider ||
                    ($existing["operation_id"] !== $operation->value &&
                        (int) $existing["version"] !== $version))
            ) {
                throw new ConcurrentModificationException();
            }
            if ($existing === null && ($version !== 0 || $id !== null)) {
                throw new ConcurrentModificationException();
            }
            $credentials = $this->gateways->prepare(
                $provider,
                $input,
                $old["credentials"] ?? null,
            );
            if (
                $provider === "bbb" &&
                $credentials["prepare_before_minutes"] < $joinBefore
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Prepare the room at least as early as its join window.",
                    ),
                );
            }
            $d = [
                "label" => $label,
                "enabled" => $enabled,
                "join_before_minutes" => $joinBefore,
                "credentials" => $credentials,
                "account_hash" => $credentials["account_hash"],
                "reason" => $reason,
            ];
            if (
                $existing !== null &&
                $existing["operation_id"] === $operation->value
            ) {
                if ($old !== $d) {
                    throw new ConcurrentModificationException();
                }
                return $this->describe($existing);
            }
            if (
                $old !== null &&
                $old["account_hash"] !== $d["account_hash"] &&
                $this->repository->referenced(new EntityId($existing["id"]))
            ) {
                throw new InvalidArgumentException(
                    trans(
                        "Create another named connection for a different provider account.",
                    ),
                );
            }
            $row = [
                "id" => $existing["id"] ?? EntityId::generate()->value,
                "provider" => $provider,
                "version" => $version + 1,
                "actor_id" => $actor->value,
                "operation_id" => $operation->value,
                "created_operation_id" =>
                    $existing["created_operation_id"] ?? $operation->value,
                "updated_at" => $this->clock
                    ->now()
                    ->setTimezone(new \DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u\Z"),
            ];
            $row["protected_data"] = $this->data->seal($row, $d);
            $this->repository->saveConnection($row, $version);
            $this->audit->record(
                $actor,
                "meeting.connection_saved",
                new EntityId($row["id"]),
            );
            if ($this->authorize()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return $this->describe($row);
        });
    }
    /**
     * The connection one save operation recorded, described without credentials.
     *
     * @return array<string, mixed>
     */
    public function saved(EntityId $operation): array
    {
        $actor = $this->authorize();
        foreach ($this->repository->connections() as $row) {
            if ($row["operation_id"] === $operation->value) {
                $described = $this->describe($row);
                if ($this->authorize()->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
                return $described;
            }
        }
        throw new RecordNotFoundException();
    }
    public function __debugInfo(): array
    {
        return ["connections" => "[private online meeting connections]"];
    }
}
