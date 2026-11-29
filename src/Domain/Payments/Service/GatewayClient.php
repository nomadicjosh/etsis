<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

interface GatewayClient
{
    /** Return only the authenticated merchant identifier; never retain an upstream response. */
    public function merchant(#[\SensitiveParameter] string $secret): string;
    public function bankReady(#[\SensitiveParameter] string $secret): bool;
    /** @return array{session:string,url:string} */
    public function checkout(#[\SensitiveParameter] array $binding, string $baseUrl): array;
    public function inspect(#[\SensitiveParameter] array $binding, string $session): array;
    public function perform(#[\SensitiveParameter] array $binding, array $plan): void;
    public function verify(
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] string $signature,
        #[\SensitiveParameter] string $secret,
        bool $live,
    ): ?array;
}
