<?php

declare(strict_types=1);

namespace Infrastructure\Conferencing;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Scheduling\Service\OnlineMeetingGateway;
use Google\Auth\Credentials\ServiceAccountCredentials;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Throwable;

/** Workspace-delegated Calendar events with provider-generated Meet conferences. No attendee invitations. */
final class GoogleMeetGateway implements OnlineMeetingGateway
{
    private ClientInterface $http;
    private array $tokens = [];
    public function __construct(
        #[\SensitiveParameter] private readonly array $credentials,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client();
    }
    public function accountHash(): string
    {
        return $this->credentials["account_hash"];
    }
    private function subject(string $subject): string
    {
        if (
            strlen($subject) > 191 ||
            filter_var($subject, FILTER_VALIDATE_EMAIL) === false ||
            strtolower($subject) !== $subject ||
            substr(strrchr($subject, "@"), 1) !==
                $this->credentials["workspace_domain"]
        ) {
            throw new OnlineMeetingException();
        }
        return $subject;
    }
    private function json(
        #[\SensitiveParameter] \Psr\Http\Message\StreamInterface $body,
    ): array {
        try {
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
            $data = json_decode($bytes, true, 20, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new OnlineMeetingException();
            }
            return $data;
        } finally {
            $body->close();
        }
    }
    private function token(string $subject): string
    {
        if (isset($this->tokens[$subject])) {
            return $this->tokens[$subject];
        }
        try {
            $c = new ServiceAccountCredentials(
                [
                    "https://www.googleapis.com/auth/calendar.events",
                    "https://www.googleapis.com/auth/calendar.calendarlist.readonly",
                ],
                $this->credentials["service_account"],
                $this->subject($subject),
            );
            $token = $c->fetchAuthToken(function (
                RequestInterface $request,
                array $options = [],
            ) {
                if (
                    (string) $request->getUri() !==
                    "https://oauth2.googleapis.com/token"
                ) {
                    throw new OnlineMeetingException();
                }
                $r = $this->http->send($request, [
                    "timeout" => 3,
                    "connect_timeout" => 1,
                    "allow_redirects" => false,
                    "http_errors" => false,
                    "stream" => true,
                    "read_timeout" => 1,
                    "debug" => false,
                ]);
                if ($r->getStatusCode() !== 200) {
                    $r->getBody()->close();
                    throw new OnlineMeetingException();
                }
                return new Response(
                    200,
                    ["Content-Type" => "application/json"],
                    json_encode(
                        $this->json($r->getBody()),
                        JSON_THROW_ON_ERROR,
                    ),
                );
            });
            if (
                !is_string($token["access_token"] ?? null) ||
                strlen($token["access_token"]) > 4096 ||
                $token["access_token"] === "" ||
                preg_match('/[\x00-\x20\x7f]/', $token["access_token"])
            ) {
                throw new OnlineMeetingException();
            }
            if (count($this->tokens) >= 4) {
                $this->tokens = [];
            }
            return $this->tokens[$subject] = $token["access_token"];
        } catch (Throwable) {
            throw new OnlineMeetingException();
        }
    }
    private function call(
        string $subject,
        string $method,
        string $path,
        #[\SensitiveParameter] array $options = [],
    ): ?array {
        try {
            $token = $this->token($subject);
            $r = $this->http->request(
                $method,
                "https://www.googleapis.com/calendar/v3" . $path,
                [
                    "headers" => ["Authorization" => "Bearer " . $token],
                    "timeout" => 3,
                    "connect_timeout" => 1,
                    "allow_redirects" => false,
                    "http_errors" => false,
                    "stream" => true,
                    "read_timeout" => 1,
                    "debug" => false,
                ] + $options,
            );
            if (
                in_array($r->getStatusCode(), [404, 410], true) &&
                $method === "GET"
            ) {
                $r->getBody()->close();
                return null;
            }
            if ($r->getStatusCode() < 200 || $r->getStatusCode() >= 300) {
                $status = $r->getStatusCode();
                $r->getBody()->close();
                throw new OnlineMeetingException(
                    $method === "POST" && $status >= 400 && $status < 500
                        ? "refused"
                        : "unavailable",
                );
            }
            if ($r->getStatusCode() === 204) {
                $r->getBody()->close();
                return [];
            }
            return $this->json($r->getBody());
        } catch (OnlineMeetingException $error) {
            throw $error;
        } catch (Throwable) {
            throw new OnlineMeetingException(
                $method === "POST" ? "uncertain" : "unavailable",
            );
        }
    }
    public function host(string $reference): array
    {
        $this->subject($reference);
        $r = $this->call($reference, "GET", "/users/me/calendarList/primary");
        if (
            $r === null ||
            ($r["id"] ?? null) !== $reference ||
            ($r["accessRole"] ?? null) !== "owner" ||
            !in_array(
                "hangoutsMeet",
                $r["conferenceProperties"]["allowedConferenceSolutionTypes"] ??
                    [],
                true,
            )
        ) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $reference,
            "label" => $reference,
            "account_hash" => $this->accountHash(),
        ];
    }
    private function path(string $reference): array
    {
        $parts = explode("|", $reference);
        if (
            count($parts) !== 2 ||
            !preg_match('/^[a-v0-9]{5,1024}$/D', $parts[1])
        ) {
            throw new OnlineMeetingException();
        }
        return [
            $this->subject($parts[0]),
            "/calendars/" . rawurlencode($parts[0]) . "/events/" . $parts[1],
        ];
    }
    public function reference(array $plan): string
    {
        return $plan["host_id"] .
        "|" .
        hash("sha256", "etsis-meeting:" . $plan["request_id"]);
    }
    private function remote(
        string $subject,
        #[\SensitiveParameter] array $r,
    ): ?array {
        if (($r["status"] ?? null) === "cancelled") {
            return null;
        }
        if (
            !is_string($r["id"] ?? null) ||
            !preg_match('/^[a-v0-9]{5,1024}$/D', $r["id"]) ||
            !is_string($r["iCalUID"] ?? null) ||
            strlen($r["iCalUID"]) > 1200 ||
            $r["iCalUID"] === "" ||
            preg_match('/[\x00-\x20\x7f]/', $r["iCalUID"]) ||
            !is_string($r["summary"] ?? null) ||
            !is_string($r["start"]["dateTime"] ?? null) ||
            !is_string($r["end"]["dateTime"] ?? null)
        ) {
            throw new OnlineMeetingException();
        }
        $start = $this->instant($r["start"]["dateTime"]);
        $end = $this->instant($r["end"]["dateTime"]);
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        $url = $r["hangoutLink"] ?? null;
        $pending =
        ($r["conferenceData"]["createRequest"]["status"]["statusCode"] ??
        null) ===
        "pending";
        if (
            $seconds < 60 ||
            $seconds > 86400 ||
            $seconds % 60 !== 0 ||
            (!$pending &&
                (!is_string($url) ||
                    !preg_match(
                        '~^https://meet\.google\.com/[a-z]{3}-[a-z]{4}-[a-z]{3}$~D',
                        $url,
                    )))
        ) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $subject . "|" . $r["id"],
            "uuid" => $r["iCalUID"],
            "host_id" => $subject,
            "topic" => $r["summary"],
            "starts_at" => $start
                ->setTimezone(new DateTimeZone("UTC"))
                ->format("Y-m-d\TH:i:s\Z"),
            "duration" => intdiv($seconds, 60),
            "join_url" => $pending ? null : $url,
            "pending" => $pending,
        ];
    }
    private function instant(string $value): DateTimeImmutable
    {
        if (
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',
                $value,
            )
        ) {
            throw new OnlineMeetingException();
        }
        $date = new DateTimeImmutable($value);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $errors !== false &&
            ($errors["warning_count"] > 0 || $errors["error_count"] > 0)
        ) {
            throw new OnlineMeetingException();
        }
        return $date;
    }
    public function create(array $plan): array
    {
        try {
            $existing = $this->meeting($this->reference($plan));
            if ($existing !== null) {
                return $existing;
            }
            [, $path] = $this->path($this->reference($plan));
            $event = $this->call(
                $plan["host_id"],
                "POST",
                substr($path, 0, strrpos($path, "/")) .
                    "?conferenceDataVersion=1&sendUpdates=none",
                [
                    "json" => [
                        "id" => substr(
                            $this->reference($plan),
                            strrpos($this->reference($plan), "|") + 1,
                        ),
                        "summary" => $plan["topic"],
                        "visibility" => "private",
                        "transparency" => "opaque",
                        "start" => [
                            "dateTime" => $plan["starts_at"],
                            "timeZone" => "UTC",
                        ],
                        "end" => [
                            "dateTime" => $plan["ends_at"],
                            "timeZone" => "UTC",
                        ],
                        "guestsCanInviteOthers" => false,
                        "guestsCanSeeOtherGuests" => false,
                        "conferenceData" => [
                            "createRequest" => [
                                "requestId" => $plan["request_id"],
                                "conferenceSolutionKey" => [
                                    "type" => "hangoutsMeet",
                                ],
                            ],
                        ],
                    ],
                ],
            );
            $remote =
            $this->remote($plan["host_id"], $event) ??
            throw new OnlineMeetingException();
            if ($remote["id"] !== $this->reference($plan)) {
                throw new OnlineMeetingException();
            }
            return $remote;
        } catch (OnlineMeetingException $error) {
            throw new OnlineMeetingException(
                $error->outcome === "refused" ? "refused" : "uncertain",
            );
        } catch (Throwable) {
            throw new OnlineMeetingException("uncertain");
        }
    }
    public function meeting(string $reference): ?array
    {
        [$subject, $path] = $this->path($reference);
        $r = $this->call($subject, "GET", $path);
        $remote = $r === null ? null : $this->remote($subject, $r);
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
            $current["topic"] !== $remote["topic"]
        ) {
            throw new OnlineMeetingException();
        }
        [$subject, $path] = $this->path($remote["id"]);
        $this->call($subject, "DELETE", $path . "?sendUpdates=none");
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
        return ["gateway" => "[private Google Meet gateway]"];
    }
}
