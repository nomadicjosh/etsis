<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Scheduling\Exception\OnlineMeetingException;
use Domain\Shared\ValueObject\EntityId;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Conferencing\BigBlueButtonGateway;
use PHPUnit\Framework\TestCase;
use Tests\Support\FictionalBigBlueButton;

final class BigBlueButtonGatewayTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . "/Support/FictionalBigBlueButton.php";
    }
    private function plan(): array
    {
        return [
            "host_id" => hash("sha256", "fictional instructor"),
            "topic" => "Class session " . EntityId::generate()->value,
            "request_id" => EntityId::generate()->value,
            "starts_at" => "2026-08-10T17:00:00Z",
            "duration" => 60,
            "preparation_minutes" => 60,
        ];
    }
    public function testConfiguredPublicServerIsNormalizedAndBlankSecretRetainsOriginal(): void
    {
        $input = FictionalBigBlueButton::credentials();
        $input["server_url"] =
        "https://classes.college.example:443/bigbluebutton";
        $saved = BigBlueButtonGateway::prepare($input);
        self::assertSame(
            "https://classes.college.example/bigbluebutton/",
            $saved["server_url"],
        );
        self::assertSame(
            $saved,
            BigBlueButtonGateway::prepare(["shared_secret" => ""], $saved),
        );
        $changed = BigBlueButtonGateway::prepare(
            ["shared_secret" => "fictional-rotated-secret"],
            $saved,
        );
        self::assertSame($saved["account_hash"], $changed["account_hash"]);
        self::assertNotSame($saved["shared_secret"], $changed["shared_secret"]);
    }
    public function testInternalAddressesAndArbitraryEndpointComponentsAreRejected(): void
    {
        $bad = [
            ["server_address" => "127.0.0.1"],
            ["server_address" => "10.0.0.1"],
            ["server_address" => "169.254.169.254"],
            ["server_address" => "::1"],
            ["server_address" => "::ffff:127.0.0.1"],
            ["server_address" => "fc00::1"],
            ["server_url" => "http://classes.college.example/bigbluebutton/"],
            ["server_url" => "https://8.8.8.8/bigbluebutton/"],
            [
                "server_url" =>
                    "https://classes.college.example:8443/bigbluebutton/",
            ],
            [
                "server_url" =>
                    "https://user:pass@classes.college.example/bigbluebutton/",
            ],
            [
                "server_url" =>
                    "https://classes.college.example/bigbluebutton/?private=value",
            ],
            [
                "server_url" =>
                    "https://classes.college.example/../bigbluebutton/",
            ],
            ["prepare_before_minutes" => 14],
            ["prepare_before_minutes" => 1441],
        ];
        foreach ($bad as $change) {
            try {
                BigBlueButtonGateway::prepare(
                    array_replace(
                        FictionalBigBlueButton::credentials(),
                        $change,
                    ),
                );
                self::fail("Untrusted configuration accepted.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
    public function testSdkSignsPointRequestsAndCreateRetainsOnlyExactMinimizedRoomIdentity(): void
    {
        $server = new FictionalBigBlueButton();
        $factory = $server->factory();
        $gateway = $factory->make(
            "bbb",
            $factory->prepare("bbb", FictionalBigBlueButton::credentials()),
        );
        $p = $this->plan();
        self::assertSame($p["host_id"], $gateway->host($p["host_id"])["id"]);
        $remote = $gateway->create($p);
        self::assertSame(
            "etsis-" . hash("sha256", $p["request_id"]),
            $remote["id"],
        );
        self::assertStringNotContainsString("PRIVATE", json_encode($remote));
        self::assertNull($remote["join_url"]);
        self::assertSame($remote, $gateway->create($p));
        self::assertSame(
            [
                "isMeetingRunning",
                "getMeetingInfo",
                "create",
                "getMeetingInfo",
                "getMeetingInfo",
            ],
            array_column($server->calls, "method"),
        );
        $q = $server->calls[2]["data"];
        foreach (
            [
                "record",
                "autoStartRecording",
                "allowStartStopRecording",
                "allowPromoteGuestToModerator",
                "endWhenNoModerator",
            ] as $key
        ) {
            self::assertSame("false", $q[$key]);
        }
        self::assertSame("ASK_MODERATOR", $q["guestPolicy"]);
        self::assertSame("125", $q["meetingExpireIfNoUserJoinedInMinutes"]);
        foreach ($server->calls as $c) {
            self::assertSame(
                ["classes.college.example:443:8.8.8.8"],
                $c["options"]["curl"][CURLOPT_RESOLVE],
            );
            self::assertFalse($c["options"]["allow_redirects"]);
            self::assertTrue($c["options"]["verify"]);
            self::assertSame("", $c["options"]["proxy"]);
            self::assertSame(3, $c["options"]["timeout"]);
        }
    }
    public function testJoinUsesVerifiedInstanceSeparateRolesAndSessionScopedIdentity(): void
    {
        $server = new FictionalBigBlueButton();
        $factory = $server->factory();
        $gateway = $factory->make(
            "bbb",
            $factory->prepare("bbb", FictionalBigBlueButton::credentials()),
        );
        $remote = $gateway->create($this->plan());
        $id = EntityId::generate()->value;
        foreach (
            [false => "VIEWER", true => "MODERATOR"] as $moderator => $role
        ) {
            $url = $gateway->launch($remote, [
                "id" => $id,
                "name" => "Fictional Person",
                "moderator" => (bool) $moderator,
            ]);
            parse_str(parse_url($url, PHP_URL_QUERY), $q);
            self::assertSame($role, $q["role"]);
            self::assertSame($remote["create_time"], $q["createTime"]);
            self::assertSame("Fictional Person", $q["fullName"]);
            self::assertSame(
                hash("sha256", $remote["uuid"] . ":" . $id),
                $q["userID"],
            );
            self::assertSame($moderator ? "false" : "true", $q["guest"]);
            self::assertArrayNotHasKey("password", $q);
            self::assertStringNotContainsString($id, $url);
            self::assertStringNotContainsString(
                FictionalBigBlueButton::SECRET,
                $url,
            );
        }
        $server->rooms[$remote["id"]]["createTime"] = "1786381200001";
        $this->expectException(OnlineMeetingException::class);
        $gateway->launch($remote, [
            "id" => $id,
            "name" => "Fictional Person",
            "moderator" => true,
        ]);
    }
    public function testRemovalChecksOriginalInstanceAndConfirmsAbsenceWithoutPasswords(): void
    {
        $server = new FictionalBigBlueButton();
        $factory = $server->factory();
        $gateway = $factory->make(
            "bbb",
            $factory->prepare("bbb", FictionalBigBlueButton::credentials()),
        );
        $remote = $gateway->create($this->plan());
        $gateway->remove($remote);
        self::assertSame([], $server->rooms);
        self::assertSame(
            ["getMeetingInfo", "end", "getMeetingInfo"],
            array_slice(array_column($server->calls, "method"), -3),
        );
        self::assertArrayNotHasKey("password", $server->calls[4]["data"]);
    }
    public function testLostCreateResponseIsUncertainAndDoesNotRepeatRemoteCreation(): void
    {
        $server = new FictionalBigBlueButton();
        $server->loseCreateResponse = true;
        $factory = $server->factory();
        $gateway = $factory->make(
            "bbb",
            $factory->prepare("bbb", FictionalBigBlueButton::credentials()),
        );
        try {
            $gateway->create($this->plan());
            self::fail("Unknown effect accepted.");
        } catch (OnlineMeetingException $e) {
            self::assertSame("uncertain", $e->outcome);
            self::assertStringNotContainsString("PRIVATE", $e->getMessage());
        }
        self::assertSame(
            ["getMeetingInfo", "create"],
            array_column($server->calls, "method"),
        );
        self::assertCount(1, $server->rooms);
    }
    public function testUntrustedXmlRedirectsAndOversizedResponsesNeverExposeContents(): void
    {
        foreach (
            [
                new Response(302, ["Location" => "http://127.0.0.1/"]),
                new Response(
                    200,
                    [],
                    '<!DOCTYPE response [<!ENTITY x SYSTEM "file:///etc/passwd">]>' .
                    '<response><returncode>SUCCESS</returncode><running>&x;</running></response>',
                ),
                new Response(200, [], str_repeat("PRIVATE", 10000)),
                new Response(200, [], "<response>broken"),
                new Response(200, [], mb_convert_encoding("<response/>", "UTF-16LE", "UTF-8")),
                new Response(
                    200,
                    [],
                    "<response><returncode>SUCCESS</returncode>" .
                    "<returncode>SUCCESS</returncode><running>false</running></response>",
                ),
            ] as $response
        ) {
            $gateway = new BigBlueButtonGateway(
                BigBlueButtonGateway::prepare(
                    FictionalBigBlueButton::credentials(),
                ),
                new Client(["handler" => new MockHandler([$response])]),
            );
            try {
                $gateway->host(hash("sha256", "fictional"));
                self::fail("Untrusted response accepted.");
            } catch (OnlineMeetingException $e) {
                self::assertStringNotContainsString(
                    "PRIVATE",
                    $e->getMessage(),
                );
            }
        }
    }
}
