<?php

declare(strict_types=1);

namespace Infrastructure\Communications;

interface TwilioSmsHttp
{
    /** Bounded isolated HTTPS POST, no redirects, retries, payload logging or framework HTTP collectors. */
    public function post(
        string $url,
        #[\SensitiveParameter] array $credentials,
        #[\SensitiveParameter] array $fields,
    ): array;
}
