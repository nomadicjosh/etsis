<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

/** Private, minimized provider observations. Credentials and raw responses never cross this port. */
interface OnlineMeetingGateway
{
    public function accountHash(): string;
    public function host(string $reference): array;
    public function reference(array $plan): ?string;
    public function create(array $plan): array;
    public function meeting(string $reference): ?array;
    public function remove(array $remote): void;
    public function launch(array $remote, array $participant): string;
}
