<?php

declare(strict_types=1);

namespace Infrastructure\Conferencing;

use BigBlueButton\Enum\GuestPolicy;
use BigBlueButton\Enum\HashingAlgorithm;
use BigBlueButton\Enum\Role;
use BigBlueButton\Parameters\CreateMeetingParameters;
use BigBlueButton\Parameters\EndMeetingParameters;
use BigBlueButton\Parameters\GetMeetingInfoParameters;
use BigBlueButton\Parameters\IsMeetingRunningParameters;
use BigBlueButton\Parameters\JoinMeetingParameters;
use BigBlueButton\Util\UrlBuilder;
use DateTimeImmutable;
use DateTimeZone;
use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Scheduling\Service\OnlineMeetingGateway;
use Domain\Scheduling\Service\OnlineMeetingSource;
use Domain\Shared\ValueObject\EntityId;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Handler\CurlHandler;
use InvalidArgumentException;
use SimpleXMLElement;
use Throwable;

/** Explicitly configured, TLS-verified and address-pinned institutional BBB server. */
final class BigBlueButtonGateway implements OnlineMeetingGateway
{
    private ClientInterface $http;
    private UrlBuilder $urls;

    public function __construct(
        #[\SensitiveParameter] private readonly array $credentials,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new Client(["handler" => new CurlHandler()]);
        $this->urls = new UrlBuilder(
            $credentials["shared_secret"],
            $credentials["server_url"],
            HashingAlgorithm::SHA_256,
        );
    }
    public static function prepare(
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] ?array $old = null,
    ): array {
        $url = $input["server_url"] ?? ($old["server_url"] ?? "");
        $address = $input["server_address"] ?? ($old["server_address"] ?? "");
        $secret = $input["shared_secret"] ?? "";
        $ahead =
        $input["prepare_before_minutes"] ??
        ($old["prepare_before_minutes"] ?? 60);
        $secret = $secret === "" ? $old["shared_secret"] ?? "" : $secret;
        if (
            !is_string($url) ||
            strlen($url) > 240 ||
            !is_string($address) ||
            filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_GLOBAL_RANGE,
            ) === false ||
            !is_string($secret) ||
            !preg_match('/^[\x21-\x7e]{16,512}$/D', $secret) ||
            (!is_int($ahead) && !is_string($ahead))
        ) {
            throw new InvalidArgumentException();
        }
        $parts = parse_url($url);
        if (
            !is_array($parts) ||
            ($parts["scheme"] ?? null) !== "https" ||
            !preg_match(
                '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/D',
                $parts["host"] ?? "",
            ) ||
            isset($parts["user"]) ||
            isset($parts["pass"]) ||
            isset($parts["query"]) ||
            isset($parts["fragment"]) ||
            (isset($parts["port"]) && $parts["port"] !== 443) ||
            !preg_match(
                '~^/(?:[a-zA-Z0-9_-]+/)*bigbluebutton/?$~D',
                $parts["path"] ?? "",
            )
        ) {
            throw new InvalidArgumentException();
        }
        $ahead = filter_var($ahead, FILTER_VALIDATE_INT);
        if ($ahead === false || $ahead < 15 || $ahead > 1440) {
            throw new InvalidArgumentException();
        }
        $url = "https://" . $parts["host"] . rtrim($parts["path"], "/") . "/";
        return [
            "server_url" => $url,
            "server_address" => $address,
            "shared_secret" => $secret,
            "prepare_before_minutes" => $ahead,
            "account_hash" => hash("sha256", $url),
        ];
    }
    public function accountHash(): string
    {
        return $this->credentials["account_hash"];
    }
    private function call(#[\SensitiveParameter] string $url): ?SimpleXMLElement
    {
        $body = null;
        try {
            // Credentials cannot choose another path, port, scheme, resolver target or proxy.
            if (
                !str_starts_with(
                    $url,
                    $this->credentials["server_url"] . "api/",
                )
            ) {
                throw new OnlineMeetingException();
            }
            $host = parse_url($this->credentials["server_url"], PHP_URL_HOST);
            $ip = $this->credentials["server_address"];
            $pin = str_contains($ip, ":") ? "[" . $ip . "]" : $ip;
            $response = $this->http->request("GET", $url, [
                "headers" => [
                    "Accept" => "application/xml",
                    "Accept-Encoding" => "identity",
                ],
                "timeout" => 3,
                "connect_timeout" => 1,
                "read_timeout" => 1,
                "verify" => true,
                "allow_redirects" => false,
                "http_errors" => false,
                "stream" => true,
                "debug" => false,
                "cookies" => false,
                "proxy" => "",
                "decode_content" => false,
                "curl" => [
                    CURLOPT_RESOLVE => [$host . ":443:" . $pin],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                ],
            ]);
            $body = $response->getBody();
            if (
                $response->getStatusCode() !== 200 ||
                (int) $response->getHeaderLine("Content-Length") > 65536 ||
                !in_array(
                    strtolower($response->getHeaderLine("Content-Encoding")),
                    ["", "identity"],
                    true,
                )
            ) {
                throw new OnlineMeetingException();
            }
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
            if (
                !mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0")
                || preg_match("/<!\s*(?:DOCTYPE|ENTITY)/i", $bytes)
            ) {
                throw new OnlineMeetingException();
            }
            $previous = libxml_use_internal_errors(true);
            try {
                $xml = simplexml_load_string(
                    $bytes,
                    SimpleXMLElement::class,
                    LIBXML_NONET | LIBXML_NOBLANKS,
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            if (
                $xml === false ||
                $xml->getName() !== "response" ||
                count($xml->returncode) !== 1
            ) {
                throw new OnlineMeetingException();
            }
            if (
                (string) $xml->returncode === "FAILED" &&
                (string) $xml->messageKey === "notFound"
            ) {
                return null;
            }
            if ((string) $xml->returncode !== "SUCCESS") {
                throw new OnlineMeetingException("refused");
            }
            return $xml;
        } catch (OnlineMeetingException $error) {
            throw $error;
        } catch (Throwable) {
            throw new OnlineMeetingException();
        } finally {
            $body?->close();
        }
    }
    public function host(string $reference): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $reference)) {
            throw new OnlineMeetingException();
        }
        $xml = $this->call(
            $this->urls->getIsMeetingRunningUrl(
                new IsMeetingRunningParameters("etsis-connection-check"),
            ),
        );
        if (
            $xml === null ||
            !in_array((string) $xml->running, ["true", "false"], true)
        ) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $reference,
            "label" => "SIS instructor",
            "account_hash" => $this->accountHash(),
        ];
    }
    public function reference(array $plan): string
    {
        new EntityId($plan["request_id"]);
        return "etsis-" . hash("sha256", $plan["request_id"]);
    }
    public function create(array $plan): array
    {
        try {
            $id = $this->reference($plan);
            $existing = $this->meeting($id);
            if ($existing !== null) {
                if (!OnlineMeetingSource::matches($existing, $plan)) {
                    throw new OnlineMeetingException("uncertain");
                }
                return $existing;
            }
            $lifetime = $plan["duration"] + $plan["preparation_minutes"] + 5;
            $params = new CreateMeetingParameters($id, $plan["topic"]);
            $params
                ->setRecord(false)
                ->setAutoStartRecording(false)
                ->setAllowStartStopRecording(false)
                ->setMuteOnStart(true)
                ->setGuestPolicy(GuestPolicy::ASK_MODERATOR)
                ->setAllowPromoteGuestToModerator(false)
                ->setEndWhenNoModerator(false)
                ->setDuration($lifetime)
                ->setMeetingExpireIfNoUserJoinedInMinutes($lifetime)
                ->setMeetingExpireWhenLastUserLeftInMinutes($lifetime);
            foreach (
                [
                    "host" => $plan["host_id"],
                    "start" => $plan["starts_at"],
                    "duration" => (string) $plan["duration"],
                    "request" => $plan["request_id"],
                ] as $key => $value
            ) {
                $params->addMeta("etsis_" . $key, $value);
            }
            $created =
            $this->call($this->urls->getCreateMeetingUrl($params)) ??
            throw new OnlineMeetingException();
            $remote = $this->meeting($id) ?? throw new OnlineMeetingException();
            if (
                (string) $created->meetingID !== $id ||
                (string) $created->internalMeetingID !== $remote["uuid"] ||
                (string) $created->createTime !== $remote["create_time"] ||
                !OnlineMeetingSource::matches($remote, $plan)
            ) {
                throw new OnlineMeetingException("uncertain");
            }
            return $remote;
        } catch (Throwable $error) {
            throw new OnlineMeetingException(
                $error instanceof OnlineMeetingException &&
                $error->outcome === "refused"
                    ? "refused"
                    : "uncertain",
            );
        }
    }
    public function meeting(string $reference): ?array
    {
        if (!preg_match('/^etsis-[a-f0-9]{64}$/D', $reference)) {
            throw new OnlineMeetingException();
        }
        $x = $this->call(
            $this->urls->getMeetingInfoUrl(
                new GetMeetingInfoParameters($reference)->setLimit(1),
            ),
        );
        if ($x === null || (string) $x->hasBeenForciblyEnded === "true") {
            return null;
        }
        foreach (
            [
                "meetingID",
                "internalMeetingID",
                "createTime",
                "meetingName",
                "metadata",
            ] as $field
        ) {
            if (count($x->{$field}) !== 1) {
                throw new OnlineMeetingException();
            }
        }
        foreach (
            ["etsis_host", "etsis_start", "etsis_duration", "etsis_request"] as $field
        ) {
            if (count($x->metadata->{$field}) !== 1) {
                throw new OnlineMeetingException();
            }
        }
        $id = (string) $x->meetingID;
        $uuid = (string) $x->internalMeetingID;
        $created = (string) $x->createTime;
        $host = (string) $x->metadata->etsis_host;
        $start = (string) $x->metadata->etsis_start;
        $duration = (string) $x->metadata->etsis_duration;
        $request = (string) $x->metadata->etsis_request;
        $topic = (string) $x->meetingName;
        if (
            $id !== $reference ||
            !preg_match('/^[a-zA-Z0-9_-]{8,191}$/D', $uuid) ||
            !preg_match('/^[0-9]{13,15}$/D', $created) ||
            !preg_match('/^[a-f0-9]{64}$/D', $host) ||
            !preg_match('/^[1-9][0-9]{0,3}$/D', $duration) ||
            (int) $duration > 1440 ||
            !preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $request) ||
            $reference !== "etsis-" . hash("sha256", $request) ||
            !preg_match('/^Class session [0-9A-HJKMNP-TV-Z]{26}$/D', $topic)
        ) {
            throw new OnlineMeetingException();
        }
        $date = DateTimeImmutable::createFromFormat(
            "!Y-m-d\TH:i:s\Z",
            $start,
            new DateTimeZone("UTC"),
        );
        if ($date === false || $date->format("Y-m-d\TH:i:s\Z") !== $start) {
            throw new OnlineMeetingException();
        }
        return [
            "id" => $id,
            "uuid" => $uuid,
            "create_time" => $created,
            "host_id" => $host,
            "topic" => $topic,
            "starts_at" => $start,
            "duration" => (int) $duration,
            "join_url" => null,
        ];
    }
    public function remove(array $remote): void
    {
        $current = $this->meeting($remote["id"]);
        if ($current === null) {
            return;
        }
        $this->same($current, $remote);
        $ended = $this->call(
            $this->urls->getEndMeetingURL(
                new EndMeetingParameters($remote["id"]),
            ),
        );
        if ($ended === null || $this->meeting($remote["id"]) !== null) {
            throw new OnlineMeetingException();
        }
    }
    private function same(array $a, array $b): void
    {
        if (
            $a["id"] !== $b["id"] ||
            $a["uuid"] !== $b["uuid"] ||
            $a["create_time"] !== $b["create_time"] ||
            $a["host_id"] !== $b["host_id"] ||
            $a["topic"] !== $b["topic"] ||
            $a["starts_at"] !== $b["starts_at"] ||
            $a["duration"] !== $b["duration"]
        ) {
            throw new OnlineMeetingException("mismatch");
        }
    }
    public function launch(
        array $remote,
        #[\SensitiveParameter] array $participant,
    ): string {
        $current =
        $this->meeting($remote["id"]) ??
        throw new OnlineMeetingException("missing");
        $this->same($current, $remote);
        $params = new JoinMeetingParameters(
            $remote["id"],
            $participant["name"],
            $participant["moderator"] ? Role::MODERATOR : Role::VIEWER,
        );
        $params
            ->setCreationTime((float) $remote["create_time"])
            ->setUserId(
                hash("sha256", $remote["uuid"] . ":" . $participant["id"]),
            )
            ->setRedirect(true)
            ->setGuest(!$participant["moderator"]);
        return $this->urls->getJoinMeetingURL($params);
    }
    public function __debugInfo(): array
    {
        return ["gateway" => "[private BigBlueButton connection]"];
    }
}
