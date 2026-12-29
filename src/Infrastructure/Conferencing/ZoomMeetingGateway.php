<?php

declare(strict_types=1);

namespace Infrastructure\Conferencing;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Scheduling\Service\OnlineMeetingGateway;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Throwable;

/** Fixed TLS endpoints, isolated HTTP client, bounded responses and no blind write retries. */
final class ZoomMeetingGateway implements OnlineMeetingGateway
{
    private ?string $token = null;
    private ClientInterface $http;
    public function __construct(
        #[\SensitiveParameter] private readonly array $credentials,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client();
    }
    public function accountHash(): string
    {
        return hash("sha256", $this->credentials["account_id"]);
    }
    private function call(
        string $method,
        string $path,
        #[\SensitiveParameter] array $options = [],
    ): ?array {
        try {
            $r = $this->http->request(
                $method,
                "https://api.zoom.us/v2" . $path,
                [
                    "headers" => [
                        "Authorization" => "Bearer " . $this->accessToken(),
                    ],
                    "timeout" => 3,
                    "connect_timeout" => 1,
                    "allow_redirects" => false,
                    "http_errors" => false,
                    "stream" => true,
                    "read_timeout" => 1,
                    "debug" => false,
                ] + $options,
            );
            try {
                if ($r->getStatusCode() === 404 && $method === "GET") {
                    return null;
                }
                if ($r->getStatusCode() < 200 || $r->getStatusCode() >= 300) {
                    throw new OnlineMeetingException(
                        $method === "POST" &&
                        $r->getStatusCode() >= 400 &&
                        $r->getStatusCode() < 500
                            ? "refused"
                            : "unavailable",
                    );
                }
                if ($r->getStatusCode() === 204) {
                    return [];
                }
                return $this->json($r->getBody());
            } finally {
                $r->getBody()->close();
            }
        } catch (OnlineMeetingException $error) {
            throw $error;
        } catch (Throwable) {
            throw new OnlineMeetingException(
                $method === "POST" ? "uncertain" : "unavailable",
            );
        }
    }
    private function accessToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        try {
            $c = $this->credentials;
            $r = $this->http->request("POST", "https://zoom.us/oauth/token", [
                "headers" => [
                    "Authorization" =>
                        "Basic " .
                        base64_encode(
                            $c["client_id"] . ":" . $c["client_secret"],
                        ),
                ],
                "form_params" => [
                    "grant_type" => "account_credentials",
                    "account_id" => $c["account_id"],
                ],
                "timeout" => 3,
                "connect_timeout" => 1,
                "allow_redirects" => false,
                "http_errors" => false,
                "stream" => true,
                "read_timeout" => 1,
                "debug" => false,
            ]);
            try {
                if ($r->getStatusCode() !== 200) {
                    throw new OnlineMeetingException();
                }
                $data = $this->json($r->getBody());
                if (
                    !is_string($data["access_token"] ?? null) ||
                    strlen($data["access_token"]) > 4096 ||
                    $data["access_token"] === "" ||
                    preg_match('/[\x00-\x20\x7f]/', $data["access_token"]) ||
                    strtolower($data["token_type"] ?? "") !== "bearer"
                ) {
                    throw new OnlineMeetingException();
                }
                return $this->token = $data["access_token"];
            } finally {
                $r->getBody()->close();
            }
        } catch (Throwable) {
            throw new OnlineMeetingException();
        }
    }
    private function json(
        #[\SensitiveParameter] \Psr\Http\Message\StreamInterface $body,
    ): array {
        $bytes = "";
        $deadline = microtime(true) + 3;
        while (!$body->eof()) {
            if (microtime(true) > $deadline) {
                throw new OnlineMeetingException();
            }
            $chunk = $body->read(min(8192, 65537 - strlen($bytes)));
            if ($chunk === "" && !$body->eof()) {
                throw new OnlineMeetingException();
            }
            $bytes .= $chunk;
            if (strlen($bytes) > 65536) {
                throw new OnlineMeetingException();
            }
        }
        $data = json_decode(
            $bytes,
            true,
            20,
            JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING,
        );
        if (!is_array($data)) {
            throw new OnlineMeetingException();
        }
        return $data;
    }
    public function host(string $reference): array
    {
        if (!preg_match('/^[A-Za-z0-9@._+\-]{3,191}$/D', $reference)) {
            throw new OnlineMeetingException();
        }
        $r = $this->call("GET", "/users/" . rawurlencode($reference));
        if (
            $r === null ||
            !is_string($r["id"] ?? null) ||
            !preg_match('/^[A-Za-z0-9_-]{6,128}$/D', $r["id"]) ||
            !is_string($r["account_id"] ?? null) ||
            !hash_equals(
                $this->accountHash(),
                hash("sha256", $r["account_id"]),
            ) ||
            ($r["type"] ?? null) !== 2 ||
            ($r["status"] ?? null) !== "active"
        ) {
            throw new OnlineMeetingException();
        }
        $label = trim(
            (string) ($r["first_name"] ?? "") .
                " " .
                (string) ($r["last_name"] ?? ""),
        );
        if (
            $label === "" ||
            !mb_check_encoding($label, "UTF-8") ||
            mb_strlen($label) > 191 ||
            preg_match('/[\x00-\x1f\x7f]/', $label)
        ) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $r["id"],
            "label" => $label,
            "account_hash" => $this->accountHash(),
        ];
    }
    private function remote(#[\SensitiveParameter] array $r): array
    {
        $id = (string) ($r["id"] ?? "");
        if (
            !preg_match('/^[1-9][0-9]{8,10}$/D', $id) ||
            !is_string($r["uuid"] ?? null) ||
            !preg_match('~^[A-Za-z0-9+/=_-]{8,128}$~D', $r["uuid"]) ||
            !is_string($r["host_id"] ?? null) ||
            !is_string($r["topic"] ?? null) ||
            !is_string($r["start_time"] ?? null) ||
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',
                $r["start_time"],
            ) ||
            !is_int($r["duration"] ?? null) ||
            $r["duration"] < 1 ||
            $r["duration"] > 1440 ||
            !is_string($r["join_url"] ?? null) ||
            strlen($r["join_url"]) > 2048
        ) {
            throw new OnlineMeetingException();
        }
        $date = DateTimeImmutable::createFromFormat(
            "!Y-m-d\TH:i:s\Z",
            $r["start_time"],
            new DateTimeZone("UTC"),
        );
        if (
            $date === false ||
            $date->format("Y-m-d\TH:i:s\Z") !== $r["start_time"]
        ) {
            throw new OnlineMeetingException();
        }
        $u = parse_url($r["join_url"]);
        if (
            !is_array($u) ||
            ($u["scheme"] ?? "") !== "https" ||
            isset($u["user"], $u["pass"]) ||
            isset($u["user"]) ||
            isset($u["pass"]) ||
            isset($u["port"]) ||
            isset($u["fragment"]) ||
            !preg_match('/^(?:[a-z0-9-]+\.)?zoom\.us$/D', $u["host"] ?? "") ||
            ($u["path"] ?? "") !== "/j/" . $id ||
            preg_match('/[\x00-\x20\x7f]/', $r["join_url"])
        ) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $id,
            "uuid" => $r["uuid"],
            "host_id" => $r["host_id"],
            "topic" => $r["topic"],
            "starts_at" => new DateTimeImmutable($r["start_time"])
                ->setTimezone(new DateTimeZone("UTC"))
                ->format("Y-m-d\TH:i:s\Z"),
            "duration" => $r["duration"],
            "join_url" => $r["join_url"],
        ];
    }
    public function reference(array $plan): ?string
    {
        return null;
    }
    public function create(array $plan): array
    {
        try {
            $r = $this->call(
                "POST",
                "/users/" . rawurlencode($plan["host_id"]) . "/meetings",
                [
                    "json" => [
                        "topic" => $plan["topic"],
                        "type" => 2,
                        "start_time" => $plan["starts_at"],
                        "timezone" => "UTC",
                        "duration" => $plan["duration"],
                        "settings" => [
                            "waiting_room" => true,
                            "join_before_host" => false,
                            "mute_upon_entry" => true,
                            "host_video" => false,
                            "participant_video" => false,
                            "auto_recording" => "none",
                        ] + $this->alternates($plan),
                    ],
                ],
            );
            return $this->remote($r);
        } catch (OnlineMeetingException $error) {
            throw new OnlineMeetingException(
                $error->outcome === "refused" ? "refused" : "uncertain",
            );
        } catch (Throwable) {
            throw new OnlineMeetingException("uncertain");
        }
    }
    /** Team teaching: additional instructors' licensed Zoom users become alternative hosts, without Zoom email. */
    private function alternates(array $plan): array
    {
        $hosts = [];
        foreach ($plan["alternative_hosts"] ?? [] as $id) {
            if (
                is_string($id) &&
                preg_match('/^[A-Za-z0-9_-]{6,128}$/D', $id) &&
                $id !== $plan["host_id"]
            ) {
                $hosts[] = $id;
            }
        }
        return $hosts === []
        ? []
        : [
                "alternative_hosts" => implode(";", array_slice($hosts, 0, 20)),
                "alternative_hosts_email_notification" => false,
            ];
    }
    public function meeting(string $reference): ?array
    {
        if (!preg_match('/^[1-9][0-9]{8,10}$/D', $reference)) {
            throw new OnlineMeetingException();
        }
        $r = $this->call("GET", "/meetings/" . $reference);
        $remote = $r === null ? null : $this->remote($r);
        if ($remote !== null && $remote["id"] !== $reference) {
            throw new OnlineMeetingException();
        }
        return $remote;
    }
    public function remove(array $remote): void
    {
        $current = $this->meeting($remote["id"]);
        if ($current === null) {
            return;
        }
        if (
            $current["uuid"] !== $remote["uuid"] ||
            $current["host_id"] !== $remote["host_id"] ||
            $current["topic"] !== $remote["topic"]
        ) {
            throw new OnlineMeetingException();
        }
        $this->call("DELETE", "/meetings/" . $remote["id"]);
        if ($this->meeting($remote["id"]) !== null) {
            throw new OnlineMeetingException();
        }
    }
    public function launch(array $remote, array $participant): string
    {
        return $remote["join_url"];
    }
    public function __debugInfo(): array
    {
        return ["gateway" => "[private Zoom gateway]"];
    }
}
