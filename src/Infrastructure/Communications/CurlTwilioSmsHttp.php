<?php

declare(strict_types=1);

namespace Infrastructure\Communications;

use Throwable;

final readonly class CurlTwilioSmsHttp implements TwilioSmsHttp
{
    public function post(
        string $url,
        #[\SensitiveParameter] array $credentials,
        #[\SensitiveParameter] array $fields,
    ): array {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';
        if (
            !is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || !(($host === 'verify.twilio.com'
                && preg_match('~^/v2/Services/VA[a-fA-F0-9]{32}/(?:Verifications|VerificationCheck)$~D', $path))
                || ($host === 'api.twilio.com'
                && preg_match('~^/2010-04-01/Accounts/AC[a-fA-F0-9]{32}/Messages\.json$~D', $path)))
        ) {
            throw new \DomainException('Text-message provider is unavailable.');
        }
        $handle = curl_init($url);
        $body = '';
        try {
            if ($handle === false) {
                throw new \RuntimeException();
            }
            curl_setopt_array($handle, [
                CURLOPT_POST => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
                CURLOPT_CONNECTTIMEOUT_MS => 1000, CURLOPT_TIMEOUT_MS => 3000,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_VERBOSE => false, CURLOPT_NOSIGNAL => true,
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_USERPWD => $credentials['account_sid'] . ':' . $credentials['auth_token'],
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
                CURLOPT_POSTFIELDS => http_build_query($fields, '', '&', PHP_QUERY_RFC3986),
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 16384) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($ok === false || $status < 200 || $status >= 300) {
                throw new \RuntimeException();
            }
            $decoded = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new \RuntimeException();
            }
            return $decoded;
        } catch (Throwable) {
            throw new \DomainException('Text-message provider outcome could not be confirmed.');
        } finally {
            if ($handle !== false) {
                curl_close($handle);
            }
        }
    }
}
