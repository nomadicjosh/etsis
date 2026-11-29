<?php

declare(strict_types=1);

namespace Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Conferencing\MeetingGateways;
use Psr\Http\Message\RequestInterface;

/** A fictional, in-memory BBB endpoint. No sockets or real class data. */
final class FictionalBigBlueButton
{
    public array $calls = [];
    public array $rooms = [];
    public ?\Closure $before = null;
    public bool $loseCreateResponse = false;
    public const SECRET = "fictional-bbb-secret-never-real";

    public static function credentials(): array
    {
        return [
            "server_url" => "https://classes.college.example/bigbluebutton/",
            "server_address" => "8.8.8.8",
            "shared_secret" => self::SECRET,
            "prepare_before_minutes" => 60,
        ];
    }
    public function factory(): MeetingGateways
    {
        return new MeetingGateways(
            new Client([
                "handler" => function (
                    RequestInterface $request,
                    array $options,
                ) {
                    $method = basename($request->getUri()->getPath());
                    $query = $request->getUri()->getQuery();
                    parse_str($query, $data);
                    $signed = preg_replace(
                        '/&checksum=[a-f0-9]+$/D',
                        "",
                        $query,
                    );
                    if (
                        ($data["checksum"] ?? "") !==
                        hash("sha256", $method . $signed . self::SECRET)
                    ) {
                        throw new \RuntimeException(
                            "Invalid fictional API signature.",
                        );
                    }
                    $this->calls[] = [
                        "method" => $method,
                        "data" => $data,
                        "options" => $options,
                    ];
                    ($this->before ?? static fn() => null)($method);
                    $id = $data["meetingID"] ?? "";
                    if ($method === "isMeetingRunning") {
                        $body = ["running" => "false"];
                    } elseif ($method === "create") {
                        $this->rooms[$id] ??= [
                            "meetingID" => $id,
                            "internalMeetingID" => hash("sha256", $id),
                            "createTime" => "1786381200000",
                            "meetingName" => $data["name"],
                            "metadata" => [
                                "etsis_host" => $data["meta_etsis_host"],
                                "etsis_start" => $data["meta_etsis_start"],
                                "etsis_duration" =>
                                    $data["meta_etsis_duration"],
                                "etsis_request" => $data["meta_etsis_request"],
                            ],
                            "attendees" => [
                                "attendee" => [
                                    "fullName" => "PRIVATE-OTHER-PERSON",
                                ],
                            ],
                            "moderatorPW" => "PRIVATE-PASSWORD",
                        ];
                        if ($this->loseCreateResponse) {
                            return Create::rejectionFor(
                                new \RuntimeException(
                                    "PRIVATE lost upstream response",
                                ),
                            );
                        }
                        $body = array_intersect_key(
                            $this->rooms[$id],
                            array_flip([
                                "meetingID",
                                "internalMeetingID",
                                "createTime",
                            ]),
                        );
                    } elseif ($method === "getMeetingInfo") {
                        $body = $this->rooms[$id] ?? null;
                    } elseif ($method === "end") {
                        unset($this->rooms[$id]);
                        $body = [];
                    } else {
                        throw new \RuntimeException(
                            "Unexpected fictional API operation.",
                        );
                    }
                    return Create::promiseFor(self::xml($body));
                },
            ]),
        );
    }
    public static function xml(?array $fields): Response
    {
        if ($fields === null) {
            return new Response(
                200,
                [],
                "<response><returncode>FAILED</returncode><messageKey>notFound</messageKey></response>",
            );
        }
        $xml = new \SimpleXMLElement(
            "<response><returncode>SUCCESS</returncode></response>",
        );
        $append = static function ($parent, array $items) use (&$append): void {
            foreach ($items as $key => $value) {
                if (is_array($value)) {
                    $append($parent->addChild($key), $value);
                } else {
                    $parent->addChild(
                        $key,
                        htmlspecialchars(
                            (string) $value,
                            ENT_XML1 | ENT_QUOTES,
                            "UTF-8",
                        ),
                    );
                }
            }
        };
        $append($xml, $fields);
        return new Response(
            200,
            ["Content-Type" => "application/xml"],
            $xml->asXML(),
        );
    }
}
