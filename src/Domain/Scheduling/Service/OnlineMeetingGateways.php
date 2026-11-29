<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

interface OnlineMeetingGateways
{
    /** Validate and minimize editable credentials, retaining blank secret inputs from an earlier configuration. */
    public function prepare(
        string $provider,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] ?array $old = null,
    ): array;
    public function make(
        string $provider,
        #[\SensitiveParameter] array $credentials,
    ): OnlineMeetingGateway;
}
