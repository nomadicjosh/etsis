<?php

declare(strict_types=1);

namespace Infrastructure\Conferencing;

use Domain\Scheduling\Service\OnlineMeetingGateways;
use Domain\Scheduling\Service\OnlineMeetingGateway;
use Domain\Scheduling\Exception\OnlineMeetingException;
use GuzzleHttp\ClientInterface;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class MeetingGateways implements OnlineMeetingGateways
{
    public function __construct(private ?ClientInterface $http = null)
    {
    }
    public function prepare(
        string $provider,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] ?array $old = null,
    ): array {
        try {
            if ($provider === "bbb") {
                return BigBlueButtonGateway::prepare($input, $old);
            }
            if ($provider === "zoom") {
                $c = [];
                foreach (["account_id", "client_id", "client_secret"] as $key) {
                    $value = $input[$key] ?? "";
                    if (!is_string($value)) {
                        throw new InvalidArgumentException();
                    }
                    $c[$key] = $value === "" ? $old[$key] ?? "" : $value;
                }
                if (
                    !preg_match(
                        '/^[A-Za-z0-9_-]{6,128}$/D',
                        $c["account_id"],
                    ) ||
                    !preg_match('/^[A-Za-z0-9_-]{6,128}$/D', $c["client_id"]) ||
                    !preg_match('/^[\x21-\x7e]{8,512}$/D', $c["client_secret"])
                ) {
                    throw new InvalidArgumentException();
                }
                $c["account_hash"] = hash("sha256", $c["account_id"]);
                return $c;
            }
            if ($provider !== "google") {
                throw new InvalidArgumentException();
            }
            $domain =
            $input["workspace_domain"] ?? ($old["workspace_domain"] ?? "");
            $json = $input["service_account_json"] ?? "";
            if (
                !is_string($domain) ||
                !preg_match(
                    '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/D',
                    $domain,
                ) ||
                strlen($domain) > 191 ||
                !is_string($json) ||
                strlen($json) > 16384
            ) {
                throw new InvalidArgumentException();
            }
            $key =
            $json === ""
            ? $old["service_account"] ?? []
            : json_decode($json, true, 8, JSON_THROW_ON_ERROR);
            if (
                !is_array($key) ||
                ($key["type"] ?? null) !== "service_account" ||
                ($key["token_uri"] ?? null) !==
                    "https://oauth2.googleapis.com/token" ||
                !is_string($key["client_email"] ?? null) ||
                !preg_match(
                    '/^[a-zA-Z0-9._-]+@[a-zA-Z0-9-]+\.iam\.gserviceaccount\.com$/D',
                    $key["client_email"],
                ) ||
                !is_string($key["project_id"] ?? null) ||
                !preg_match('/^[a-z0-9-]{6,64}$/D', $key["project_id"]) ||
                !is_string($key["private_key"] ?? null) ||
                strlen($key["private_key"]) > 8192
            ) {
                throw new InvalidArgumentException();
            }
            $private = @openssl_pkey_get_private($key["private_key"]);
            $details =
            $private === false ? false : openssl_pkey_get_details($private);
            if (
                !is_array($details) ||
                $details["type"] !== OPENSSL_KEYTYPE_RSA ||
                $details["bits"] < 2048
            ) {
                throw new InvalidArgumentException();
            }
            $safe = array_intersect_key(
                $key,
                array_flip([
                    "type",
                    "token_uri",
                    "client_email",
                    "project_id",
                    "private_key",
                ]),
            );
            return [
                "workspace_domain" => $domain,
                "service_account" => $safe,
                "account_hash" => hash(
                    "sha256",
                    $safe["project_id"] .
                        ":" .
                        $safe["client_email"] .
                        ":" .
                        $domain,
                ),
            ];
        } catch (Throwable) {
            throw new InvalidArgumentException(
                trans(
                    "Use complete, valid provider credentials; saved secrets can be left blank.",
                ),
            );
        }
    }
    public function make(
        string $provider,
        #[\SensitiveParameter] array $credentials,
    ): OnlineMeetingGateway {
        return match ($provider) {
            "bbb" => new BigBlueButtonGateway($credentials, $this->http),
            "zoom" => new ZoomMeetingGateway($credentials, $this->http),
            "google" => new GoogleMeetGateway($credentials, $this->http),
            default => throw new OnlineMeetingException(),
        };
    }
    public function __debugInfo(): array
    {
        return ["providers" => "[private meeting providers]"];
    }
}
