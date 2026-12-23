<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Shared\ValueObject\EntityId;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Conferencing\MeetingGateways;
use PHPUnit\Framework\TestCase;

final class OnlineMeetingGatewaysTest extends TestCase
{
    private array $calls = [];
    private function factory(array $responses): MeetingGateways
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->calls));
        return new MeetingGateways(new Client(["handler" => $stack]));
    }
    private function json(array $data, int $status = 200): Response
    {
        return new Response(
            $status,
            ["Content-Type" => "application/json"],
            json_encode($data, JSON_THROW_ON_ERROR),
        );
    }
    private function zoom(): array
    {
        return [
            "account_id" => "fictional-account",
            "client_id" => "fictional-client",
            "client_secret" => "fictional-secret",
        ];
    }
    private function plan(): array
    {
        return [
            "host_id" => "fictional-host",
            "starts_at" => "2026-08-10T17:00:00Z",
            "ends_at" => "2026-08-10T18:00:00Z",
            "duration" => 60,
            "topic" => "Class session " . EntityId::generate()->value,
            "request_id" => EntityId::generate()->value,
        ];
    }
    private function zoomRemote(array $plan): array
    {
        return [
            "id" => 12345678901,
            "uuid" => "fictional-instance",
            "host_id" => $plan["host_id"],
            "topic" => $plan["topic"],
            "start_time" => $plan["starts_at"],
            "duration" => 60,
            "join_url" => "https://example.zoom.us/j/12345678901?pwd=fictional",
            "start_url" => "PRIVATE-HOST-TOKEN",
            "password" => "PRIVATE-PASSWORD",
        ];
    }
    public function testZoomUsesFixedAccountEndpointsNoRecordingOrRostersAndRetainsOnlyJoinReceipt(): void
    {
        $plan = $this->plan();
        $remote = $this->zoomRemote($plan);
        $factory = $this->factory([
            $this->json([
                "access_token" => "fictional-token",
                "token_type" => "bearer",
            ]),
            $this->json([
                "id" => "fictional-host",
                "account_id" => "fictional-account",
                "type" => 2,
                "status" => "active",
                "first_name" => "Fictional",
                "last_name" => "Instructor",
            ]),
            $this->json($remote, 201),
            $this->json($remote),
            new Response(204),
            new Response(404),
        ]);
        $gateway = $factory->make(
            "zoom",
            $factory->prepare("zoom", $this->zoom()),
        );
        self::assertSame(
            "fictional-host",
            $gateway->host("instructor@example.invalid")["id"],
        );
        $receipt = $gateway->create($plan);
        self::assertStringNotContainsString("PRIVATE", json_encode($receipt));
        self::assertNull($gateway->reference($plan));
        $gateway->remove($receipt);
        self::assertCount(6, $this->calls);
        $sent = json_decode(
            (string) $this->calls[2]["request"]->getBody(),
            true,
        );
        self::assertFalse($sent["settings"]["join_before_host"]);
        self::assertTrue($sent["settings"]["waiting_room"]);
        self::assertSame("none", $sent["settings"]["auto_recording"]);
        self::assertArrayNotHasKey("registrants", $sent);
        foreach ($this->calls as $call) {
            self::assertContains($call["request"]->getUri()->getHost(), [
                "api.zoom.us",
                "zoom.us",
            ]);
            self::assertFalse($call["options"]["allow_redirects"]);
            self::assertSame(3, $call["options"]["timeout"]);
        }
    }
    public function testUncertainZoomCreateIsGenericAndNeverRetried(): void
    {
        $factory = $this->factory([
            $this->json([
                "access_token" => "fictional-token",
                "token_type" => "bearer",
            ]),
            new \GuzzleHttp\Exception\ConnectException(
                "PRIVATE upstream detail",
                new \GuzzleHttp\Psr7\Request("POST", "https://api.zoom.us/"),
            ),
        ]);
        $gateway = $factory->make(
            "zoom",
            $factory->prepare("zoom", $this->zoom()),
        );
        try {
            $gateway->create($this->plan());
            self::fail("Timeout was accepted.");
        } catch (OnlineMeetingException $e) {
            self::assertSame("uncertain", $e->outcome);
            self::assertStringNotContainsString("PRIVATE", $e->getMessage());
        }
        self::assertCount(2, $this->calls);
    }
    private function google(): array
    {
        static $key = null;
        if ($key === null) {
            $rsa = openssl_pkey_new([
                "private_key_bits" => 2048,
                "private_key_type" => OPENSSL_KEYTYPE_RSA,
            ]);
            openssl_pkey_export($rsa, $key);
        }
        return [
            "workspace_domain" => "college.example",
            "service_account_json" => json_encode(
                [
                    "type" => "service_account",
                    "project_id" => "fictional-project",
                    "private_key" => $key,
                    "client_email" =>
                        "fictional@fictional-project.iam.gserviceaccount.com",
                    "token_uri" => "https://oauth2.googleapis.com/token",
                ],
                JSON_THROW_ON_ERROR,
            ),
        ];
    }
    public function testGoogleUsesDelegatedOfficialAuthAndDeterministicPrivateCalendarEventsWithoutInvites(): void
    {
        $plan = $this->plan();
        $plan["host_id"] = "instructor@college.example";
        $eventId = hash("sha256", "etsis-meeting:" . $plan["request_id"]);
        $remote = [
            "id" => $eventId,
            "iCalUID" => $eventId . "@google.com",
            "summary" => $plan["topic"],
            "start" => ["dateTime" => $plan["starts_at"]],
            "end" => ["dateTime" => $plan["ends_at"]],
            "hangoutLink" => "https://meet.google.com/abc-defg-hij",
        ];
        $factory = $this->factory([
            $this->json([
                "access_token" => "fictional-token",
                "expires_in" => 3600,
                "token_type" => "Bearer",
            ]),
            $this->json([
                "id" => $plan["host_id"],
                "accessRole" => "owner",
                "conferenceProperties" => [
                    "allowedConferenceSolutionTypes" => ["hangoutsMeet"],
                ],
            ]),
            new Response(404),
            $this->json($remote),
            $this->json($remote),
            $this->json($remote),
            new Response(204),
            new Response(410),
        ]);
        $gateway = $factory->make(
            "google",
            $factory->prepare("google", $this->google()),
        );
        $gateway->host($plan["host_id"]);
        $receipt = $gateway->create($plan);
        self::assertSame(
            "instructor@college.example|" . $eventId,
            $receipt["id"],
        );
        self::assertSame($receipt, $gateway->create($plan)); // Existing deterministic event requires no second POST.
        $gateway->remove($receipt);
        self::assertCount(8, $this->calls);
        parse_str((string) $this->calls[0]["request"]->getBody(), $oauth);
        $parts = explode(".", $oauth["assertion"]);
        $claims = json_decode(
            base64_decode(strtr($parts[1], "-_", "+/")),
            true,
        );
        self::assertSame($plan["host_id"], $claims["sub"]);
        self::assertSame("https://oauth2.googleapis.com/token", $claims["aud"]);
        self::assertStringContainsString("calendar.events", $claims["scope"]);
        $create = $this->calls[3]["request"];
        $sent = json_decode((string) $create->getBody(), true);
        self::assertSame($eventId, $sent["id"]);
        self::assertSame("private", $sent["visibility"]);
        self::assertArrayNotHasKey("attendees", $sent);
        self::assertStringContainsString(
            "sendUpdates=none",
            $create->getUri()->getQuery(),
        );
        self::assertStringContainsString(
            "conferenceDataVersion=1",
            $create->getUri()->getQuery(),
        );
        self::assertSame(
            "hangoutsMeet",
            $sent["conferenceData"]["createRequest"]["conferenceSolutionKey"][
                "type"
            ],
        );
        foreach ($this->calls as $call) {
            self::assertContains($call["request"]->getUri()->getHost(), [
                "oauth2.googleapis.com",
                "www.googleapis.com",
            ]);
            self::assertFalse($call["options"]["allow_redirects"]);
        }
    }
    public function testGoogleRejectsUntrustedCredentialEndpointsAndOutOfDomainSubjectsWithoutNetwork(): void
    {
        $factory = $this->factory([]);
        $input = $this->google();
        $json = json_decode($input["service_account_json"], true);
        $json["token_uri"] = "http://127.0.0.1/private";
        $input["service_account_json"] = json_encode($json);
        try {
            $factory->prepare("google", $input);
            self::fail("Untrusted credential endpoint accepted.");
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->calls);
        }
        $gateway = $factory->make(
            "google",
            $factory->prepare("google", $this->google()),
        );
        try {
            $gateway->host("instructor@outside.example");
            self::fail("External host accepted.");
        } catch (OnlineMeetingException) {
            self::assertSame([], $this->calls);
        }
    }
    public function testOversizedZoomResponseFailsBeforeExposingAnyUpstreamBody(): void
    {
        $factory = $this->factory([
            new Response(200, [], str_repeat("PRIVATE", 10000)),
        ]);
        $gateway = $factory->make(
            "zoom",
            $factory->prepare("zoom", $this->zoom()),
        );
        $this->expectException(OnlineMeetingException::class);
        $gateway->host("fictional-host");
    }
}
