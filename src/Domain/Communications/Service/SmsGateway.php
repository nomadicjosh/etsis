<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

/** Only deliberately invoked effects; implementations must suppress provider payload logging. */
interface SmsGateway
{
    public function start(#[\SensitiveParameter] array $settings, #[\SensitiveParameter] string $phone): string;
    public function check(
        #[\SensitiveParameter] array $settings,
        string $verification,
        #[\SensitiveParameter] string $code,
    ): bool;
    public function send(
        #[\SensitiveParameter] array $settings,
        #[\SensitiveParameter] string $phone,
        #[\SensitiveParameter] string $message,
        string $callback,
    ): string;
    public function authentic(
        #[\SensitiveParameter] string $token,
        string $url,
        #[\SensitiveParameter] array $fields,
        #[\SensitiveParameter] string $signature,
    ): bool;
}
