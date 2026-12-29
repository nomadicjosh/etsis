<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Domain\Scheduling\Service\OnlineMeetingGateway;

final class FictionalMeetingGateway implements OnlineMeetingGateway
{
    public array $calls = [];
    public ?array $remote = null;
    public ?Closure $beforeCreate = null;
    public ?Closure $beforeHost = null;
    public bool $uncertain = false;
    public bool $pending = false;
    public string $hostId = "fictional-host";
    /** @var array<string,string> Other fictional provider users by reference. */
    public array $hosts = [];
    public ?array $plan = null;
    public function accountHash(): string
    {
        return hash("sha256", "fictional-account");
    }
    public function host(string $reference): array
    {
        $this->calls[] = "host";
        ($this->beforeHost ?? static fn() => null)();
        return [
            "id" => $this->hosts[$reference]
                ?? (in_array($reference, $this->hosts, true) ? $reference : $this->hostId),
            "label" => "Fictional instructor",
            "account_hash" => $this->accountHash(),
        ];
    }
    public function reference(array $plan): ?string
    {
        return null;
    }
    public function create(array $plan): array
    {
        $this->calls[] = "create";
        $this->plan = $plan;
        ($this->beforeCreate ?? static fn() => null)();
        $this->remote = [
            "id" => "12345678901",
            "uuid" => "fictional-instance",
            "host_id" => $plan["host_id"],
            "topic" => $plan["topic"],
            "starts_at" => $plan["starts_at"],
            "duration" => $plan["duration"],
            "join_url" => "https://example.zoom.us/j/12345678901?pwd=fictional",
        ];
        if ($this->pending) {
            $this->remote["pending"] = true;
            $this->remote["join_url"] = null;
        }
        if ($this->uncertain) {
            throw new \Domain\Scheduling\Exception\OnlineMeetingException(
                "uncertain",
            );
        }
        return $this->remote;
    }
    public function meeting(string $reference): ?array
    {
        $this->calls[] = "meeting";
        return $this->remote;
    }
    public function launch(array $remote, array $participant): string
    {
        return $remote["join_url"];
    }
    public function remove(array $remote): void
    {
        $this->calls[] = "remove";
        $this->remote = null;
    }
}
