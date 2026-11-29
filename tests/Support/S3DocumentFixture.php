<?php

declare(strict_types=1);

namespace Tests\Support;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Domain\Communications\Service\MessageCipher;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Admissions\S3DocumentStores;

/** Only fictional encrypted bytes; the AWS transport cannot reach the network. */
final class S3DocumentFixture
{
    public array $objects = [];
    public array $current = [];
    public array $calls = [];
    public bool $public = false;
    public bool $versioned = true;
    public bool $denyGet = false;
    public bool $denyDelete = false;
    public bool $ambiguousPut = false;
    public bool $wrongVersion = false;
    public bool $wrongEncryption = false;
    public bool $oversized = false;
    public int $sequence = 0;
    public array $stores;
    public ?\Closure $beforeRequest = null;

    public function __construct()
    {
        $this->stores = [
            "primary" => [
                "region" => "us-east-1",
                "bucket" => "fictional-private-documents",
                "prefix" => "fictional-campus",
                "owner" => "123456789012",
                "encryption" => "AES256",
                "kms_key" => null,
            ],
            "later" => [
                "region" => "us-east-1",
                "bucket" => "fictional-later-documents",
                "prefix" => "later-campus",
                "owner" => "123456789012",
                "encryption" => "AES256",
                "kms_key" => null,
            ],
        ];
    }

    public function config(string $default = "primary"): S3DocumentStores
    {
        return new S3DocumentStores(
            ["default" => $default, "stores" => $this->stores],
            function () {
                $handler = new MockHandler();
                $handle = function ($command) use (&$handler, &$handle) {
                    $handler->append($handle);
                    $op = $command->getName();
                    ($this->beforeRequest ?? static fn() => null)();
                    $this->calls[] = [
                        "operation" => $op,
                        "key" => $command["Key"] ?? null,
                        "bucket" => $command["Bucket"],
                        "version" => $command["VersionId"] ?? null,
                        "if_none_match" => $command["IfNoneMatch"] ?? null,
                        "owner" => $command["ExpectedBucketOwner"] ?? null,
                        "range" => $command["Range"] ?? null,
                        "sse" => $command["ServerSideEncryption"] ?? null,
                    ];
                    $error = static fn(
                        int $status,
                        string $code,
                        bool $connection = false,
                    ): S3Exception => new S3Exception(
                        "FICTIONAL.PRIVATE.UPSTREAM.RESPONSE",
                        $command,
                        [
                            "code" => $code,
                            "response" => new Response($status),
                            "connection_error" => $connection,
                        ],
                    );
                    if ($op === "GetPublicAccessBlock") {
                        return new Result([
                            "PublicAccessBlockConfiguration" => array_fill_keys(
                                [
                                    "BlockPublicAcls",
                                    "IgnorePublicAcls",
                                    "BlockPublicPolicy",
                                    "RestrictPublicBuckets",
                                ],
                                !$this->public,
                            ),
                        ]);
                    }
                    if ($op === "GetBucketVersioning") {
                        return new Result([
                            "Status" => $this->versioned
                                ? "Enabled"
                                : "Suspended",
                        ]);
                    }
                    $key = $command["Bucket"] . "/" . $command["Key"];
                    if ($op === "PutObject") {
                        if (isset($this->current[$key])) {
                            throw $error(412, "PreconditionFailed");
                        }
                        $version = "fictional-version-" . ++$this->sequence;
                        $this->objects[$key][$version] = [
                            "Body" => (string) $command["Body"],
                            "ServerSideEncryption" =>
                                $command["ServerSideEncryption"],
                            "SSEKMSKeyId" => $command["SSEKMSKeyId"] ?? null,
                        ];
                        $this->current[$key] = $version;
                        if ($this->ambiguousPut) {
                            throw $error(503, "FictionalTimeout", true);
                        }
                        return new Result(["VersionId" => $version]);
                    }
                    $version =
                        $command["VersionId"] ?? ($this->current[$key] ?? null);
                    if ($op === "GetObject") {
                        if ($this->denyGet) {
                            throw $error(403, "AccessDenied");
                        }
                        $o = $this->objects[$key][$version] ?? null;
                        if ($o === null) {
                            throw $error(404, "NoSuchKey");
                        }
                        return new Result([
                            "Body" => Utils::streamFor($o["Body"]),
                            "ContentLength" => $this->oversized
                                ? 100000000
                                : strlen($o["Body"]),
                            "VersionId" => $this->wrongVersion
                                ? "substituted-version"
                                : $version,
                            "ServerSideEncryption" => $this->wrongEncryption
                                ? "aws:kms"
                                : $o["ServerSideEncryption"],
                            "SSEKMSKeyId" => $o["SSEKMSKeyId"],
                        ]);
                    }
                    if ($op === "DeleteObject") {
                        if ($this->denyDelete) {
                            throw $error(403, "AccessDenied");
                        }
                        unset($this->objects[$key][$version]);
                        if (($this->current[$key] ?? null) === $version) {
                            unset($this->current[$key]);
                        }
                        return new Result();
                    }
                    if ($op === "HeadObject") {
                        if (!isset($this->objects[$key][$version])) {
                            throw $error(404, "NoSuchVersion");
                        }
                        return new Result(["VersionId" => $version]);
                    }
                    throw new \RuntimeException(
                        "Unexpected fictional S3 operation.",
                    );
                };
                $handler->append($handle);
                return new S3Client([
                    "version" => "2006-03-01",
                    "region" => "us-east-1",
                    "handler" => $handler,
                    "credentials" => [
                        "key" => "fictional-access",
                        "secret" => "fictional-secret",
                    ],
                    "retries" => 0,
                ]);
            },
        );
    }

    public function storage(
        MessageCipher $cipher,
        string $root,
        string $default = "primary",
    ): PrivateAdmissionDocumentStorage {
        return new PrivateAdmissionDocumentStorage(
            $cipher,
            $root,
            $this->config($default),
        );
    }
}
